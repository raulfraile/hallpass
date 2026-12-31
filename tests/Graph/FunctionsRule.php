<?php

declare(strict_types=1);

namespace Hallpass\Tests\Graph;

use Hallpass\Graph\Graph;
use Hallpass\Permissions\Permissions;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Reports what each function does, to test it.
 *
 * @implements Rule<CollectedDataNode>
 */
final class FunctionsRule implements Rule
{
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $graph = Graph::fromCollectedData($node);
        $errors = [];
        foreach ($graph->functions() as $id => [$file, $line]) {
            $effects = Permissions::group(array_keys($graph->effects($id)));
            if ([] !== $effects) {
                $errors[] = RuleErrorBuilder::message(implode('; ', $effects))->identifier('hallpass.test')->file($file)->line($line)->build();
            }
        }

        return $errors;
    }
}
