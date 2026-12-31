<?php

declare(strict_types=1);

namespace Hallpass\Tests\Graph;

use Hallpass\Collector\CallCollector;
use Hallpass\Collector\ClassCollector;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Each function of the examples has a comment with what it does, such as "// does: clock; disk.read". Without it, the
 * function must do nothing.
 *
 * @extends RuleTestCase<FunctionsRule>
 */
final class GraphTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new FunctionsRule();
    }

    protected function getCollectors(): array
    {
        return [
            self::getContainer()->getByType(CallCollector::class),
            self::getContainer()->getByType(ClassCollector::class),
        ];
    }

    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__.'/../../extension.neon', __DIR__.'/data/project.neon'];
    }

    #[DataProvider('provideExamples')]
    public function testExample(string $file): void
    {
        require_once $file;
        $expected = [];
        foreach (explode("\n", (string) file_get_contents($file)) as $index => $line) {
            if (1 === preg_match('~// does: (.+)$~', $line, $match)) {
                $expected[] = ($index + 1).': '.$match[1];
            }
        }
        $actual = [];
        foreach ($this->gatherAnalyserErrors([$file]) as $error) {
            $actual[] = $error->getLine().': '.$error->getMessage();
        }
        sort($expected, SORT_NATURAL);
        sort($actual, SORT_NATURAL);
        self::assertSame($expected, $actual);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function provideExamples(): iterable
    {
        foreach ((array) glob(__DIR__.'/data/*.php') as $file) {
            yield basename((string) $file, '.php') => [(string) $file];
        }
    }
}
