<?php

declare(strict_types=1);

namespace Hallpass\Catalogue;

use Hallpass\Laravel\Models;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Type\Type;

/**
 * The effects of a call, with the details that its arguments tell.
 */
final class EffectDetector
{
    /** Streams of PHP that do not touch the disk */
    private const MEMORY = '~^(?:php://|data:)~i';

    public function __construct(private Models $models) {}

    /**
     * @param string $effect from the catalogue: "network", "clock+random", "sql(0):database.read"...
     *
     * @return list<string>
     */
    public function detect(string $effect, Expr\CallLike $node, ?Type $object, Scope $scope): array
    {
        if ('none' === $effect) {
            return [];
        }
        if (str_contains($effect, '+')) {
            return array_values(array_unique(array_merge(...array_map(
                fn(string $part): array => $this->detect($part, $node, $object, $scope),
                explode('+', $effect),
            ))));
        }
        if (1 !== preg_match('/^(\w+)\((\d*)\)(?::(.+))?$/', $effect, $match)) {
            return [$effect];
        }
        $argument = self::argument($node, (int) $match[2]);
        $kind = $match[3] ?? '';

        switch ($match[1]) {
            case 'sql':
                $effects = [];
                foreach (Text::of($argument, $scope) as $query) {
                    $effects = [...$effects, ...Sql::effects($query, $kind)];
                }

                return array_values(array_unique($effects));
            case 'name': // a table, or the class of an entity
                return array_map(static fn(string $name): string => $kind.': '.self::known($name), Text::of($argument, $scope));
            case 'object': // the class of the argument
                return [$kind.': '.self::className(null !== $argument ? $scope->getType($argument) : null)];
            case 'repository': // the entity of the repository
                /** @var class-string $repository */
                $repository = 'Doctrine\ORM\EntityRepository';

                return [$kind.': '.self::className($object?->getTemplateType($repository, 'T'))];
            case 'self': // the class of the object, or of a static call
                return [$kind.': '.self::className($object)];
            case 'model': // the model of a query or relation of Laravel, or its table
                $model = null !== $object ? $this->models->model($object) : null;

                return [$kind.': '.($model?->getName() ?? self::table($node, $scope))];
            case 'url':
                return array_values(array_unique(array_map(static fn(string $url): string => 'network: '.self::host($url), Text::of($argument, $scope))));
            case 'file':
                return self::file(Text::of($argument, $scope), $kind);
            case 'open':
                $write = false;
                foreach (Text::of(self::argument($node, 1), $scope) as $mode) {
                    $write = $write || false !== strpbrk($mode, 'waxc+'.Text::UNKNOWN);
                }

                return self::file(Text::of($argument, $scope), $write ? 'disk.write' : 'disk.read');
            case 'now': // a date: "now" if it is missing or relative
                foreach (null === $argument ? [''] : Text::of($argument, $scope) as $date) {
                    if (null === $argument || self::isRelative($date)) {
                        return ['clock'];
                    }
                }

                return [];
            case 'given': // only with the argument
                return null !== $argument && !$scope->getType($argument)->isNull()->yes() ? [$kind] : [];
            case 'missing': // only without the argument
                return null === $argument && !self::isUnpacked($node) ? [$kind] : [];
        }

        return ['unknown: '.$effect.' is not a valid effect'];
    }

    private static function argument(Expr\CallLike $node, int $position): ?Expr
    {
        foreach ($node->getRawArgs() as $index => $argument) {
            if (!$argument instanceof Node\Arg || $argument->unpack || null !== $argument->name) {
                return null;
            }
            if ($index === $position) {
                return $argument->value;
            }
        }

        return null;
    }

    private static function isUnpacked(Expr\CallLike $node): bool
    {
        foreach ($node->getRawArgs() as $argument) {
            if (!$argument instanceof Node\Arg || $argument->unpack || null !== $argument->name) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param non-empty-list<string> $paths
     *
     * @return list<string>
     */
    private static function file(array $paths, string $kind): array
    {
        $effects = [];
        foreach ($paths as $path) {
            if (1 === preg_match('~^https?://~i', $path)) {
                $effects['network: '.self::host($path)] = true;
            } elseif (1 !== preg_match(self::MEMORY, $path)) {
                $effects[$kind] = true;
            }
        }

        return array_keys($effects);
    }

    private static function host(string $url): string
    {
        return 1 === preg_match('~^https?://(?:[^/@\0]*@)?([^/\0:?#]+)(?=[/:?#]|$)~i', $url, $match) ? strtolower($match[1]) : '*';
    }

    private static function isRelative(string $date): bool
    {
        return '' === trim($date, " \t\n")
            || 1 === preg_match('/^\s*(?:now|today|tomorrow|yesterday|midnight|noon|first|last|next|previous|this|[+-]\s*\d+\s*[a-z]|(?:mon|tues|wednes|thurs|fri|satur|sun)day)\b/i', $date);
    }

    private static function known(string $name): string
    {
        $name = (string) preg_replace('/\s+as\s+\S+\s*$/i', '', $name); // the alias of a table

        return str_contains($name, Text::UNKNOWN) || '' === $name ? '*' : trim($name, '"`');
    }

    /**
     * The table of DB::table('users')->where(...)->delete().
     */
    private static function table(Expr $node, Scope $scope): string
    {
        while ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall || $node instanceof Expr\StaticCall) {
            if ($node->name instanceof Node\Identifier && in_array($node->name->toLowerString(), ['table', 'from'], true)) {
                return self::known(Text::of(self::argument($node, 0), $scope)[0]);
            }
            if ($node instanceof Expr\StaticCall) {
                break;
            }
            $node = $node->var;
        }

        return '*';
    }

    private static function className(?Type $type): string
    {
        $classes = null !== $type ? $type->getObjectClassNames() : [];

        return 1 === count($classes) ? $classes[0] : '*';
    }
}
