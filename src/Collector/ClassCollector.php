<?php

declare(strict_types=1);

namespace Hallpass\Collector;

use Hallpass\Attribute\Effect;
use Hallpass\Attribute\Only;
use Hallpass\Graph\Graph;
use Hallpass\Pattern;
use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;

/**
 * Hierarchy, methods, entry points and limits of each class.
 *
 * @phpstan-import-type ClassRow from Graph
 *
 * @implements Collector<InClassNode, ClassRow>
 */
final class ClassCollector implements Collector
{
    private const ROUTES = ['symfony\component\routing\attribute\route', 'symfony\component\routing\annotation\route'];
    private const COMMAND = 'symfony\component\console\attribute\ascommand';

    /** Attributes of classes or methods that something else runs */
    private const HANDLERS = [
        'symfony\component\eventdispatcher\attribute\aseventlistener' => 'event',
        'symfony\component\messenger\attribute\asmessagehandler' => 'message',
        'symfony\component\scheduler\attribute\ascrontask' => 'schedule',
        'symfony\component\scheduler\attribute\asperiodictask' => 'schedule',
    ];

    private string $entryPoints;

    /**
     * @param list<string> $entryPoints
     */
    public function __construct(private Scoped $scoped, array $entryPoints)
    {
        $this->entryPoints = Pattern::compile($entryPoints);
    }

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $node->getClassReflection();
        if (!$this->scoped->contains($class->getName())) {
            return null;
        }

        $ancestors = [];
        foreach ($class->getAncestors() as $ancestor) {
            if ($ancestor->getName() !== $class->getName()) {
                $ancestors[] = strtolower($ancestor->getName());
            }
        }
        $methods = [];
        foreach ($class->getNativeReflection()->getMethods() as $method) {
            if (!$method->isAbstract() && $method->getDeclaringClass()->getName() === $class->getName()) {
                $methods[] = strtolower($method->getName());
            }
        }
        $limits = [];
        $only = self::only(self::attributes($node->getOriginalNode()->attrGroups), $scope);
        if (null !== $only) {
            $limits[''] = $only;
        }
        foreach ($node->getOriginalNode()->getMethods() as $method) {
            $only = self::only(self::attributes($method->attrGroups), $scope);
            if (null !== $only) {
                $limits[$method->name->toLowerString()] = $only;
            }
        }

        return [
            strtolower($class->getName()),
            array_map(static fn(ClassReflection $parent): string => strtolower($parent->getName()), $class->getParents()),
            $ancestors,
            $methods,
            $class->isInterface() || $class->isAbstract() ? [] : $this->entries($node, $class, $methods, $scope),
            $limits,
        ];
    }

    /**
     * @param list<string> $methods
     *
     * @return list<array{string, string, int}> name, method and line
     */
    private function entries(InClassNode $node, ClassReflection $class, array $methods, Scope $scope): array
    {
        $entries = [];
        $attributes = self::attributes($node->getOriginalNode()->attrGroups);
        $lines = [];
        foreach ($node->getOriginalNode()->getMethods() as $method) {
            $lines[$method->name->toLowerString()] = $method->name->getStartLine();
        }
        $add = static function (string $name, string $method) use (&$entries, $lines, $node): void {
            $entries[] = [$name, strtolower($method), $lines[strtolower($method)] ?? $node->getStartLine()];
        };

        $prefix = '';
        foreach (self::ROUTES as $route) {
            foreach ($attributes[$route] ?? [] as $attribute) {
                $path = self::text($attribute, 'path', 0, $scope) ?? '';
                if (in_array('__invoke', $methods, true)) {
                    $add(self::verbs($attribute, $scope).' '.$path.'  '.$class->getName(), '__invoke');
                } else {
                    $prefix = $path;
                }
            }
        }
        foreach ($attributes[self::COMMAND] ?? [] as $attribute) {
            foreach (array_intersect(['__invoke', 'execute', 'interact', 'initialize'], $methods) as $method) {
                $add((self::text($attribute, 'name', 0, $scope) ?? 'command').'  '.$class->getName(), $method);
            }
        }
        if (!isset($attributes[self::COMMAND]) && $class->is('Symfony\Component\Console\Command\Command')) {
            foreach (array_intersect(['execute', 'interact', 'initialize'], $methods) as $method) {
                $add('command  '.$class->getName(), $method);
            }
        }
        foreach (self::HANDLERS as $handler => $label) {
            foreach ($attributes[$handler] ?? [] as $attribute) {
                $method = self::text($attribute, 'method', -1, $scope) ?? '__invoke';
                $add($label.'  '.$class->getName().'::'.$method, $method);
            }
        }

        $isSubscriber = $class->is('Symfony\Component\EventDispatcher\EventSubscriberInterface');
        foreach ($node->getOriginalNode()->getMethods() as $method) {
            $this->methodEntries($method, $class, $prefix, $isSubscriber, $add, $scope);
        }

        return $entries;
    }

    /**
     * @param callable(string, string): void $add
     */
    private function methodEntries(ClassMethod $method, ClassReflection $class, string $prefix, bool $isSubscriber, callable $add, Scope $scope): void
    {
        $name = $class->getName().'::'.$method->name->name;
        $attributes = self::attributes($method->attrGroups);
        foreach (self::ROUTES as $route) {
            foreach ($attributes[$route] ?? [] as $attribute) {
                $add(self::verbs($attribute, $scope).' '.$prefix.(self::text($attribute, 'path', 0, $scope) ?? '').'  '.$name, $method->name->name);
            }
        }
        foreach (self::HANDLERS as $handler => $label) {
            if (isset($attributes[$handler])) {
                $add($label.'  '.$name, $method->name->name);
            }
        }
        if ($isSubscriber && $method->isPublic() && !$method->isStatic() && !str_starts_with($method->name->name, '__')) {
            $add('event  '.$name, $method->name->name);
        }
        if (1 === preg_match($this->entryPoints, $name.'()')) {
            $add('method  '.$name, $method->name->name);
        }
    }

    /**
     * Names of the effects of #[Only], or null if there is none.
     *
     * @param array<string, non-empty-list<Node\Attribute>> $attributes
     *
     * @return list<string>|null
     */
    private static function only(array $attributes, Scope $scope): ?array
    {
        $only = $attributes[strtolower(Only::class)][0] ?? null;
        if (null === $only) {
            return null;
        }

        $effects = [];
        foreach ($only->args as $argument) {
            foreach ($scope->getType($argument->value)->getEnumCases() as $case) {
                if (Effect::class === $case->getClassName()) {
                    $effect = constant(Effect::class.'::'.$case->getEnumCaseName());
                    if ($effect instanceof Effect) {
                        $effects[] = $effect->value;
                    }
                }
            }
        }

        return $effects;
    }

    /**
     * @param array<Node\AttributeGroup> $groups
     *
     * @return array<string, non-empty-list<Node\Attribute>>
     */
    private static function attributes(array $groups): array
    {
        $attributes = [];
        foreach ($groups as $group) {
            foreach ($group->attrs as $attribute) {
                $attributes[$attribute->name->toLowerString()][] = $attribute;
            }
        }

        return $attributes;
    }

    private static function argument(Node\Attribute $attribute, string $name, int $position): ?Node\Expr
    {
        foreach ($attribute->args as $index => $argument) {
            if (null === $argument->name ? $index === $position : $argument->name->name === $name) {
                return $argument->value;
            }
        }

        return null;
    }

    private static function text(Node\Attribute $attribute, string $name, int $position, Scope $scope): ?string
    {
        $argument = self::argument($attribute, $name, $position);
        if (null === $argument) {
            return null;
        }
        $type = $scope->getType($argument);
        foreach ($type->getConstantStrings() as $text) {
            return $text->getValue();
        }
        // A path for each language: the first one is enough to recognise the route
        foreach ($type->getConstantArrays() as $array) {
            foreach ($array->getValueTypes() as $value) {
                foreach ($value->getConstantStrings() as $text) {
                    return $text->getValue();
                }
            }
        }

        return null;
    }

    private static function verbs(Node\Attribute $attribute, Scope $scope): string
    {
        $argument = self::argument($attribute, 'methods', -1);
        if (null === $argument) {
            return 'ANY';
        }
        $type = $scope->getType($argument);
        $texts = $type->getConstantStrings();
        foreach ($type->getConstantArrays() as $array) {
            foreach ($array->getValueTypes() as $value) {
                $texts = [...$texts, ...$value->getConstantStrings()];
            }
        }

        return [] === $texts ? 'ANY' : strtoupper(implode('|', array_map(static fn($text): string => $text->getValue(), $texts)));
    }
}
