<?php

declare(strict_types=1);

namespace Hallpass\Collector;

use Hallpass\Pattern;

/**
 * Classes and functions whose code counts.
 */
final class Scoped
{
    private string $ignored;

    /**
     * @param list<string> $ignore
     */
    public function __construct(array $ignore)
    {
        $this->ignored = Pattern::compile($ignore);
    }

    public function contains(string $name): bool
    {
        return 1 !== preg_match($this->ignored, $name);
    }
}
