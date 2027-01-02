<?php

declare(strict_types=1);

namespace Hallpass\Catalogue;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Reflection\ParametersAcceptor;

/**
 * The arguments of a call by their position, also if they have a name.
 */
final class Arguments
{
    /** @var array<int, Node\Arg> */
    private array $arguments = [];
    /** Position of the first "...$arguments" */
    private ?int $unpacked = null;
    private bool $hasUnknownName = false;

    /**
     * @param array<ParametersAcceptor> $variants of the function that is called
     */
    public function __construct(Expr\CallLike $node, array $variants)
    {
        foreach (array_values($node->getRawArgs()) as $index => $argument) {
            if (!$argument instanceof Node\Arg) {
                continue;
            }
            $position = null === $argument->name ? $index : self::position($argument->name->name, $variants);
            if (null === $position) {
                $this->hasUnknownName = true;
                continue;
            }
            $this->arguments[$position] = $argument;
            if ($argument->unpack) {
                $this->unpacked ??= $index;
            }
        }
    }

    public function get(int $position): ?Node\Arg
    {
        return $this->arguments[$position] ?? null;
    }

    /**
     * The value of an argument, or null if it is missing or not known.
     */
    public function value(int $position): ?Expr
    {
        $argument = $this->get($position);
        // What follows "...$arguments" may have any position, unless it has a name
        if (null === $argument || (null === $argument->name && null !== $this->unpacked && $position >= $this->unpacked)) {
            return null;
        }

        return $argument->value;
    }

    /**
     * Whether an argument is not in the call, for sure.
     */
    public function isMissing(int $position): bool
    {
        return null === $this->get($position) && null === $this->unpacked && !$this->hasUnknownName;
    }

    /**
     * @param array<ParametersAcceptor> $variants
     */
    private static function position(string $name, array $variants): ?int
    {
        foreach ($variants as $variant) {
            foreach ($variant->getParameters() as $position => $parameter) {
                if ($name === $parameter->getName()) {
                    return $position;
                }
            }
        }

        return null;
    }
}
