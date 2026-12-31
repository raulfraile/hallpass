<?php

declare(strict_types=1);

namespace Hallpass\Graph;

use Hallpass\Collector\CallCollector;
use Hallpass\Collector\ClassCollector;
use PHPStan\Node\CollectedDataNode;

/**
 * What each function does, also through the functions that it calls.
 *
 * @phpstan-type StartRow array{'start', string, int, string, bool}
 * @phpstan-type EffectRow array{'effect', string, int, string, string}
 * @phpstan-type TargetRow array{'call', string, int, string, string, string, bool, string, bool}
 * @phpstan-type CallRow StartRow|EffectRow|TargetRow
 * @phpstan-type ClassRow array{string, list<string>, list<string>, list<string>, list<array{string, string, int}>, array<string, list<string>>}
 * @phpstan-type Step array{string, string, int, string}
 *
 * A step is a call: its label, file, line, and the function that it runs, or empty if it is the effect itself.
 */
final class Graph
{
    /** @var array<string, array{string, int, string, bool}> file, line, name to show, and whether it has code */
    private array $functions = [];
    /** @var array<string, array{list<string>, array<string, int>}> parents and own methods */
    private array $classes = [];
    /** @var array<string, list<string>> classes that extend or implement each one */
    private array $descendants = [];
    /** @var array<string, array{string, int, list<string>}> file, line and functions of each entry point */
    private array $entries = [];
    /** @var array<string, list<list<string>>> effects allowed by the attributes, by class or function */
    private array $limits = [];
    /** @var array<string, array<string, non-empty-list<Step>>> effects of each function, and the shortest path to them */
    private array $effects = [];
    /** @var array<string, array<string, Step>> functions that call each one */
    private array $callers = [];

    public static function fromCollectedData(CollectedDataNode $node): self
    {
        $graph = new self();
        $classes = $node->get(ClassCollector::class);
        $calls = $node->get(CallCollector::class);
        // The order depends on which process ends first
        ksort($classes);
        ksort($calls);

        foreach ($classes as $file => $rows) {
            foreach ($rows as $row) {
                $graph->addClass($file, $row);
            }
        }
        $targets = [];
        foreach ($calls as $file => $groups) {
            foreach ($groups as $rows) {
                foreach ($rows as $row) {
                    if ('start' === $row[0]) {
                        $graph->functions[$row[1]] ??= [$file, $row[2], $row[3], $row[4]];
                    } elseif ('effect' === $row[0]) {
                        $graph->effects[$row[1]][$row[3]] ??= [[$row[4], $file, $row[2], '']];
                    } else {
                        $targets[] = [$file, $row];
                    }
                }
            }
        }
        foreach ($targets as [$file, $row]) {
            $graph->addCall($file, $row);
        }
        $graph->propagate();

        return $graph;
    }

    /**
     * @return array<string, array{file: string, line: int, effects: array<string, non-empty-list<Step>>}>
     */
    public function entries(): array
    {
        $entries = [];
        foreach ($this->entries as $name => [$file, $line, $functions]) {
            $effects = [];
            foreach ($functions as $function) {
                foreach ($this->effects[$function] ?? [] as $effect => $path) {
                    if (!isset($effects[$effect]) || count($path) < count($effects[$effect])) {
                        $effects[$effect] = $path;
                    }
                }
            }
            ksort($effects);
            $entries[$name] = ['file' => $file, 'line' => $line, 'effects' => $effects];
        }
        ksort($entries);

        return $entries;
    }

    /**
     * @return array<string, array{string, int, string, bool}>
     */
    public function functions(): array
    {
        return $this->functions;
    }

    /**
     * @return array<string, non-empty-list<Step>>
     */
    public function effects(string $function): array
    {
        return $this->effects[$function] ?? [];
    }

    /**
     * Effects allowed by the attributes of a function and of its class.
     *
     * @return list<list<string>>
     */
    public function limits(string $function): array
    {
        return [...$this->limits[$function] ?? [], ...$this->limits[explode('::', $function)[0].'::'] ?? []];
    }

    /**
     * @param ClassRow $row
     */
    private function addClass(string $file, array $row): void
    {
        [$class, $parents, $ancestors, $methods, $entries, $limits] = $row;
        $this->classes[$class] = [$parents, array_flip($methods)];
        foreach ($ancestors as $ancestor) {
            $this->descendants[$ancestor][] = $class;
        }
        foreach ($entries as [$name, $method, $line]) {
            // The class of an entry is created to run it
            $this->entries[$name] ??= [$file, $line, [$class.'::__construct']];
            $this->entries[$name][2][] = $class.'::'.$method;
        }
        foreach ($limits as $method => $effects) {
            $this->limits[$class.'::'.$method][] = $effects;
        }
    }

    /**
     * @param TargetRow $row
     */
    private function addCall(string $file, array $row): void
    {
        [, $caller, $line, $function, $class, $method, $dispatch, $label, $isHarmless] = $row;

        $targets = [];
        if (isset($this->functions[$function]) && $this->functions[$function][3]) {
            $targets[$function] = true;
        }
        if ($dispatch) {
            foreach ($this->descendants[$class] ?? [] as $descendant) {
                foreach ([$descendant, ...$this->classes[$descendant][0]] as $candidate) {
                    if (isset($this->classes[$candidate][1][$method])) {
                        $targets[$candidate.'::'.$method] = true;
                        break;
                    }
                }
            }
        }

        if ([] === $targets) {
            if (!$isHarmless) {
                $this->effects[$caller]['unknown: '.$label] ??= [[$label, $file, $line, '']];
            }

            return;
        }
        foreach (array_keys($targets) as $target) {
            $this->callers[$target][$caller] ??= [$label, $file, $line, $target];
        }
    }

    /**
     * Gives the effects of each function to its callers, until nothing changes. All the paths grow one step at a time, so
     * the first one that arrives is the shortest.
     */
    private function propagate(): void
    {
        ksort($this->effects);
        $pending = $this->effects;
        while ([] !== $pending) {
            $next = [];
            foreach ($pending as $function => $effects) {
                foreach ($this->callers[$function] ?? [] as $caller => $step) {
                    foreach ($effects as $effect => $path) {
                        if (!isset($this->effects[$caller][$effect])) {
                            $this->effects[$caller][$effect] = $next[$caller][$effect] = [$step, ...$path];
                        }
                    }
                }
            }
            ksort($next);
            $pending = $next;
        }
    }
}
