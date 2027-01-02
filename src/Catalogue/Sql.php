<?php

declare(strict_types=1);

namespace Hallpass\Catalogue;

/**
 * What a query does, and with which tables. It also understands DQL, whose tables are classes.
 */
final class Sql
{
    private const READ = 'database.read';
    private const WRITE = 'database.write';
    private const DELETE = 'database.delete';
    private const SCHEMA = 'database.schema';

    /** Statements that do not touch the data */
    private const SESSION = ['PRAGMA', 'BEGIN', 'START', 'COMMIT', 'ROLLBACK', 'SAVEPOINT', 'RELEASE', 'SET', 'SHOW', 'USE'];

    /**
     * @param string $default effect of a query that is not known
     *
     * @return list<string> effects with their table, such as "database.read: users"
     */
    public static function effects(string $query, string $default): array
    {
        $query = (string) preg_replace(["/'(?:[^'\\\\]|''|\\\\.)*'/s", '/--[^\n]*/', '~/\*.*?\*/~s'], ["''", '', ''], $query);
        // Functions that also use FROM: EXTRACT(YEAR FROM day)
        $query = (string) preg_replace('/\b(EXTRACT|TRIM|SUBSTRING|OVERLAY)\s*\([^()]*?\bFROM\b/i', '$1(', $query);
        if (1 !== preg_match('/^[\s(]*(\w+)/', $query, $match)) {
            return [$default.': *'];
        }
        $verb = strtoupper($match[1]);
        if (in_array($verb, self::SESSION, true)) {
            return [];
        }

        // Names of "WITH name AS (...)", that are not tables
        preg_match_all('/\b(\w+)(?:\s*\([^()]*\))?\s+AS\s+(?:(?:NOT\s+)?MATERIALIZED\s*)?\(/i', $query, $names);
        $aliases = 1 === preg_match('/\bWITH\b/i', $query) ? array_map('strtolower', $names[1]) : [];

        // "DELETE FROM orders", without conditions. If a part of the query is not known, they may be there
        $mayBeForAll = in_array($verb, ['DELETE', 'UPDATE', 'TRUNCATE', 'WITH'], true) && !str_contains($query, Text::UNKNOWN);

        $effects = [];
        preg_match_all(
            '/(?<![:@$.\w])(?<!DISTINCT\s)(INSERT\s+(?:OR\s+\w+\s+|IGNORE\s+)?INTO|REPLACE\s+INTO|DELETE\s+FROM|DELETE(?=\s+[\w\\\\]*\\\\)|MERGE\s+INTO|TRUNCATE(?:\s+TABLE)?|(?<!DO\s)(?<!FOR\s)(?<!KEY\s)UPDATE(?:\s+OR\s+\w+)?|FROM|JOIN|(?:CREATE|DROP|ALTER)\s+TABLE(?:\s+IF\s+(?:NOT\s+)?EXISTS)?)\s+((?:["`\[]?[\w\\\\]+["`\]]?\.)*["`\[]?[\w.\\\\]+|\0)/i',
            $query,
            $places,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE,
        );
        foreach ($places as [, [$place, $offset], [$name]]) {
            $table = str_replace(['"', '`', '[', ']'], '', $name);
            if (in_array(strtolower($table), [...$aliases, 'select', 'lateral'], true) || self::isFunction($query, $name)) {
                continue;
            }
            $kind = match (1) {
                preg_match('/^(FROM|JOIN)$/i', $place) => self::READ,
                preg_match('/^(DELETE|TRUNCATE)/i', $place) => self::DELETE,
                preg_match('/^(CREATE|DROP|ALTER)/i', $place) => self::SCHEMA,
                default => self::WRITE,
            };
            $isComplete = 1 === preg_match('/^(DELETE|UPDATE|TRUNCATE)/i', $place) && $mayBeForAll && !self::hasConditions(substr($query, $offset));
            $effects[$kind.': '.(Text::UNKNOWN === $table ? '*' : $table).($isComplete ? ' (all rows)' : '')] = true;
        }

        $isRead = in_array($verb, ['SELECT', 'WITH', 'EXPLAIN', 'VALUES'], true);
        if ([] === $effects && in_array($verb, ['CREATE', 'ALTER', 'DROP'], true)) {
            return [self::SCHEMA.': *']; // indexes, views...
        }
        if ([] === $effects && !($isRead && !str_contains($query, Text::UNKNOWN))) {
            $effects[($isRead ? self::READ : $default).': *'] = true;
        }

        return array_keys($effects);
    }

    /**
     * Whether the statement that starts here has conditions, without the ones of its subqueries.
     */
    private static function hasConditions(string $query): bool
    {
        do {
            $query = (string) preg_replace('/\([^()]*\)/', '', $query, -1, $count);
        } while ($count > 0);

        return 1 === preg_match('/^[^);]*\b(?:WHERE|LIMIT|JOIN|USING)\b/i', $query);
    }

    /** FROM json_each(...), FROM generate_series(...) */
    private static function isFunction(string $query, string $name): bool
    {
        return 1 === preg_match('/\b(?:FROM|JOIN)\s+'.preg_quote($name, '/').'\s*\(/i', $query);
    }
}
