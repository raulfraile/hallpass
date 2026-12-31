<?php

declare(strict_types=1);

namespace Hallpass\Rule;

use Hallpass\Graph\Graph;

/**
 * The calls that lead to an effect, to show them.
 *
 * @phpstan-import-type Step from Graph
 */
final class Path
{
    /**
     * @param non-empty-list<Step> $path
     */
    public static function describe(array $path): string
    {
        return 'Path: '.implode(' → ', array_map(
            static fn(array $step): string => sprintf('%s (%s:%d)', $step[0], basename($step[1]), $step[2]),
            $path,
        ));
    }
}
