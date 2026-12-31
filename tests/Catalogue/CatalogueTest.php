<?php

declare(strict_types=1);

namespace Hallpass\Tests\Catalogue;

use Hallpass\Catalogue\Catalogue;
use PhpParser\Node\Name;
use PHPStan\Testing\PHPStanTestCase;

final class CatalogueTest extends PHPStanTestCase
{
    public static function getAdditionalConfigFiles(): array
    {
        return [__DIR__.'/../../extension.neon'];
    }

    /**
     * A function that is missing is shown as "unknown" in the projects that use it.
     */
    public function testAllTheFunctionsOfPhpAreKnown(): void
    {
        $catalogue = self::getContainer()->getByType(Catalogue::class);
        $provider = self::createReflectionProvider();
        $unknown = [];
        foreach (get_defined_functions()['internal'] as $name) {
            if ($provider->hasFunction(new Name($name), null) && null === $catalogue->function($provider->getFunction(new Name($name), null))) {
                $unknown[] = $name;
            }
        }

        self::assertSame([], $unknown);
    }
}
