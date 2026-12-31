<?php

declare(strict_types=1);

namespace Hallpass\Tests;

use Hallpass\Pattern;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PatternTest extends TestCase
{
    #[DataProvider('provideNames')]
    public function testMatch(string $pattern, string $name, bool $matches): void
    {
        self::assertSame($matches, 1 === preg_match(Pattern::compile([$pattern]), $name));
    }

    /**
     * @return iterable<array{string, string, bool}>
     */
    public static function provideNames(): iterable
    {
        yield ['App\Domain\*', 'app\domain\invoice\invoice::total', true];
        yield ['App\*Service', 'App\InvoiceService::show', true];
        yield ['App\*Service', 'App\InvoiceServices::show', false];
        yield ['App\Report', 'App\Report', true];
        yield ['\App\Report::show', 'App\Report::show', true];
        yield ['App\Report::show', 'App\Report::showAll', false];
        yield ['App\Domain\*', 'Other\App\Domain\X', false];
        yield ['str*()', 'strlen()', true];
    }

    public function testNoPatternsMatchNothing(): void
    {
        self::assertSame(0, preg_match(Pattern::compile([]), ''));
    }
}
