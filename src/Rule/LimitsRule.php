<?php

declare(strict_types=1);

namespace Hallpass\Rule;

use Hallpass\Attribute\Effect;
use Hallpass\Graph\Graph;
use Hallpass\Pattern;
use InvalidArgumentException;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Compares what each function does with the limits of the configuration and of #[Only].
 *
 * @implements Rule<CollectedDataNode>
 */
final class LimitsRule implements Rule
{
    /** @var array<string, array{string, list<string>}> pattern and allowed effects, by regular expression */
    private array $limits = [];

    /**
     * @param array<string, list<string>> $limits
     */
    public function __construct(array $limits)
    {
        foreach ($limits as $pattern => $effects) {
            foreach ($effects as $effect) {
                if (null === Effect::tryFrom($effect)) {
                    throw new InvalidArgumentException(sprintf('"%s" is not an effect. Use one of these in hallpass.limits: %s.', $effect, implode(', ', array_column(Effect::cases(), 'value'))));
                }
            }
            $this->limits[Pattern::compile([$pattern])] = [$pattern, $effects];
        }
    }

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        if ($node->isOnlyFilesAnalysis()) {
            return [];
        }

        $graph = Graph::fromCollectedData($node);
        $forbidden = [];
        $unused = $this->limits;
        foreach ($graph->functions() as $id => $function) {
            $limits = $graph->limits($id);
            foreach ($this->limits as $pattern => [, $effects]) {
                if (1 === preg_match($pattern, $id)) {
                    unset($unused[$pattern]);
                    $limits[] = $effects;
                }
            }
            if ([] === $limits) {
                continue;
            }
            // The strictest one wins: all of them must allow it
            $allowed = array_intersect(...$limits, ...[$limits[0]]);
            foreach ($graph->effects($id) as $effect => $path) {
                $kind = explode(': ', $effect, 2)[0];
                if (!in_array($kind, $allowed, true)) {
                    $forbidden[$id][$kind] ??= [$effect, $path, $allowed];
                }
            }
        }

        $errors = [];
        foreach ($unused as [$pattern]) {
            // A mistake in the name would look like a limit that nobody breaks
            $errors[] = RuleErrorBuilder::message(sprintf('The limit "%s" does not match any class or function.', $pattern))
                ->identifier('hallpass.unusedLimit')
                ->build();
        }
        foreach ($forbidden as $id => $kinds) {
            [$file, $line, $name] = $graph->functions()[$id];
            foreach ($kinds as $kind => [$effect, $path, $allowed]) {
                // It is enough to report the last function that breaks the limit, and not all its callers
                if (isset($forbidden[$path[0][3]][$kind])) {
                    continue;
                }
                $errors[] = RuleErrorBuilder::message(sprintf('%s() may only do this: %s. It also does: %s.', $name, [] === $allowed ? 'nothing' : implode(', ', $allowed), $effect))
                    ->identifier('hallpass.limit')
                    ->file($file)
                    ->line($line)
                    ->addTip(Path::describe($path))
                    ->build();
            }
        }

        return $errors;
    }
}
