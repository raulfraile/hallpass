<?php

declare(strict_types=1);

namespace Hallpass\Tests\Permissions;

use Hallpass\Permissions\PermissionsFile;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class PermissionsFileTest extends TestCase
{
    private string $path;

    protected function setUp(): void
    {
        $this->path = (string) tempnam(sys_get_temp_dir(), 'hallpass');
    }

    protected function tearDown(): void
    {
        @unlink($this->path);
    }

    public function testDetailsShareALine(): void
    {
        $file = new PermissionsFile($this->path);
        $file->write(['b' => ['network: b.example', 'clock', 'network: a.example', 'clock'], 'a' => []]);

        self::assertSame(<<<'JSON'
            {
                "a": [],
                "b": [
                    "clock",
                    "network: a.example, b.example"
                ]
            }

            JSON, file_get_contents($this->path));
        self::assertSame(['a' => [], 'b' => ['clock', 'network: a.example', 'network: b.example']], $file->read());
    }

    public function testWithoutEntriesItIsAnObject(): void
    {
        $file = new PermissionsFile($this->path);
        $file->write([]);

        self::assertSame("{}\n", file_get_contents($this->path));
        self::assertSame([], $file->read());
    }

    public function testThereMayBeNoFile(): void
    {
        self::assertNull((new PermissionsFile('/does/not/exist.json'))->read());
    }

    public function testAConflictIsNotAnEmptyFile(): void
    {
        file_put_contents($this->path, "{\n<<<<<<< HEAD\n}");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('is not valid JSON');
        (new PermissionsFile($this->path))->read();
    }

    public function testOtherContentIsNotValid(): void
    {
        file_put_contents($this->path, '{"a": "clock"}');

        $this->expectException(RuntimeException::class);
        (new PermissionsFile($this->path))->read();
    }
}
