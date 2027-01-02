<?php

declare(strict_types=1);

namespace Hallpass\Collector;

use Hallpass\Annotation\Annotations;
use Hallpass\Catalogue\Arguments;
use Hallpass\Catalogue\Catalogue;
use Hallpass\Catalogue\EffectDetector;
use Hallpass\Effects;
use Hallpass\Graph\Graph;
use Hallpass\Laravel\Models;
use Hallpass\Laravel\Routes;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\FileNode;
use PHPStan\Node\FunctionCallableNode;
use PHPStan\Node\InClassMethodNode;
use PHPStan\Node\InFunctionNode;
use PHPStan\Node\MethodCallableNode;
use PHPStan\Node\StaticMethodCallableNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\FunctionReflection;
use PHPStan\Reflection\MethodReflection;
use PHPStan\Reflection\ParametersAcceptor;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * Functions, the calls that they make, and the effects that they have by themselves.
 *
 * @phpstan-import-type CallRow from Graph
 * @phpstan-import-type Message from Graph
 *
 * @phpstan-type BodyRow array{'effect', string, string}|array{'dispatch', string, Message}|array{'new', string}|array{'call', string, string, string, bool, string, list<string>|null, bool, array<int, Message>}
 *
 * @implements Collector<Node, non-empty-list<CallRow>>
 */
final class CallCollector implements Collector
{
    public function __construct(
        private ReflectionProvider $reflectionProvider,
        private Catalogue $catalogue,
        private EffectDetector $detector,
        private Scoped $scoped,
        private Pages $pages,
        private Routes $routes,
        private Models $models,
        private Effects $effects,
    ) {}

    public function getNodeType(): string
    {
        return Node::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        if ($node instanceof MethodCallableNode || $node instanceof StaticMethodCallableNode || $node instanceof FunctionCallableNode) {
            // $this->method(...) counts as a call, as it is probably made later
            $node = $node->getOriginalNode();
        }
        if ($node instanceof FileNode) {
            return [
                ['start', self::fileId($scope->getFile()), $this->pages->line($node), basename($scope->getFile()), true, [], [], $this->pages->name($scope->getFile())],
                ...$this->routes->rows($node, $scope->getFile()),
            ];
        }
        $isStart = $node instanceof InClassMethodNode || $node instanceof InFunctionNode;
        if (!$isStart && !$node instanceof Expr) {
            return null;
        }

        $function = $scope->getFunction();
        $route = $node instanceof Expr && !$scope->isInTrait() ? $this->routes->functionOf($node) : null;
        if (null !== $route) {
            return $this->withCaller($route, $node, $scope);
        }
        if (null === $function) {
            // The code of a file, but not the attributes and constants of a class
            return $node instanceof Expr && !$scope->isInClass() ? $this->withCaller(self::fileId($scope->getFile()), $node, $scope) : null;
        }
        $name = $function instanceof MethodReflection ? $function->getDeclaringClass()->getName().'::'.$function->getName() : $function->getName();
        if (!$this->scoped->contains($name, $scope)) {
            return null;
        }
        $id = strtolower($name);

        if ($isStart) {
            $display = $function instanceof MethodReflection ? $function->getDeclaringClass()->getDisplayName().'::'.$function->getName() : $name;

            $annotations = new Annotations($node->getOriginalNode()->getDocComment()?->getText(), $this->effects);
            $only = $annotations->only;
            if ($scope->isInTrait()) {
                $comment = $scope->getTraitReflection()->getNativeReflection()->getDocComment();
                $only = [...$only, ...(new Annotations(false === $comment ? null : $comment, $this->effects))->only];
            }

            // An empty @hallpass-does would hide what this function does: AnnotationsRule reports it
            $rows = [['start', $id, $node->getStartLine(), $display, null !== $node->getOriginalNode()->getStmts(), $only, $annotations->does ?? [], null]];
            $attribute = $this->userAttribute($node, $function);
            if (null !== $attribute) {
                $rows[] = ['effect', $id, $node->getStartLine(), 'user', '#['.$attribute.']'];
            }

            return $rows;
        }

        return $this->withCaller($id, $node, $scope);
    }

    private static function fileId(string $file): string
    {
        $path = realpath($file);

        return 'file:'.(false === $path ? $file : $path);
    }

    /**
     * @return non-empty-list<CallRow>|null
     */
    private function withCaller(string $id, Expr $node, Scope $scope): ?array
    {
        $rows = [];
        foreach ($this->rows($node, $scope) as $row) {
            $rows[] = [$row[0], $id, $node->getStartLine(), ...array_slice($row, 1)];
        }

        /** @var list<CallRow> $rows */
        return [] === $rows ? null : $rows;
    }

    /**
     * @return list<BodyRow>
     */
    private function rows(Expr $node, Scope $scope): array
    {
        if ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) {
            return $this->method($node, $scope->getType($node->var), $node->name, true, $scope);
        }
        if ($node instanceof Expr\StaticCall) {
            return $node->class instanceof Node\Name
                ? $this->method($node, $scope->resolveTypeByName($node->class), $node->name, 'static' === $node->class->toLowerString(), $scope)
                : $this->method($node, $scope->getType($node->class)->getObjectTypeOrClassStringObjectType(), $node->name, true, $scope);
        }
        if ($node instanceof Expr\New_) {
            if ($node->class instanceof Node\Name) {
                $rows = $this->method($node, $scope->resolveTypeByName($node->class), new Node\Identifier('__construct'), 'static' === $node->class->toLowerString(), $scope);
                $class = $scope->resolveName($node->class);

                return $this->reflectionProvider->hasClass($class) && !$this->reflectionProvider->getClass($class)->isBuiltin() ? [...$rows, ['new', $class]] : $rows;
            }

            return $node->class instanceof Node\Stmt\Class_
                ? $this->method($node, $scope->getType($node), new Node\Identifier('__construct'), false, $scope)
                : $this->method($node, $scope->getType($node->class)->getObjectTypeOrClassStringObjectType(), new Node\Identifier('__construct'), true, $scope);
        }
        if ($node instanceof Expr\FuncCall) {
            return $this->function($node, $scope);
        }
        if ($node instanceof Expr\ShellExec) {
            return [['effect', 'process', '`...`']];
        }
        if ($node instanceof Expr\Eval_) {
            return [['effect', 'unknown: eval()', 'eval()']];
        }
        if ($node instanceof Expr\Include_) {
            return $this->include($node, $scope);
        }
        if ($node instanceof Expr\PropertyFetch || $node instanceof Expr\NullsafePropertyFetch) {
            return $this->relation($node, $scope);
        }

        return [];
    }

    /**
     * $user->posts runs the method posts() of the model.
     *
     * @return list<BodyRow>
     */
    private function relation(Expr\PropertyFetch|Expr\NullsafePropertyFetch $node, Scope $scope): array
    {
        if (!$node->name instanceof Node\Identifier) {
            return [];
        }
        $name = $node->name->name;
        foreach (TypeCombinator::removeNull($scope->getType($node->var))->getObjectClassReflections() as $class) {
            if ($class->is(Models::MODEL) && !$class->hasNativeProperty($name) && $class->hasNativeMethod($name) && !str_starts_with($class->getNativeMethod($name)->getDeclaringClass()->getName(), 'Illuminate\\')) {
                return [$this->ownMethod($class, $name)];
            }
        }

        return [];
    }

    /**
     * @return array{'call', string, string, string, bool, string, list<string>|null, bool, array<int, Message>}
     */
    private function ownMethod(ClassReflection $class, string $method): array
    {
        $reflection = $class->getNativeMethod($method);
        $short = substr((string) strrchr('\\'.$class->getName(), '\\'), 1);

        return [
            'call', strtolower($reflection->getDeclaringClass()->getName().'::'.$reflection->getName()), strtolower($class->getName()), strtolower($reflection->getName()),
            false, $short.'::'.$reflection->getName().'()', (new Annotations($reflection->getDocComment(), $this->effects))->does, false, [],
        ];
    }

    /**
     * @return list<BodyRow>
     */
    private function include(Expr\Include_ $node, Scope $scope): array
    {
        foreach ($scope->getFunctionCallStack() as $function) {
            if ('spl_autoload_register' === $function->getName()) {
                // It only loads classes
                return [];
            }
        }
        $paths = self::paths($node->expr, $scope);
        if ([] === $paths) {
            return [['effect', 'unknown: include of a computed file', 'include']];
        }

        $rows = [];
        foreach ($paths as $path) {
            $file = 1 === preg_match('~^([\\\\/]|\w:|\w+://)~', $path) ? $path : dirname($scope->getFile()).'/'.$path;
            // Nothing is known about a file that is not analysed, such as vendor/autoload.php
            $rows[] = ['call', self::fileId($file), '', '', false, 'include '.basename($path), null, true, []];
        }

        return $rows;
    }

    /**
     * The files that an include may have, or none if they are only known when the code runs. PHPStan does not give
     * the value of __DIR__ by default.
     *
     * @return list<string>
     */
    private static function paths(Expr $expression, Scope $scope): array
    {
        if ($expression instanceof Node\Scalar\MagicConst\Dir) {
            return [dirname($scope->getFile())];
        }
        if ($expression instanceof Node\Scalar\MagicConst\File) {
            return [$scope->getFile()];
        }
        $constants = array_map(static fn($text): string => $text->getValue(), $scope->getType($expression)->getConstantStrings());
        if ([] !== $constants) {
            return $constants;
        }
        $paths = [];
        if ($expression instanceof Expr\BinaryOp\Concat) {
            foreach (self::paths($expression->left, $scope) as $left) {
                foreach (self::paths($expression->right, $scope) as $right) {
                    $paths[] = $left.$right;
                }
            }
        } elseif ($expression instanceof Expr\FuncCall && $expression->name instanceof Node\Name && 'dirname' === $expression->name->toLowerString() && !$expression->isFirstClassCallable()) {
            $arguments = $expression->getArgs();
            $levels = isset($arguments[1]) ? $scope->getType($arguments[1]->value)->getConstantScalarValues()[0] ?? null : 1;
            if (isset($arguments[0]) && is_int($levels) && $levels > 0) {
                foreach (self::paths($arguments[0]->value, $scope) as $path) {
                    $paths[] = dirname($path, $levels);
                }
            }
        }

        return $paths;
    }

    /**
     * @return list<BodyRow>
     */
    private function function(Expr\FuncCall $node, Scope $scope): array
    {
        if (!$node->name instanceof Node\Name) {
            // The code of a closure counts in the function that creates it
            foreach ($scope->getType($node->name)->getObjectClassNames() as $class) {
                if ('Closure' !== $class) {
                    return $this->method($node, $scope->getType($node->name), new Node\Identifier('__invoke'), true, $scope);
                }
            }

            return [];
        }

        $label = $node->name->toString().'()';
        if (!$this->reflectionProvider->hasFunction($node->name, $scope)) {
            return [['effect', 'unknown: '.$label, $label]];
        }
        $function = $this->reflectionProvider->getFunction($node->name, $scope);
        $label = $function->getName().'()';
        $effect = $this->catalogue->function($function);
        if (null !== $effect) {
            return $this->effects($effect, $node, $function->getVariants(), null, $scope, $label);
        }
        if ($function->isBuiltin()) {
            return [['effect', 'unknown: '.$label, $label]];
        }

        $annotations = new Annotations($function->getDocComment(), $this->effects);
        if ($annotations->dispatches) {
            return $this->effects('object(0):message', $node, $function->getVariants(), null, $scope, $label);
        }

        return [['call', strtolower($function->getName()), '', '', false, $label, $annotations->does, false, Messages::arguments($node, $function->getVariants()[0]->getParameters(), $scope)]];
    }

    /**
     * @param bool $dispatch whether a subclass may run in its place
     *
     * @return list<BodyRow>
     */
    private function method(Expr\CallLike $node, Type $type, Node $name, bool $dispatch, Scope $scope): array
    {
        if (!$name instanceof Node\Identifier) {
            return [['effect', 'unknown: a method whose name is computed', '->{...}()']];
        }

        $method = $name->name;
        $type = TypeCombinator::removeNull($type);
        $classes = $type->getObjectClassReflections();
        if ([] === $classes && ($node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall)) {
            $type = $this->models->type($node->var, $scope) ?? $type;
            $classes = $type->getObjectClassReflections();
        }
        if ([] === $classes) {
            // Not an object: PHPStan already reports it
            if ($type->isObject()->no() && '__construct' !== $method) {
                return [];
            }
            $label = '__construct' === $method ? 'new of a computed class' : '->'.$method.'()';

            return [['effect', 'unknown: '.('__construct' === $method ? $label : $label.' on an object of unknown type'), $label]];
        }

        $rows = [];
        $missing = null;
        foreach ($classes as $class) {
            $short = $class->isAnonymous() ? 'class@anonymous' : substr((string) strrchr('\\'.$class->getName(), '\\'), 1);
            $label = '__construct' === $method ? 'new '.$short.'()' : $short.'::'.$method.'()';

            $effect = $this->catalogue->method($class, $method);
            if (null !== $effect) {
                $variants = $class->hasMethod($method) ? $class->getMethod($method, $scope)->getVariants() : [];
                $rows = [...$rows, ...$this->effects($effect, $node, $variants, $type, $scope, $label)];
                $missing = false;
                $model = $class->hasNativeMethod($method) ? null : $this->models->model($type);
                $queryScope = null !== $model ? Models::scope($model, $method) : null;
                if (null !== $model && null !== $queryScope) {
                    $rows[] = $this->ownMethod($model, $queryScope);
                }
                continue;
            }
            if (!$class->hasMethod($method)) {
                $missing ??= $label;
                continue;
            }
            $missing = false;

            $reflection = $class->getMethod($method, $scope);
            $declaring = $reflection->getDeclaringClass();
            $annotations = new Annotations($reflection->getDocComment(), $this->effects);
            if ($annotations->dispatches) {
                $rows = [...$rows, ...$this->effects('object(0):message', $node, $reflection->getVariants(), $type, $scope, $label)];
                continue;
            }
            $rows[] = [
                'call',
                strtolower($declaring->getName().'::'.$reflection->getName()),
                strtolower($class->getName()),
                strtolower($reflection->getName()),
                $dispatch && !$reflection->isPrivate() && !$class->isFinalByKeyword() && !$reflection->isFinal()->yes(),
                $label,
                $annotations->does,
                $reflection->hasSideEffects()->no() || $this->catalogue->isHarmless($declaring) || $this->isFromHarmlessTrait($declaring, $method),
                Messages::arguments($node, $reflection->getVariants()[0]->getParameters(), $scope),
            ];
        }
        // In a union or an intersection, another class may have it. Without a constructor, "new" does nothing
        if (is_string($missing) && '__construct' !== $method) {
            $rows[] = ['effect', 'unknown: '.$missing, $missing];
        }

        return $rows;
    }

    /**
     * For PHPStan, a method of a trait is of the class that uses it. If the class replaces it, its own code counts.
     */
    private function isFromHarmlessTrait(ClassReflection $class, string $method): bool
    {
        foreach ($class->getTraits(true) as $trait) {
            if ($trait->hasNativeMethod($method) && $this->catalogue->isHarmless($trait)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The attribute of Symfony that asks who the user is: show(#[CurrentUser] User $user), or #[IsGranted('ROLE_ADMIN')].
     */
    private function userAttribute(InClassMethodNode|InFunctionNode $node, FunctionReflection|MethodReflection $function): ?string
    {
        $method = $node->getOriginalNode();
        foreach ($method->params as $parameter) {
            if (isset(Attributes::of($parameter->attrGroups)['symfony\component\security\http\attribute\currentuser'])) {
                return 'CurrentUser';
            }
        }
        $isGranted = 'symfony\component\security\http\attribute\isgranted';
        if (isset(Attributes::of($method->attrGroups)[$isGranted])) {
            return 'IsGranted';
        }
        // In the class, it is for its actions
        $class = $function instanceof MethodReflection ? $function->getDeclaringClass()->getNativeReflection() : null;
        $hasRoute = [] !== array_intersect_key(Attributes::of($method->attrGroups), ['symfony\component\routing\attribute\route' => true, 'symfony\component\routing\annotation\route' => true]);
        if (null !== $class && ($hasRoute || '__invoke' === $function->getName())) {
            foreach ($class->getAttributes() as $attribute) {
                if ($isGranted === strtolower($attribute->getName())) {
                    return 'IsGranted';
                }
            }
        }

        return null;
    }

    /**
     * @param string                    $effect   from the catalogue
     * @param array<ParametersAcceptor> $variants of the function that is called
     *
     * @return list<array{'effect', string, string}|array{'dispatch', string, Message}>
     */
    private function effects(string $effect, Expr\CallLike $node, array $variants, ?Type $object, Scope $scope, string $label): array
    {
        $arguments = new Arguments($node, $variants);
        $message = Messages::sent($effect, $arguments, $object, $scope);
        if (null !== $message) {
            return [['dispatch', $label, $message]];
        }

        return array_map(static fn(string $effect): array => ['effect', $effect, $label], $this->detector->detect($effect, $node, $arguments, $object, $scope));
    }
}
