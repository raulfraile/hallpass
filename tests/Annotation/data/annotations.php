<?php

namespace Hallpass\Examples\AnnotationMistakes;

/**
 * About @hallpass-onyl in a text, which is not an annotation.
 *
 * @hallpass-only database.read, clock
 */
final class Valid
{
    /** @hallpass-only */
    public function nothing(): void {}

    /**
     * @hallpass-does network
     * @hallpass-only network, unknown
     */
    public function both(): void {}

    /** @hallpass-only clock */ // error: @hallpass-only does nothing here: write it in a class, a method or a function.
    public int $property = 1;
}

/** @hallpass-onyl clock */ // error: @hallpass-onyl does not exist. Use @hallpass-only, @hallpass-does or @hallpass-dispatches.
function wrongName(): void {}

/** @hallpass only clock */ // error: @hallpass does not exist. Use @hallpass-only, @hallpass-does or @hallpass-dispatches.
function withoutHyphen(): void {}

/** @hallpass-only databse.read */ // error: "databse.read" is not an effect.
function wrongEffect(): void {}

/** @hallpass-only database.read clock */ // error: "database.read clock" is not an effect.
function withoutComma(): void {}

/** @hallpass-does */ // error: @hallpass-does needs at least one effect.
function empty_(): void {}

/** @hallpass-does unknown */ // error: @hallpass-does cannot declare "unknown".
function unknown(): void {}

/** @hallpass-does clock */ // error: @hallpass-does does nothing here: write it in a method or a function.
interface InClass {}

/** @hallpass-only clock */
trait InTrait
{
    /** @hallpass-only clok */ // error: "clok" is not an effect.
    public function run(): void {}
}
final class UsesTrait
{
    use InTrait;
}

function inside(): void
{
    /** @hallpass-only clock */ // error: @hallpass-only does nothing here: write it in a class, a method or a function.
    $closure = function (): void {};
}
