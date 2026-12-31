<?php

declare(strict_types=1);

namespace Hallpass\Catalogue;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;

/**
 * The text of an expression, as far as it is known without running the code.
 */
final class Text
{
    /** What is not known */
    public const UNKNOWN = "\0";

    /**
     * The possible texts.
     *
     * @return non-empty-list<string>
     */
    public static function of(?Expr $node, Scope $scope): array
    {
        if (null === $node) {
            return [self::UNKNOWN];
        }

        $texts = array_map(static fn($type): string => $type->getValue(), $scope->getType($node)->getConstantStrings());
        if ([] !== $texts) {
            return $texts;
        }
        if ($node instanceof Expr\BinaryOp\Concat) {
            return self::join([self::of($node->left, $scope), self::of($node->right, $scope)]);
        }
        if ($node instanceof Node\Scalar\InterpolatedString) {
            return self::join(array_values(array_map(
                static fn(Expr|Node\InterpolatedStringPart $part): array => $part instanceof Node\InterpolatedStringPart ? [$part->value] : self::of($part, $scope),
                $node->parts,
            )));
        }
        if ($node instanceof Expr\Ternary) {
            return [...self::of($node->if ?? $node->cond, $scope), ...self::of($node->else, $scope)];
        }
        if ($node instanceof Expr\FuncCall && $node->name instanceof Node\Name && 'sprintf' === $node->name->toLowerString()) {
            $format = $node->getRawArgs()[0] ?? null;
            if ($format instanceof Node\Arg) {
                return array_map(
                    static fn(string $text): string => (string) preg_replace('/%(?:\d+\$)?[-+ 0-9.\']*[a-zA-Z]/', self::UNKNOWN, $text),
                    self::of($format->value, $scope),
                );
            }
        }

        return [self::UNKNOWN];
    }

    /**
     * @param list<non-empty-list<string>> $parts
     *
     * @return non-empty-list<string>
     */
    private static function join(array $parts): array
    {
        $texts = [''];
        foreach ($parts as $part) {
            // More combinations than these say nothing new
            if (count($texts) * count($part) > 16) {
                $part = [self::UNKNOWN];
            }
            $joined = [];
            foreach ($texts as $text) {
                foreach ($part as $piece) {
                    $joined[] = $text.$piece;
                }
            }
            $texts = $joined;
        }

        return $texts;
    }
}
