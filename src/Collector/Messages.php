<?php

declare(strict_types=1);

namespace Hallpass\Collector;

use Hallpass\Catalogue\Arguments;
use Hallpass\Graph\Graph;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ParameterReflection;
use PHPStan\Type\Type;

/**
 * Objects that a function receives and gives to another one. A method that gives its parameter to a message bus is a
 * bus too, whatever its name is.
 *
 * @phpstan-import-type Message from Graph
 */
final class Messages
{
    private const ENVELOPE = 'Symfony\Component\Messenger\Envelope';

    /**
     * The effects of the catalogue that send a message: "object(0):message" and "self():message".
     *
     * @return Message|null
     */
    public static function sent(string $effect, Arguments $arguments, ?Type $object, Scope $scope): ?array
    {
        if ('self():message' === $effect) {
            return [null, null !== $object ? $object->getObjectClassNames() : []];
        }
        if (1 !== preg_match('/^object\((\d+)\):message$/', $effect, $match)) {
            return null;
        }
        $argument = $arguments->get((int) $match[1]);

        return null !== $argument ? self::message($argument, $scope) : [null, []];
    }

    /**
     * The arguments of a call that are objects.
     *
     * @param list<ParameterReflection> $parameters of the function that is called
     *
     * @return array<int, Message>
     */
    public static function arguments(Expr\CallLike $node, array $parameters, Scope $scope): array
    {
        $positions = [];
        foreach ($parameters as $position => $parameter) {
            $positions[$parameter->getName()] = $position;
        }
        $last = count($parameters) - 1;

        $messages = [];
        foreach (array_values($node->getRawArgs()) as $index => $argument) {
            if (!$argument instanceof Node\Arg) {
                continue;
            }
            $message = self::message($argument, $scope);
            if ([null, []] !== $message) {
                $position = null !== $argument->name ? $positions[$argument->name->name] ?? $index : min($index, max($last, 0));
                // Several messages for the same variadic parameter
                $messages[$position] = [$message[0] ?? $messages[$position][0] ?? null, array_values(array_unique([...$messages[$position][1] ?? [], ...$message[1]]))];
            }
        }

        return $messages;
    }

    /**
     * @return Message
     */
    private static function message(Node\Arg $argument, Scope $scope): array
    {
        $value = $argument->value;
        // Symfony accepts the message in an envelope
        $isEnvelope = $value instanceof Expr\New_ || ($value instanceof Expr\StaticCall && $value->name instanceof Node\Identifier && 'wrap' === $value->name->toLowerString());
        if ($isEnvelope && $value->class instanceof Node\Name && self::ENVELOPE === $scope->resolveName($value->class) && ($value->getRawArgs()[0] ?? null) instanceof Node\Arg) {
            return self::message($value->getRawArgs()[0], $scope);
        }

        $type = $scope->getType($value);
        if ($argument->unpack) {
            $type = $type->getIterableValueType();
        }
        if ($type->isObject()->no() && $type->getObjectClassNames() === []) {
            return [null, []];
        }

        return [self::parameter($value, $type, $scope), $type->getObjectClassNames()];
    }

    /**
     * The parameter of the current function where a value comes from.
     */
    private static function parameter(Expr $value, Type $type, Scope $scope): ?int
    {
        $function = $scope->getFunction();
        if (null === $function || !$value instanceof Expr\Variable) {
            return null;
        }
        $parameters = $function->getVariants()[0]->getParameters();
        foreach ($parameters as $position => $parameter) {
            if ($value->name === $parameter->getName()) {
                return $position;
            }
        }
        // foreach ($events as $event)
        foreach ($parameters as $position => $parameter) {
            $item = $parameter->isVariadic() ? $parameter->getType() : $parameter->getType()->getIterableValueType();
            if (($parameter->isVariadic() || $parameter->getType()->isIterable()->yes()) && $item->isObject()->yes() && $item->equals($type)) {
                return $position;
            }
        }

        return null;
    }
}
