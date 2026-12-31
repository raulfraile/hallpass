<?php

declare(strict_types=1);

namespace Hallpass\Catalogue;

use Hallpass\Effects;
use Hallpass\Pattern;
use InvalidArgumentException;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\ReflectionProvider;

/**
 * Effects of the code that is not analysed, from the configuration.
 *
 * An effect may have the way to find its detail, such as "sql(0):database.read": see EffectDetector.
 */
final class Catalogue
{
    /** Extensions of PHP whose classes only work in memory, except the ones of the configuration */
    private const EXTENSIONS_IN_MEMORY = [
        'core', 'standard', 'spl', 'date', 'json', 'dom', 'simplexml', 'xml', 'xmlreader', 'xmlwriter', 'intl', 'reflection',
        'random', 'hash', 'ctype', 'mbstring', 'pcre', 'gd', 'gmp', 'bcmath', 'fileinfo', 'zlib', 'sodium', 'openssl', 'tidy',
        'tokenizer', 'libxml', 'xsl', 'uri', 'fiber', 'closure', 'weakref',
    ];

    /** @var array<string, string> */
    private array $functions = [];
    /** @var array<string, array<string, string>> by class and method */
    private array $methods = [];
    private string $harmless;

    /**
     * @param array<string, string> $effects
     * @param list<string>          $harmless
     * @param list<string>          $buses    methods that send their first argument to its handler
     */
    public function __construct(private ReflectionProvider $reflectionProvider, Effects $known, array $effects, array $harmless, array $buses = [])
    {
        foreach ($buses as $name) {
            if (!str_ends_with($name, '()') || !str_contains($name, '::')) {
                throw new InvalidArgumentException(sprintf('"%s" is not valid in hallpass.buses: write "Class::method()".', $name));
            }
            $effects[$name] = 'object(0):message';
        }
        foreach ($effects as $name => $effect) {
            if (!str_ends_with($name, '()')) {
                throw new InvalidArgumentException(sprintf('"%s" is not valid in hallpass.effects: write "function()", "Class::method()" or "Class::*()".', $name));
            }
            if (!$known->isValid($effect)) {
                throw new InvalidArgumentException(sprintf('"%s" is not an effect, in "%s" of hallpass.effects. Use one of these, or add yours to hallpass.customEffects: %s.', $effect, $name, implode(', ', $known->names)));
            }
            $key = strtolower(ltrim(substr($name, 0, -2), '\\'));
            $parts = explode('::', $key, 2);
            if (isset($parts[1])) {
                $this->methods[$parts[0]][$parts[1]] = $effect;
            } else {
                $this->functions[$key] = $effect;
            }
        }
        $this->harmless = Pattern::compile($harmless);
    }

    /**
     * The effect of a function, "none", or null if it is not known.
     */
    public function function(FunctionReflection $function): ?string
    {
        $name = strtolower($function->getName());
        if (isset($this->functions[$name])) {
            return $this->functions[$name];
        }
        // The helpers of Laravel have common names, such as cache(), that other projects use for their own functions
        if (isset($this->functions['laravel:'.$name]) && $this->reflectionProvider->hasClass('Illuminate\Support\Facades\Facade')) {
            return $this->functions['laravel:'.$name];
        }

        return $function->hasSideEffects()->no() || 1 === preg_match($this->harmless, $name.'()') ? 'none' : null;
    }

    /**
     * The effect of a method, "none", or null if the configuration does not have it.
     */
    public function method(ClassReflection $class, string $method): ?string
    {
        $method = strtolower($method);
        foreach ([$class, ...array_values($class->getAncestors()), ...array_values($class->getTraits(true))] as $ancestor) {
            $name = strtolower($ancestor->getName());
            if (!isset($this->methods[$name])) {
                continue;
            }
            if (isset($this->methods[$name][$method])) {
                return $this->methods[$name][$method];
            }
            // The rest of its methods, but not the ones that a class adds or replaces
            if (isset($this->methods[$name]['*'])
                && ($name === strtolower($class->getName()) || ($class->hasNativeMethod($method) && strtolower($class->getNativeMethod($method)->getDeclaringClass()->getName()) === $name))) {
                return $this->methods[$name]['*'];
            }
        }

        // findOneByEmail() and other methods that only exist through __call()
        return !in_array($method, ['__call', '__construct'], true) && !$class->hasNativeMethod($method) && $class->hasNativeMethod('__call') ? $this->method($class, '__call') : null;
    }

    public function isHarmless(ClassReflection $class): bool
    {
        if (1 === preg_match($this->harmless, $class->getName())) {
            return true;
        }

        return $class->isBuiltin()
            && in_array(strtolower((string) $class->getNativeReflection()->getExtensionName()), self::EXTENSIONS_IN_MEMORY, true);
    }
}
