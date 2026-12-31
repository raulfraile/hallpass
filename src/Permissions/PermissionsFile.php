<?php

declare(strict_types=1);

namespace Hallpass\Permissions;

use RuntimeException;

/**
 * The file with what each entry point may do, that is kept in the repository.
 */
final class PermissionsFile
{
    public function __construct(private string $path) {}

    public function path(): string
    {
        return $this->path;
    }

    /**
     * @return array<string, list<string>>|null effects by entry point, or null if there is no file
     */
    public function read(): ?array
    {
        if (!is_file($this->path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($this->path), true);
        if (!is_array($data)) {
            throw new RuntimeException(sprintf('"%s" is not valid JSON. If it has conflicts, solve them or delete it and create it again.', $this->path));
        }

        $permissions = [];
        foreach ($data as $entry => $lines) {
            if (!is_array($lines) || $lines !== array_filter($lines, 'is_string')) {
                throw new RuntimeException(sprintf('"%s" must have a list of texts in "%s".', $this->path, $entry));
            }
            $permissions[(string) $entry] = Permissions::split($lines);
        }

        return $permissions;
    }

    /**
     * @param array<string, list<string>> $permissions
     */
    public function write(array $permissions): void
    {
        ksort($permissions);
        $data = array_map(Permissions::group(...), $permissions);
        $json = json_encode((object) $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        if (false === @file_put_contents($this->path, $json."\n")) {
            throw new RuntimeException(sprintf('"%s" cannot be written.', $this->path));
        }
    }
}
