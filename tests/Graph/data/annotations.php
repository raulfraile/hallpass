<?php

namespace Hallpass\Examples\Annotations;

use Vendor\Contract;
use Vendor\Unknown;

function library(Unknown $object, Contract $contract): void // does: email; log; network; random
{
    $object->declared();
    $object->declaredNothing();
    $contract->send();
    \Vendor\declared();
}
function mistakeInALibrary(Unknown $object): void // does: unknown: Unknown::mistake()
{
    $object->mistake();
}

/** @hallpass-does network */
function ownCode(Unknown $object): void // does: disk.write; network
{
    $object->run();
    file_put_contents('/tmp/x', '');
}
/** @hallpass-does network */
function onlyItsOwnCalls(Unknown $object): void // does: network; unknown: Unknown::run()
{
    other($object);
}
function other(Unknown $object): void // does: unknown: Unknown::run()
{
    $object->run();
}
/** @hallpass-does */
function emptyIsNotNothing(Unknown $object): void // does: unknown: Unknown::run()
{
    $object->run();
}
/** @hallpass-does unknown */
function unknownIsNotValid(Unknown $object): void // does: unknown: Unknown::run()
{
    $object->run();
}
function callsOwnCode(Unknown $object): void // does: disk.write; network
{
    ownCode($object);
}

interface WithoutImplementation
{
    /** @hallpass-does email */
    public function send(): void; // does: email
    /** @hallpass-does */
    public function hidden(): void;
}
function throughInterface(WithoutImplementation $object): void // does: email
{
    $object->send();
}
function hiddenInInterface(WithoutImplementation $object): void // does: unknown: WithoutImplementation::hidden()
{
    $object->hidden();
}

interface WithImplementation
{
    /** @hallpass-does email */
    public function send(): void; // does: email
}
final class Implementation implements WithImplementation
{
    public function send(): void // does: disk.write
    {
        unlink('/tmp/x');
    }
}
function throughBoth(WithImplementation $object): void // does: disk.write; email
{
    $object->send();
}
