<?php

declare(strict_types=1);

namespace Hallpass\Collector;

use Hallpass\Pattern;
use PHPStan\Analyser\Scope;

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

    public function contains(string $name, Scope $scope): bool
    {
        // The name of an anonymous class does not have its namespace
        if (str_starts_with($name, 'AnonymousClass')) {
            $name = $scope->getNamespace().'\\'.$name;
        }

        return 1 !== preg_match($this->ignored, $name);
    }
}
