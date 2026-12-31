<?php

namespace Hallpass\Examples\Limits;

/** @hallpass-only clock */
final class InClass
{
    public function allowed(): void
    {
        time();
    }
    public function forbidden(): void // error: InClass::forbidden() may only do this: clock. It also does: random.
    {
        random_int(1, 2);
    }
    /** @hallpass-only random */
    public function bothMustAllowIt(): void // error: InClass::bothMustAllowIt() may only do this: nothing. It also does: random.
    {
        random_int(1, 2);
    }
}

/** @hallpass-only */
function nothing(): void // error: nothing() may only do this: nothing. It also does: clock.
{
    time();
}

/** @hallpass-only clock */
trait InTrait
{
    public function inTrait(): void // error: UsesTrait::inTrait() may only do this: clock. It also does: random.
    {
        random_int(1, 2);
    }
    /** @hallpass-only log */
    public function method(): void // error: UsesTrait::method() may only do this: nothing. It also does: clock.
    {
        time();
    }
}
final class UsesTrait
{
    use InTrait;

    public function own(): void
    {
        random_int(1, 2);
    }
}

interface Repository
{
    /** @hallpass-only */
    public function find(): void;
}
final class DatabaseRepository implements Repository
{
    public function find(): void
    {
        file_get_contents('/tmp/x');
    }
}
