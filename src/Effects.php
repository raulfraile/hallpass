<?php

declare(strict_types=1);

namespace Hallpass;

use InvalidArgumentException;

/**
 * The effects that exist: the ones of Hallpass, and the ones that the project adds in "customEffects".
 */
final class Effects
{
    /** @var non-empty-list<string> */
    public array $names;

    /**
     * @param list<string> $custom
     */
    public function __construct(array $custom = [])
    {
        $this->names = array_column(Effect::cases(), 'value');
        foreach ($custom as $name) {
            if (1 !== preg_match('/^[a-z][a-z0-9_-]*(?:\.[a-z0-9_-]+)?$/', $name) || in_array($name, [...$this->names, 'none'], true)) {
                throw new InvalidArgumentException(sprintf('"%s" is not valid in hallpass.customEffects: use a new name in lower case, such as "payment" or "ai.prompt".', $name));
            }
            $this->names[] = $name;
        }
    }

    public function has(string $name): bool
    {
        return in_array($name, $this->names, true);
    }

    /**
     * Whether it is right in "effects": "network", "clock+random", "database.read: users", "sql(0):database.read"...
     */
    public function isValid(string $effect): bool
    {
        foreach (explode('+', $effect) as $part) {
            $kind = (string) preg_replace(['/^\w+\(\d*\):/', '/: .*$/s'], '', $part);
            if ('none' !== $kind && !$this->has($kind) && 1 !== preg_match('/^(?:url|now|open)\(\d+\)$/', $kind)) {
                return false;
            }
        }

        return true;
    }
}
