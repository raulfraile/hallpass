<?php

declare(strict_types=1);

namespace Hallpass\Rule;

use Hallpass\Annotation\Annotations;
use Hallpass\Effects;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PHPStan\Analyser\Scope;
use PHPStan\Node\VirtualNode;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Finds mistakes in the annotations. Without it, a limit with a typo would look like a limit that nobody breaks.
 *
 * @implements Rule<Stmt>
 */
final class AnnotationsRule implements Rule
{
    public function __construct(private Effects $effects) {}

    public function getNodeType(): string
    {
        return Stmt::class;
    }

    public function processNode(Node $node, Scope $scope): array
    {
        $comment = $node->getDocComment();
        if (null === $comment || $node instanceof VirtualNode) {
            return [];
        }

        $annotations = new Annotations($comment->getText(), $this->effects);
        $messages = $annotations->errors;
        $isFunction = $node instanceof Stmt\ClassMethod || $node instanceof Stmt\Function_;
        if ([] !== $annotations->only && !$isFunction && !$node instanceof Stmt\ClassLike) {
            $messages[] = '@hallpass-only does nothing here: write it in a class, a method or a function.';
        }
        if ($annotations->dispatches && !$isFunction) {
            $messages[] = '@hallpass-dispatches does nothing here: write it in a method or a function.';
        }
        if (null !== $annotations->does && !$isFunction) {
            $messages[] = '@hallpass-does does nothing here: write it in a method or a function.';
        } elseif ([] === $annotations->does) {
            $messages[] = '@hallpass-does needs at least one effect.';
        }

        $errors = [];
        foreach ($messages as $message) {
            $errors[] = RuleErrorBuilder::message($message)
                ->identifier('hallpass.annotation')
                ->line($comment->getStartLine())
                ->build();
        }

        return $errors;
    }
}
