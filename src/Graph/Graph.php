<?php

declare(strict_types=1);

namespace Hallpass\Graph;

use Hallpass\Collector\CallCollector;
use Hallpass\Collector\ClassCollector;
use PHPStan\Node\CollectedDataNode;

/**
 * What each function does, also through the functions that it calls.
 *
 * @phpstan-type StartRow array{'start', string, int, string, bool, list<list<string>>, list<string>, string|null}
 * @phpstan-type EffectRow array{'effect', string, int, string, string}
 * @phpstan-type Message array{int|null, list<string>}
 * @phpstan-type DispatchRow array{'dispatch', string, int, string, Message}
 * @phpstan-type NewRow array{'new', string, int, string}
 * @phpstan-type TargetRow array{'call', string, int, string, string, string, bool, string, list<string>|null, bool, array<int, Message>}
 * @phpstan-type CallRow StartRow|EffectRow|DispatchRow|NewRow|TargetRow
 * @phpstan-type Handler array{string, string, bool}
 * @phpstan-type ClassRow array{string, list<string>, list<string>, list<string>, list<array{string, string, int}>, list<list<string>>, list<Handler>}
 * @phpstan-type Step array{string, string, int, string}
 *
 * A step is a call: its label, file, line, and the function that it runs, or empty if it is the effect itself.
 * A message is an object that a call receives: the parameter of the caller that it comes from, and its classes.
 * A handler is a method that receives messages: their class, the method, and whether it also receives their subclasses.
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
    /** @var array<string, list<list<string>>> effects allowed by the annotations, by class or function */
    private array $limits = [];
    /** @var array<string, non-empty-list<string>> effects declared by the annotation of each function */
    private array $declared = [];
    /** @var array<string, array<string, non-empty-list<Step>>> effects of each function, and the shortest path to them */
    private array $effects = [];
    /** @var array<string, array<string, Step>> functions that call each one */
    private array $callers = [];
    /** @var array<string, list<string>> classes and interfaces of each class */
    private array $ancestors = [];
    /** @var array<string, array<string, true>> classes of the objects that each function creates */
    private array $created = [];
    private MessageBuses $buses;

    private function __construct()
    {
        $this->buses = new MessageBuses();
    }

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
        $rest = [];
        foreach ($calls as $file => $groups) {
            foreach ($groups as $rows) {
                foreach ($rows as $row) {
                    if ('start' === $row[0]) {
                        $graph->addFunction($file, $row);
                    } else {
                        $rest[] = [$file, $row];
                    }
                }
            }
        }
        foreach ($rest as [$file, $row]) {
            if ('effect' === $row[0]) {
                $graph->addEffect($row[1], $row[3], $row[4], $file, $row[2]);
            } elseif ('new' === $row[0]) {
                $graph->created[$row[1]][$row[3]] = true;
            } elseif ('dispatch' === $row[0]) {
                $graph->buses->addDispatch($file, $row);
            } else {
                $graph->addCall($file, $row);
            }
        }
        $graph->addMessages();
        $graph->propagate();
        // What a bus sends is not known inside it, but its callers know it
        foreach ($graph->buses->unknownMessages() as [$function, $message, $label, $file, $line]) {
            $graph->effects[$function]['message: '.$message] ??= [[$label, $file, $line, '']];
        }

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
     * Effects allowed by the annotations of a function and of its class.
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
        [$class, $parents, $ancestors, $methods, $entries, $limits, $handlers] = $row;
        $this->ancestors[$class] = $ancestors;
        $this->buses->addHandlers($class, $handlers);
        $this->classes[$class] = [$parents, array_flip($methods)];
        foreach ($ancestors as $ancestor) {
            $this->descendants[$ancestor][] = $class;
        }
        foreach ($entries as [$name, $method, $line]) {
            // The class of an entry is created to run it
            $this->entries[$name] ??= [$file, $line, [$class.'::__construct']];
            $this->entries[$name][2][] = $class.'::'.$method;
        }
        $this->limits[$class.'::'] = $limits;
    }

    /**
     * @param StartRow $row
     */
    private function addFunction(string $file, array $row): void
    {
        [, $function, $line, $name, $hasCode, $limits, $declared, $page] = $row;
        if (isset($this->functions[$function])) {
            return;
        }
        $this->functions[$function] = [$file, $line, $name, $hasCode];
        $this->limits[$function] = $limits;
        if (null !== $page) {
            $this->entries[$page] = [$file, $line, [$function]];
        }
        if ([] !== $declared) {
            $this->declared[$function] = $declared;
            foreach ($declared as $effect) {
                $this->addEffect($function, $effect, '@hallpass-does', $file, $line);
            }
        }
    }

    private function addEffect(string $function, string $effect, string $label, string $file, int $line): void
    {
        // The annotation says what the calls that cannot be followed do, but it does not hide the others
        if (isset($this->declared[$function]) && str_starts_with($effect, 'unknown')) {
            return;
        }
        $this->effects[$function][$effect] ??= [[$label, $file, $line, '']];
    }

    /**
     * @param TargetRow $row
     */
    private function addCall(string $file, array $row): void
    {
        [, $caller, $line, $function, $class, $method, $dispatch, $label, $declared, $isHarmless, $messages] = $row;

        $targets = [];
        if (isset($this->functions[$function]) && ($this->functions[$function][3] || isset($this->declared[$function]))) {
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

        // The annotation of a library is all that is known about it. In the analysed code, it is one more target
        $declared = isset($this->functions[$function]) ? null : $declared;
        if ([] === $targets && null === $declared && !$isHarmless) {
            $this->addEffect($caller, 'unknown: '.$label, $label, $file, $line);
        }
        foreach ($declared ?? [] as $effect) {
            $this->addEffect($caller, $effect, $label, $file, $line);
        }
        foreach (array_keys($targets) as $target) {
            $this->callers[$target][$caller] ??= [$label, $file, $line, $target];
        }
        $this->buses->addCall($caller, array_keys($targets), $messages, $label, $file, $line);
    }

    /**
     * Joins the calls to message buses with the handlers of their messages.
     */
    private function addMessages(): void
    {
        $general = [];
        foreach ($this->buses->messages($this->ancestors) as $sent) {
            if ($this->buses->isGeneral($sent[1], $this->ancestors)) {
                $general[] = $sent;
            } else {
                $this->addMessage(...$sent);
            }
        }
        if ([] === $general) {
            return;
        }

        // $bus->publish(...$order->pullEvents()): it only says "an event". These are the ones that the caller, or what it
        // calls, has created. Their handlers may create more, so repeat it until there is nothing new.
        $found = [];
        do {
            $isNew = false;
            $calls = [];
            foreach ($this->callers as $target => $callers) {
                foreach ($callers as $caller => $unused) {
                    $calls[$caller][] = $target;
                }
            }
            foreach ($general as $index => [$caller, $message, , $label, $file, $line]) {
                foreach ($this->createdBy($caller, $calls) as $class) {
                    if (!isset($found[$index][$class]) && in_array(strtolower($message), [strtolower($class), ...$this->ancestors[strtolower($class)] ?? []], true)) {
                        $found[$index][$class] = $isNew = true;
                        $this->addMessage($caller, $class, $this->buses->handlersOf(strtolower($class), $this->ancestors), $label, $file, $line);
                    }
                }
            }
        } while ($isNew);
        foreach ($general as $index => $sent) {
            if (!isset($found[$index])) {
                $this->addMessage(...$sent);
            }
        }
    }

    /**
     * @param list<string> $handlers
     */
    private function addMessage(string $caller, string $message, array $handlers, string $label, string $file, int $line): void
    {
        $this->addEffect($caller, 'message: '.$message, $label, $file, $line);
        foreach ($handlers as $handler) {
            if (isset($this->functions[$handler]) && $handler !== $caller) {
                $this->callers[$handler][$caller] ??= [$label, $file, $line, $handler];
            }
        }
    }

    /**
     * Classes of the objects that a function creates, also through its calls.
     *
     * @param array<string, list<string>> $calls
     *
     * @return list<string>
     */
    private function createdBy(string $function, array $calls): array
    {
        $classes = [];
        $seen = [$function => true];
        $pending = [$function];
        while ([] !== $pending) {
            $current = array_pop($pending);
            $classes += $this->created[$current] ?? [];
            foreach ($calls[$current] ?? [] as $target) {
                if (!isset($seen[$target])) {
                    $seen[$target] = true;
                    $pending[] = $target;
                }
            }
        }

        return array_keys($classes);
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
