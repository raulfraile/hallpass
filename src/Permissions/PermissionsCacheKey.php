<?php

declare(strict_types=1);

namespace Hallpass\Permissions;

use PHPStan\Analyser\ResultCache\ResultCacheMetaExtension;

/**
 * Tells PHPStan not to reuse its results if the permissions change.
 */
final class PermissionsCacheKey implements ResultCacheMetaExtension
{
    public function __construct(private PermissionsFile $file) {}

    public function getKey(): string
    {
        return 'hallpass';
    }

    public function getHash(): string
    {
        return is_file($this->file->path()) ? (string) hash_file('sha256', $this->file->path()) : '';
    }
}
