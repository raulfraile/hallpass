<?php

declare(strict_types=1);

namespace Hallpass\Tests\Annotation;

use Hallpass\Effects;
use Hallpass\Rule\AnnotationsRule;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<AnnotationsRule>
 */
final class AnnotationsRuleTest extends RuleTestCase
{
    protected function getRule(): Rule
    {
        return new AnnotationsRule(new Effects());
    }

    public function testMistakes(): void
    {
        $file = __DIR__.'/data/annotations.php';
        require_once $file;
        $expected = [];
        foreach (explode("\n", (string) file_get_contents($file)) as $index => $line) {
            if (1 === preg_match('~// error: (.+)$~', $line, $match)) {
                $expected[] = ($index + 1).': '.$match[1];
            }
        }
        $actual = [];
        foreach ($this->gatherAnalyserErrors([$file]) as $error) {
            // Without the list of effects
            $actual[] = $error->getLine().': '.preg_replace('/ Use these, .+/', '', $error->getMessage());
        }
        sort($actual, SORT_NATURAL);

        self::assertSame($expected, $actual);
    }
}
