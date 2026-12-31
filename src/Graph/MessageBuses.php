<?php

declare(strict_types=1);

namespace Hallpass\Graph;

/**
 * Finds the message buses of a project, and who handles each message.
 *
 * There is no standard name for a bus nor for its methods. But all of them give the message that they receive to
 * another bus, until a known one, such as the one of Symfony Messenger.
 *
 * @phpstan-import-type Message from Graph
 * @phpstan-import-type DispatchRow from Graph
 * @phpstan-import-type Handler from Graph
 */
final class MessageBuses
{
    /** @var array<string, list<string>> methods that handle exactly each class */
    private array $handlers = [];
    /** @var array<string, list<string>> methods that handle each class and its descendants */
    private array $parentHandlers = [];
    /** @var list<array{string, Message, string, string, int}> caller, message, label, file and line */
    private array $dispatches = [];
    /** @var list<array{string, list<string>, array<int, Message>, string, string, int}> caller, targets, messages, label, file and line */
    private array $calls = [];
    /** @var array<string, array<int, true>> parameters of each function that go to a bus */
    private array $buses = [];
    /** @var list<array{string, string, string, string, int}> */
    private array $unknown = [];
    /** @var array<string, true>|null */
    private ?array $generalMessages = null;

    /**
     * @param list<Handler> $handlers
     */
    public function addHandlers(string $class, array $handlers): void
    {
        foreach ($handlers as [$message, $method, $withDescendants]) {
            if ($withDescendants) {
                $this->parentHandlers[$message][] = $class.'::'.$method;
            } else {
                $this->handlers[$message][] = $class.'::'.$method;
            }
        }
    }

    /**
     * @param DispatchRow $row
     */
    public function addDispatch(string $file, array $row): void
    {
        [, $caller, $line, $label, $message] = $row;
        $this->dispatches[] = [$caller, $message, $label, $file, $line];
    }

    /**
     * @param list<string>        $targets
     * @param array<int, Message> $messages
     */
    public function addCall(string $caller, array $targets, array $messages, string $label, string $file, int $line): void
    {
        if ([] !== $targets) {
            $this->calls[] = [$caller, $targets, $messages, $label, $file, $line];
        }
    }

    /**
     * The messages that each function sends, with the methods that handle them.
     *
     * @param array<string, list<string>> $ancestors
     *
     * @return list<array{string, string, list<string>, string, string, int}> function, message, handlers, label, file and line
     */
    public function messages(array $ancestors): array
    {
        $this->findBuses();

        $sent = $this->dispatches;
        $called = [];
        foreach ($this->calls as [$caller, $targets, $messages, $label, $file, $line]) {
            $parameters = [];
            foreach ($targets as $target) {
                $parameters += $this->buses[$target] ?? [];
                $called[$target] = true;
            }
            foreach ($parameters as $parameter => $unused) {
                $sent[] = [$caller, $messages[$parameter] ?? [null, []], $label, $file, $line];
            }
        }

        $result = [];
        foreach ($sent as [$caller, [$parameter, $classes], $label, $file, $line]) {
            foreach ([] === $classes ? ['*'] : $classes as $class) {
                $short = substr((string) strrchr('\\'.$class, '\\'), 1);
                $name = '*' === $class ? $label : str_replace('()', '('.$short.')', $label);
                $handlers = $this->handlersOf(strtolower($class), $ancestors);
                // Its callers know the real class. Without them, it may be the parameter of a controller
                if (null !== $parameter && (isset($called[$caller]) || [] === $handlers)) {
                    $this->unknown[] = [$caller, $class, $label, $file, $line];
                    continue;
                }
                $result[] = [$caller, $class, $handlers, $name, $file, $line];
            }
        }

        return $result;
    }

    /**
     * Whether a message is only the type of others that have a handler, such as DomainEvent.
     *
     * @param array<string, list<string>> $ancestors
     */
    public function isGeneral(string $message, array $ancestors): bool
    {
        if (null === $this->generalMessages) {
            $this->generalMessages = [];
            foreach ([...array_keys($this->handlers), ...array_keys($this->parentHandlers)] as $handled) {
                $this->generalMessages += array_fill_keys($ancestors[$handled] ?? [], true);
            }
        }

        return isset($this->generalMessages[strtolower($message)]);
    }

    /**
     * Messages that a bus sends, and that only its callers know.
     *
     * @return list<array{string, string, string, string, int}> function, class, label, file and line
     */
    public function unknownMessages(): array
    {
        return $this->unknown;
    }

    /**
     * A function that gives one of its parameters to a bus is a bus.
     */
    private function findBuses(): void
    {
        $callers = [];
        foreach ($this->calls as $index => [, $targets]) {
            foreach ($targets as $target) {
                $callers[$target][] = $index;
            }
        }

        $pending = [];
        foreach ($this->dispatches as [$caller, [$parameter]]) {
            if (null !== $parameter && !isset($this->buses[$caller][$parameter])) {
                $this->buses[$caller][$parameter] = true;
                $pending[] = [$caller, $parameter];
            }
        }
        while ([] !== $pending) {
            [$bus, $position] = array_pop($pending);
            foreach ($callers[$bus] ?? [] as $index) {
                [$caller, , $messages] = $this->calls[$index];
                $parameter = $messages[$position][0] ?? null;
                if (null !== $parameter && !isset($this->buses[$caller][$parameter])) {
                    $this->buses[$caller][$parameter] = true;
                    $pending[] = [$caller, $parameter];
                }
            }
        }
    }

    /**
     * @param array<string, list<string>> $ancestors
     *
     * @return list<string>
     */
    public function handlersOf(string $message, array $ancestors): array
    {
        $handlers = [...$this->handlers[$message] ?? [], ...$this->parentHandlers[$message] ?? []];
        foreach ($ancestors[$message] ?? [] as $ancestor) {
            $handlers = [...$handlers, ...$this->parentHandlers[$ancestor] ?? []];
        }

        // A bus also receives messages, but it does not handle them
        return array_values(array_unique(array_filter($handlers, fn(string $handler): bool => !isset($this->buses[$handler]))));
    }
}
