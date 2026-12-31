<?php

declare(strict_types=1);

namespace Hallpass\Collector;

use PhpParser\Node;
use PHPStan\Analyser\Scope;

/**
 * Reads the attributes of the code.
 */
final class Attributes
{
    /**
     * @param array<Node\AttributeGroup> $groups
     *
     * @return array<string, non-empty-list<Node\Attribute>>
     */
    public static function of(array $groups): array
    {
        $attributes = [];
        foreach ($groups as $group) {
            foreach ($group->attrs as $attribute) {
                $attributes[$attribute->name->toLowerString()][] = $attribute;
            }
        }

        return $attributes;
    }

    public static function argument(Node\Attribute $attribute, string $name, int $position): ?Node\Expr
    {
        foreach ($attribute->args as $index => $argument) {
            if (null === $argument->name ? $index === $position : $argument->name->name === $name) {
                return $argument->value;
            }
        }

        return null;
    }

    public static function text(Node\Attribute $attribute, string $name, int $position, Scope $scope): ?string
    {
        $argument = self::argument($attribute, $name, $position);
        if (null === $argument) {
            return null;
        }
        $type = $scope->getType($argument);
        foreach ($type->getConstantStrings() as $text) {
            return $text->getValue();
        }
        // A path for each language: the first one is enough to recognise the route
        foreach ($type->getConstantArrays() as $array) {
            foreach ($array->getValueTypes() as $value) {
                foreach ($value->getConstantStrings() as $text) {
                    return $text->getValue();
                }
            }
        }

        return null;
    }
}
