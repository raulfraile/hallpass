<?php

declare(strict_types=1);

namespace Hallpass\Rule;

use Hallpass\Graph\Graph;
use Hallpass\Permissions\Permissions;
use Hallpass\Permissions\PermissionsFile;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Compares what each entry point does with what the file allows.
 *
 * Its errors cannot be ignored, as that would hide the change that somebody has to review.
 *
 * @implements Rule<CollectedDataNode>
 */
final class PermissionsRule implements Rule
{
    private const UPDATE = 'If it is right, run "phpstan analyse --error-format=hallpass" and review the changes.';

    public function __construct(private PermissionsFile $file) {}

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        // Without the rest of the files, most of the effects are missing
        if ($node->isOnlyFilesAnalysis()) {
            return [];
        }

        $allowed = $this->file->read();
        $entries = Graph::fromCollectedData($node)->entries();
        $errors = [];
        foreach ($entries as $name => ['file' => $file, 'line' => $line, 'effects' => $effects]) {
            $found = array_keys($effects);
            if (!isset($allowed[$name])) {
                $errors[] = self::error(
                    null === $allowed ? 'missingFile' : 'newEntry',
                    sprintf('%s is not in %s. It does: %s.', self::shorten($name), basename($this->file->path()), [] === $found ? 'nothing' : implode('; ', Permissions::group($found))),
                    $file,
                    $line,
                    ['entry' => $name, 'add' => $found],
                );
                continue;
            }
            foreach (array_diff($found, $allowed[$name]) as $effect) {
                $errors[] = self::error('newEffect', sprintf('%s may not do this: %s.', self::shorten($name), $effect), $file, $line, ['entry' => $name, 'add' => [$effect]], Path::describe($effects[$effect]));
            }
            $unused = array_values(array_diff($allowed[$name], $found));
            if ([] !== $unused) {
                $errors[] = self::error('unusedEffect', sprintf('%s no longer does this: %s.', self::shorten($name), implode('; ', Permissions::group($unused))), $file, $line, ['entry' => $name, 'remove' => $unused]);
            }
        }
        foreach (array_diff_key($allowed ?? [], $entries) as $name => $effects) {
            $errors[] = self::error('unusedEntry', sprintf('%s no longer exists, but it is in %s.', self::shorten($name), basename($this->file->path())), $this->file->path(), 1, ['entry' => $name, 'delete' => true]);
        }

        return $errors;
    }

    /**
     * @param array{entry: string, add?: list<string>, remove?: list<string>, delete?: bool} $change what the formatter has to write
     */
    private static function error(string $identifier, string $message, string $file, int $line, array $change, ?string $path = null): IdentifierRuleError
    {
        $builder = RuleErrorBuilder::message($message)
            ->identifier('hallpass.'.$identifier)
            ->file($file)
            ->line($line)
            ->metadata(['hallpass' => $change])
            ->nonIgnorable();
        if (null !== $path) {
            $builder->addTip($path);
        }

        return $builder->addTip(self::UPDATE)->build();
    }

    /** The name in the file has the class too, that the error already shows */
    private static function shorten(string $name): string
    {
        [$label, $class] = explode('  ', $name, 2) + [1 => ''];

        return in_array($label, ['event', 'message', 'schedule', 'command', 'method', 'page', 'job', 'middleware'], true) ? $class : $label;
    }
}
