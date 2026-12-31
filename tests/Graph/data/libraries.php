<?php

namespace Hallpass\Examples\Libraries;

use Composer\Semver\Semver;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\PasswordHasher\PasswordHasherInterface;
use Symfony\Polyfill\Intl\Normalizer\Normalizer;

function harmless(HtmlSanitizer $sanitizer, PasswordHasherInterface $hasher): void
{
    $sanitizer->sanitize('x');
    $hasher->verify('x', 'y');
    Normalizer::normalize('x');
    Semver::satisfies('1.0', '^1.0');
}
function hash(PasswordHasherInterface $hasher): string // does: random
{
    return $hasher->hash('x');
}
