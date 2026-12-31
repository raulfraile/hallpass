<?php

declare(strict_types=1);

namespace Hallpass\Permissions;

/**
 * What an entry point may do. In the file, the details of an effect share a line: "database.read: invoices, owners".
 */
final class Permissions
{
    /**
     * @param array<string> $lines
     *
     * @return list<string> one for each detail
     */
    public static function split(array $lines): array
    {
        $effects = [];
        foreach ($lines as $line) {
            [$kind, $details] = explode(': ', $line, 2) + [1 => null];
            if (null === $details || 'unknown' === $kind) {
                $effects[] = $line;
                continue;
            }
            foreach (explode(', ', $details) as $detail) {
                $effects[] = $kind.': '.$detail;
            }
        }
        sort($effects);

        return array_values(array_unique($effects));
    }

    /**
     * @param array<string> $effects
     *
     * @return list<string>
     */
    public static function group(array $effects): array
    {
        $lines = [];
        $details = [];
        foreach ($effects as $effect) {
            [$kind, $detail] = explode(': ', $effect, 2) + [1 => null];
            if (null === $detail || 'unknown' === $kind) {
                $lines[] = $effect;
            } else {
                $details[$kind][] = $detail;
            }
        }
        foreach ($details as $kind => $names) {
            $names = array_unique($names);
            sort($names);
            $lines[] = $kind.': '.implode(', ', $names);
        }
        $lines = array_unique($lines);
        sort($lines);

        return $lines;
    }
}
