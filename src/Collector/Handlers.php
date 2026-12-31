<?php

declare(strict_types=1);

namespace Hallpass\Collector;

use Hallpass\Graph\Graph;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;

/**
 * Methods that may receive a message from a bus. The type of their first parameter is the class of the message, as in
 * Symfony, Laravel and nearly all the other buses.
 *
 * @phpstan-import-type Handler from Graph
 */
final class Handlers
{
    private const MESSAGE = 'symfony\component\messenger\attribute\asmessagehandler';
    private const EVENT = 'symfony\component\eventdispatcher\attribute\aseventlistener';

    /**
     * @return list<Handler>
     */
    public static function of(InClassNode $node, ClassReflection $class, Scope $scope): array
    {
        if ($class->isInterface() || $class->isTrait()) {
            return [];
        }

        $declared = [];
        foreach (Attributes::of($node->getOriginalNode()->attrGroups) as $name => $attributes) {
            foreach ($attributes as $attribute) {
                if (self::MESSAGE === $name || self::EVENT === $name) {
                    $declared[strtolower(Attributes::text($attribute, 'method', -1, $scope) ?? '__invoke')][] = [$name, $attribute];
                }
            }
        }
        $isSubscriber = $class->is('Symfony\Component\EventDispatcher\EventSubscriberInterface');
        $isListener = str_contains($class->getName(), '\\Listeners\\');

        $handlers = [];
        foreach ($node->getOriginalNode()->getMethods() as $method) {
            if (!$method->isPublic() || $method->isStatic()) {
                continue;
            }
            $name = $method->name->toLowerString();
            $types = self::types($method, $scope);

            $own = $declared[$name] ?? [];
            foreach (Attributes::of($method->attrGroups) as $attributeName => $attributes) {
                foreach ($attributes as $attribute) {
                    if (self::MESSAGE === $attributeName || self::EVENT === $attributeName) {
                        $own[] = [$attributeName, $attribute];
                    }
                }
            }
            foreach ($own as [$attributeName, $attribute]) {
                $message = self::MESSAGE === $attributeName ? Attributes::text($attribute, 'handles', -1, $scope) : Attributes::text($attribute, 'event', 0, $scope);
                foreach (null !== $message ? [strtolower(ltrim($message, '\\'))] : $types as $type) {
                    // A handler of messages also receives the ones that extend or implement its type
                    $handlers[] = [$type, $name, self::MESSAGE === $attributeName];
                }
            }
            if ([] !== $own) {
                continue;
            }

            if ('handle' === $name && ($class->is('Illuminate\Contracts\Queue\ShouldQueue') || isset($class->getTraits(true)['Illuminate\Foundation\Bus\Dispatchable']))) {
                // A job of Laravel is its own handler, and its parameters are services
                $isQueuedListener = $isListener && [] !== $types;
                if (!$isQueuedListener) {
                    $handlers[] = [strtolower($class->getName()), $name, false];
                    continue;
                }
            }
            // A controller also receives one object, but nobody sends it
            $isController = self::hasRoute($node->getOriginalNode()->attrGroups) || self::hasRoute($method->attrGroups) || $class->is('Symfony\Bundle\FrameworkBundle\Controller\AbstractController');
            $isHandler = !$isController && in_array($name, ['__invoke', 'handle'], true) && 1 === self::required($method);
            if ($isHandler || ($isSubscriber && !str_starts_with($name, '__')) || ($isListener && str_starts_with($name, 'handle'))) {
                foreach ($types as $type) {
                    $handlers[] = [$type, $name, $isListener];
                }
            }
        }

        return $handlers;
    }

    /**
     * @param array<Node\AttributeGroup> $groups
     */
    private static function hasRoute(array $groups): bool
    {
        return [] !== array_intersect_key(Attributes::of($groups), ['symfony\component\routing\attribute\route' => true, 'symfony\component\routing\annotation\route' => true]);
    }

    private static function required(Node\Stmt\ClassMethod $method): int
    {
        return count(array_filter($method->params, static fn(Node\Param $parameter): bool => null === $parameter->default && !$parameter->variadic));
    }

    /**
     * Classes of the first parameter.
     *
     * @return list<string>
     */
    private static function types(Node\Stmt\ClassMethod $method, Scope $scope): array
    {
        $type = ($method->params[0] ?? null)?->type;
        if ($type instanceof Node\NullableType) {
            $type = $type->type;
        }

        $names = [];
        foreach ($type instanceof Node\UnionType ? $type->types : [$type] as $part) {
            if ($part instanceof Node\Name) {
                $names[] = strtolower($scope->resolveName($part));
            }
        }

        return $names;
    }
}
