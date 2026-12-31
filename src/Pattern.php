<?php

declare(strict_types=1);

namespace Hallpass;

/**
 * Names of classes and functions with "*", in any case. The name of a class is also valid for its methods.
 */
final class Pattern
{
    /**
     * A regular expression for all the patterns.
     *
     * @param array<string> $patterns
     */
    public static function compile(array $patterns): string
    {
        if ([] === $patterns) {
            return '/(?!)/';
        }

        return '/^(?:'.implode('|', array_map(
            static fn(string $pattern): string => str_replace('\*', '.*', preg_quote(ltrim($pattern, '\\'), '/')),
            $patterns,
        )).')(?:::.*)?$/i';
    }
}
