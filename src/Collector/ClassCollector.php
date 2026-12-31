<?php

declare(strict_types=1);

namespace Hallpass\Collector;

use Hallpass\Annotation\Annotations;
use Hallpass\Graph\Graph;
use Hallpass\Laravel\Routes;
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
        // With or without the parentheses, as the other options have them
        $this->entryPoints = Pattern::compile(array_map(static fn(string $name): string => str_replace('()', '', $name), $entryPoints));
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
        return [
            strtolower($class->getName()),
            array_map(static fn(ClassReflection $parent): string => strtolower($parent->getName()), $class->getParents()),
            $ancestors,
            $methods,
            $class->isInterface() || $class->isAbstract() ? [] : $this->entries($node, $class, $methods, $scope),
            (new Annotations($node->getOriginalNode()->getDocComment()?->getText()))->only,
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
        if (!isset($attributes[self::COMMAND]) && $class->is('Symfony\Component\Console\Command\Command') && !$class->is('Illuminate\Console\Command')) {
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

        $this->laravelEntries($node, $class, $attributes, $add, $scope);

        $isSubscriber = $class->is('Symfony\Component\EventDispatcher\EventSubscriberInterface');
        foreach ($node->getOriginalNode()->getMethods() as $method) {
            $this->methodEntries($method, $class, $prefix, $isSubscriber, $add, $scope);
        }

        return $entries;
    }

    /**
     * Commands, jobs, listeners and middleware of Laravel, that it finds by their class.
     *
     * @param array<string, non-empty-list<Node\Attribute>> $attributes
     * @param callable(string, string): void                $add
     */
    private function laravelEntries(InClassNode $node, ClassReflection $class, array $attributes, callable $add, Scope $scope): void
    {
        $isListener = str_contains($class->getName(), '\\Listeners\\');
        foreach ($node->getOriginalNode()->getMethods() as $method) {
            $name = $method->name->name;
            if (!$method->isPublic() || $method->isStatic()) {
                continue;
            }
            if ($isListener && (str_starts_with($name, 'handle') || '__invoke' === $name)) {
                $add('event  '.$class->getName().'::'.$name, $name);
            } elseif ('handle' !== $name) {
                continue;
            } elseif ($class->is('Illuminate\Console\Command')) {
                $add($this->commandName($node, $attributes, $scope).'  '.$class->getName(), $name);
            } elseif ($class->is('Illuminate\Contracts\Queue\ShouldQueue') || isset($class->getTraits(true)['Illuminate\Foundation\Bus\Dispatchable'])) {
                $add('job  '.$class->getName(), $name);
            } elseif (isset($method->params[1]) && $method->params[1]->var instanceof Node\Expr\Variable && 'next' === $method->params[1]->var->name) {
                $add('middleware  '.$class->getName(), $name);
            }
        }
    }

    /**
     * @param array<string, non-empty-list<Node\Attribute>> $attributes
     */
    private function commandName(InClassNode $node, array $attributes, Scope $scope): string
    {
        foreach (['illuminate\console\attributes\signature', self::COMMAND] as $name) {
            foreach ($attributes[$name] ?? [] as $attribute) {
                return Routes::command(self::text($attribute, 'signature', 0, $scope) ?? self::text($attribute, 'name', 0, $scope) ?? '');
            }
        }
        foreach ($node->getOriginalNode()->getProperties() as $property) {
            foreach ($property->props as $item) {
                if (in_array($item->name->name, ['signature', 'name'], true) && null !== $item->default) {
                    foreach ($scope->getType($item->default)->getConstantStrings() as $signature) {
                        return Routes::command($signature->getValue());
                    }
                }
            }
        }

        return 'command';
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
        if (1 === preg_match($this->entryPoints, $name)) {
            $add('method  '.$name, $method->name->name);
        }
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
