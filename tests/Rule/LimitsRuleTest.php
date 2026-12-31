<?php

declare(strict_types=1);

namespace Hallpass\Tests\Rule;

use Hallpass\Collector\CallCollector;
use Hallpass\Collector\ClassCollector;
use Hallpass\Effects;
use Hallpass\Rule\LimitsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<LimitsRule>
 */
final class LimitsRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new LimitsRule([], new Effects());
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
        return [__DIR__.'/../../extension.neon'];
    }

    public function testAnnotations(): void
    {
        $file = __DIR__.'/data/limits.php';
        require_once $file;
        $expected = [];
        foreach (explode("\n", (string) file_get_contents($file)) as $index => $line) {
            if (1 === preg_match('~// error: (.+)$~', $line, $match)) {
                $expected[] = ($index + 1).': Hallpass\Examples\Limits\\'.$match[1];
            }
        }
        $actual = [];
        foreach ($this->gatherAnalyserErrors([$file]) as $error) {
            $actual[] = $error->getLine().': '.$error->getMessage();
        }
        sort($actual, SORT_NATURAL);

        self::assertSame($expected, $actual);
    }
}
