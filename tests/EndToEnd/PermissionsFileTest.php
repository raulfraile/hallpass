<?php

declare(strict_types=1);

namespace Hallpass\Tests\EndToEnd;

use PHPUnit\Framework\TestCase;

/**
 * The life of the permissions file, with the real command of PHPStan and its cache.
 */
final class PermissionsFileTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/hallpass-'.bin2hex(random_bytes(4));
        mkdir($this->directory.'/src', recursive: true);
        copy(__DIR__.'/app/src/App.php', $this->directory.'/src/App.php');
        $root = dirname(__DIR__, 2);
        file_put_contents($this->directory.'/phpstan.neon', <<<NEON
            includes:
                - $root/extension.neon
            parameters:
                level: 0
                paths: [src]
                tmpDir: cache
                bootstrapFiles: [$root/tests/stubs/vendor.php]
                hallpass:
                    file: %currentWorkingDirectory%/hallpass.json
            NEON);
    }

    protected function tearDown(): void
    {
        exec('rm -rf '.escapeshellarg($this->directory));
    }

    public function testCycle(): void
    {
        [$exitCode, $errors] = $this->analyse();
        self::assertSame(1, $exitCode);
        self::assertSame(array_fill(0, 4, 'hallpass.missingFile'), array_column($errors, 'identifier'));

        $this->update();
        self::assertSame(<<<'JSON'
            {
                "ANY /invoices/help  App\\InvoiceController::help": [],
                "GET /invoices/{id}  App\\InvoiceController::show": [
                    "database.read: invoices"
                ],
                "app:clean  App\\CleanCommand": [
                    "disk.write"
                ],
                "event  App\\Listener::onRequest": [
                    "clock"
                ]
            }

            JSON, $this->permissions());
        self::assertSame([0, []], $this->analyse());

        // Something new, three calls below the controller
        $this->replace('src/App.php', "        return \$this->connection->fetch", "        file_get_contents('https://api.example.com/x');\n        return \$this->connection->fetch");
        [$exitCode, $errors] = $this->analyse();
        self::assertSame(1, $exitCode);
        self::assertCount(1, $errors);
        self::assertSame('hallpass.newEffect', $errors[0]['identifier']);
        self::assertSame('GET /invoices/{id} may not do this: network: api.example.com.', $errors[0]['message']);
        self::assertStringContainsString('Path: InvoiceService::show() (App.php:39) → Invoices::find() (App.php:27) → file_get_contents() (App.php:16)', $errors[0]['tip']);

        $before = explode("\n", $this->permissions());
        $this->update();
        $after = explode("\n", $this->permissions());
        self::assertSame(['        "database.read: invoices",', '        "network: api.example.com"'], array_values(array_diff($after, $before)));
        self::assertSame([0, []], $this->analyse());

        // Only the file changes, and not the code
        $this->replace('hallpass.json', '"disk.write"', '"disk.write", "email"');
        [, $errors] = $this->analyse();
        self::assertSame(['app:clean no longer does this: email.'], array_column($errors, 'message'));

        // The entry is renamed
        $this->replace('src/App.php', "'app:clean'", "'app:purge'");
        [, $errors] = $this->analyse();
        self::assertEqualsCanonicalizing(['hallpass.newEntry', 'hallpass.unusedEntry'], array_column($errors, 'identifier'));
        $this->update();
        self::assertStringContainsString('app:purge', $this->permissions());
        self::assertStringNotContainsString('app:clean', $this->permissions());
        self::assertSame([0, []], $this->analyse());
    }

    public function testAnErrorCannotBeIgnored(): void
    {
        $this->update();
        $this->replace('src/App.php', "    #[Route('/help')]\n    public function help(): string\n    {", "    #[Route('/help')]\n    public function help(): string // @phpstan-ignore hallpass.newEffect\n    {\n        time();");

        [, $errors] = $this->analyse();
        self::assertContains('hallpass.newEffect', array_column($errors, 'identifier'));
    }

    public function testOneFileAloneSaysNothing(): void
    {
        self::assertSame([0, []], $this->analyse('src/App.php'));
    }

    public function testEntryPointsOfTheProject(): void
    {
        $this->replace('phpstan.neon', "    hallpass:\n", "    hallpass:\n        entryPoints: ['App\*Service::show', 'App\Invoices::find()']\n");
        $this->update();

        self::assertStringContainsString('"method  App\\\\InvoiceService::show": [', $this->permissions());
        self::assertStringContainsString('"method  App\\\\Invoices::find": [', $this->permissions());
        self::assertSame(6, substr_count($this->permissions(), '": ['));
        self::assertSame([0, []], $this->analyse());
    }

    public function testPages(): void
    {
        mkdir($this->directory.'/public');
        file_put_contents($this->directory.'/public/index.php', <<<'PHP'
            <?php
            spl_autoload_register(static function (string $class): void { require __DIR__.'/'.$class.'.php'; });
            require dirname(__DIR__).'/src/boot.php';
            $run = static fn(): int => random_int(1, 2);
            echo $run();
            load();
            cache();
            PHP);
        file_put_contents($this->directory.'/public/other.php', '<?php require $_GET["x"];');
        file_put_contents($this->directory.'/src/boot.php', '<?php getenv("X"); function load(): void { unlink("/tmp/x"); } function cache(): void {}');
        $this->replace('phpstan.neon', 'paths: [src]', 'paths: [src, public]');
        $this->update();
        self::assertStringNotContainsString('page', $this->permissions());

        $this->replace('phpstan.neon', "    hallpass:\n", "    hallpass:\n        pages: ['public/*.php']\n");
        [, $errors] = $this->analyse();
        self::assertSame([
            'public/index.php is not in hallpass.json. It does: disk.write; environment; random.',
            'public/other.php is not in hallpass.json. It does: unknown: include of a computed file.',
        ], array_column($errors, 'message'));

        $this->update();
        self::assertStringContainsString('"page  public/index.php": [', $this->permissions());
        self::assertSame([0, []], $this->analyse());
    }

    public function testLaravel(): void
    {
        unlink($this->directory.'/src/App.php');
        mkdir($this->directory.'/routes');
        copy(__DIR__.'/laravel/app/App.php', $this->directory.'/src/App.php');
        copy(__DIR__.'/laravel/routes/web.php', $this->directory.'/routes/web.php');
        $this->replace('phpstan.neon', 'paths: [src]', 'paths: [src, routes]');
        $this->replace('phpstan.neon', '/tests/stubs/vendor.php]', '/tests/stubs/vendor.php, '.dirname(__DIR__).'/stubs/laravel.php]');
        $this->update();

        self::assertSame([
            'GET /admin/list  App\Http\UserController::index' => ['random'],
            'GET /admin/time/{user}  routes/web.php' => ['clock', 'database.read: App\Models\User'],
            'GET /ping  App\Http\PingController' => ['network: api.example.com'],
            'GET /teams  App\Http\TeamController::index' => [],
            'GET /users  App\Http\UserController::index' => ['random'],
            'GET /users/{id}  App\Http\UserController::show' => ['database.read: App\Models\User', 'random'],
            'GET /version  routes/web.php' => ['environment'],
            'GET|POST /admin/users/{user}  App\Http\UserController::show' => ['database.read: App\Models\User', 'random'],
            'POST /users  App\Http\UserController::store' => ['database.write: App\Models\User', 'environment', 'random'],
            'app:clean  routes/web.php' => ['disk.write'],
            'event  App\Listeners\Welcome::handle' => ['clock'],
            'job  App\Jobs\CleanUp' => ['disk.write'],
            'middleware  App\Http\CheckAge' => [],
            'users:prune  App\Console\PruneCommand' => ['clock'],
        ], json_decode($this->permissions(), true));
        self::assertSame([0, []], $this->analyse());

        $this->replace('routes/web.php', "return getenv('VERSION');", "return getenv('VERSION').time();");
        [, $errors] = $this->analyse();
        self::assertSame(['GET /version may not do this: clock.'], array_column($errors, 'message'));
    }

    public function testLimits(): void
    {
        $this->update();
        $this->replace('phpstan.neon', "    hallpass:\n", "    hallpass:\n        limits:\n            'App\\*Service': []\n            'App\\Invoice*': [database.read]\n");
        $this->replace('src/App.php', "    #[AsEventListener]\n", "    /** @hallpass-only random */\n    #[AsEventListener]\n");
        [, $errors] = $this->analyse();

        self::assertSame([
            'App\\InvoiceService::show() may only do this: nothing. It also does: database.read: invoices.',
            'App\\Listener::onRequest() may only do this: random. It also does: clock.',
        ], array_column($errors, 'message'));
        self::assertSame(['hallpass.limit', 'hallpass.limit'], array_column($errors, 'identifier'));
    }

    /**
     * @return array{int, list<array{message: string, identifier: string, tip: string}>}
     */
    private function analyse(string $path = ''): array
    {
        [$exitCode, $output] = $this->runCommand('--error-format=json '.$path);
        /** @var array{errors: list<string>, files: array<string, array{messages: list<array{message: string, identifier: string, tip?: string}>}>} $data */
        $data = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([], $data['errors']);
        $errors = [];
        foreach ($data['files'] as $file) {
            foreach ($file['messages'] as $message) {
                $errors[] = ['message' => $message['message'], 'identifier' => $message['identifier'], 'tip' => $message['tip'] ?? ''];
            }
        }

        return [$exitCode, $errors];
    }

    private function update(): void
    {
        [$exitCode, $output] = $this->runCommand('--error-format=hallpass');
        self::assertStringContainsString('hallpass.json updated', $output);
        self::assertSame(0, $exitCode, $output);
    }

    /**
     * @return array{int, string}
     */
    private function runCommand(string $arguments): array
    {
        $command = sprintf('cd %s && %s %s analyse --no-progress %s 2>/dev/null', escapeshellarg($this->directory), escapeshellarg(PHP_BINARY), escapeshellarg(dirname(__DIR__, 2).'/vendor/bin/phpstan'), $arguments);
        exec($command, $output, $exitCode);

        return [$exitCode, implode("\n", $output)];
    }

    private function permissions(): string
    {
        return (string) file_get_contents($this->directory.'/hallpass.json');
    }

    private function replace(string $file, string $old, string $new): void
    {
        $content = (string) file_get_contents($this->directory.'/'.$file);
        self::assertSame(1, substr_count($content, $old));
        file_put_contents($this->directory.'/'.$file, str_replace($old, $new, $content));
    }
}
