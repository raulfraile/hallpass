<?php

declare(strict_types=1);

namespace Hallpass\Permissions;

use PHPStan\Command\AnalysisResult;
use PHPStan\Command\ErrorFormatter\ErrorFormatter;
use PHPStan\Command\Output;

/**
 * Instead of showing the errors about permissions, updates the file: "phpstan analyse --error-format=hallpass".
 */
final class PermissionsErrorFormatter implements ErrorFormatter
{
    public function __construct(private PermissionsFile $file) {}

    public function formatErrors(AnalysisResult $analysisResult, Output $output): int
    {
        if ([] !== $analysisResult->getInternalErrorObjects()) {
            $output->writeLineFormatted('<error>PHPStan could not finish the analysis, so the permissions are not updated.</error>');

            return 1;
        }

        $permissions = $this->file->read() ?? [];
        $changes = 0;
        $others = count($analysisResult->getNotFileSpecificErrors());
        foreach ($analysisResult->getFileSpecificErrors() as $error) {
            /** @var array{entry?: string, add?: list<string>, remove?: list<string>, delete?: bool} $change */
            $change = $error->getMetadata()['hallpass'] ?? [];
            if (!isset($change['entry'])) {
                ++$others;
                continue;
            }
            ++$changes;
            $entry = $change['entry'];
            if ($change['delete'] ?? false) {
                unset($permissions[$entry]);
                continue;
            }
            $permissions[$entry] = array_values(array_diff([...$permissions[$entry] ?? [], ...$change['add'] ?? []], $change['remove'] ?? []));
        }

        $name = basename($this->file->path());
        if (0 === $changes && is_file($this->file->path())) {
            $output->writeLineFormatted(sprintf('%s is up to date.', $name));
        } else {
            $this->file->write($permissions);
            $output->writeLineFormatted(sprintf('<info>%s updated: %d %s, %d entry points. Review the changes before you commit them.</info>', $name, $changes, 1 === $changes ? 'change' : 'changes', count($permissions)));
        }
        if ($others > 0) {
            $output->writeLineFormatted(sprintf('<comment>PHPStan found %d other %s: run it without --error-format=hallpass to see %s.</comment>', $others, 1 === $others ? 'error' : 'errors', 1 === $others ? 'it' : 'them'));

            return 1;
        }

        return 0;
    }
}
