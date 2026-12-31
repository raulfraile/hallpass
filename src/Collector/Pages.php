<?php

declare(strict_types=1);

namespace Hallpass\Collector;

use Hallpass\Pattern;
use PHPStan\Node\FileNode;

/**
 * Files that are entry points by themselves, such as "public/index.php" without a framework.
 */
final class Pages
{
    private string $directory;
    private string $pages;

    /**
     * @param string       $file  the permissions file: the names of the pages start in its folder
     * @param list<string> $pages
     */
    public function __construct(string $file, array $pages)
    {
        $directory = realpath(dirname($file));
        $this->directory = str_replace('\\', '/', false === $directory ? dirname($file) : $directory).'/';
        $this->pages = Pattern::compile($pages);
    }

    /**
     * The name of the entry of a file, or null if it is not a page.
     */
    public function name(string $file): ?string
    {
        $path = realpath($file);
        $path = str_replace('\\', '/', false === $path ? $file : $path);
        if (!str_starts_with($path, $this->directory)) {
            return null;
        }
        $path = substr($path, strlen($this->directory));

        return 1 === preg_match($this->pages, $path) ? 'page  '.$path : null;
    }

    /**
     * The path of a file, from the folder of the permissions file if it is inside.
     */
    public function relative(string $file): string
    {
        $path = realpath($file);
        $path = str_replace('\\', '/', false === $path ? $file : $path);

        return str_starts_with($path, $this->directory) ? substr($path, strlen($this->directory)) : basename($path);
    }

    public function line(FileNode $node): int
    {
        return ($node->getNodes()[0] ?? $node)->getStartLine();
    }
}
