<?php

declare(strict_types=1);

namespace Hallpass\Annotation;

use Hallpass\Effect;
use Hallpass\Effects;

/**
 * The annotations of a PHPDoc comment: "@hallpass-only database.read, clock" and "@hallpass-does network".
 */
final class Annotations
{
    /** @var list<list<string>> allowed effects: all the lists must allow them */
    public array $only = [];
    /** @var list<string>|null declared effects */
    public ?array $does = null;
    /** It sends its first argument to its handler */
    public bool $dispatches = false;
    /** @var list<string> */
    public array $errors = [];

    public function __construct(?string $comment, private Effects $known)
    {
        if (null === $comment || false === stripos($comment, '@hallpass')) {
            return;
        }

        preg_match_all('~^[ \t]*(?:/\*\*|\*)?[ \t]*(@hallpass[^\s*]*)(.*?)(?:\*/)?[ \t\r]*$~mi', $comment, $matches, PREG_SET_ORDER);
        foreach ($matches as [, $name, $text]) {
            if ('@hallpass-only' === $name) {
                $this->only[] = $this->effects($text);
            } elseif ('@hallpass-does' === $name) {
                $effects = $this->effects($text);
                if (in_array(Effect::Unknown->value, $effects, true)) {
                    $this->errors[] = '@hallpass-does cannot declare "unknown".';
                    $effects = array_values(array_diff($effects, [Effect::Unknown->value]));
                }
                // With a mistake, an empty list is not "nothing"
                if ([] !== $effects || '' === trim($text)) {
                    $this->does = array_values(array_unique([...$this->does ?? [], ...$effects]));
                }
            } elseif ('@hallpass-dispatches' === $name) {
                $this->dispatches = true;
            } else {
                $this->errors[] = sprintf('%s does not exist. Use @hallpass-only, @hallpass-does or @hallpass-dispatches.', $name);
            }
        }
    }

    /**
     * @return list<string>
     */
    private function effects(string $text): array
    {
        if ('' === trim($text)) {
            return [];
        }

        $effects = [];
        foreach (explode(',', $text) as $name) {
            $name = trim($name);
            if (!$this->known->has($name)) {
                $this->errors[] = sprintf('"%s" is not an effect. Use these, separated by commas: %s.', $name, implode(', ', $this->known->names));
            } else {
                $effects[] = $name;
            }
        }

        return $effects;
    }
}
