<?php

declare(strict_types=1);

namespace Hallpass\Laravel;

use Hallpass\Annotation\Annotations;
use Hallpass\Collector\Pages;
use Hallpass\Effects;
use Hallpass\Graph\Graph;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\NodeFinder;
use PHPStan\Node\FileNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\TypeCombinator;

/**
 * The routes and the commands of Laravel that are in calls, such as Route::get('/users/{id}', [UserController::class, 'show']).
 *
 * They are read from the code of the file, as the routes of a group need the group, that PHPStan visits after them.
 *
 * @phpstan-import-type CallRow from Graph
 * @phpstan-import-type TargetRow from Graph
 *
 * @phpstan-type Action array{string, string}|Expr\Closure|Expr\ArrowFunction
 */
final class Routes
{
    private const ROUTE = ['illuminate\support\facades\route', 'route'];
    private const ARTISAN = ['illuminate\support\facades\artisan', 'artisan'];
    private const VERBS = ['get', 'post', 'put', 'patch', 'delete', 'options', 'any'];
    private const FORM = 'Illuminate\Foundation\Http\FormRequest';
    /** Methods of a form request that run before the action */
    private const FORM_METHODS = ['authorize', 'rules', 'messages', 'attributes', 'validationData', 'prepareForValidation', 'withValidator', 'after', 'passedValidation'];

    /** Method, path and verb of the routes of a resource */
    private const RESOURCE = [
        ['index', '', 'GET'], ['create', '/create', 'GET'], ['store', '', 'POST'], ['show', '/{id}', 'GET'],
        ['edit', '/{id}/edit', 'GET'], ['update', '/{id}', 'PUT|PATCH'], ['destroy', '/{id}', 'DELETE'],
    ];

    /** @var array<string, string> closures of the current file, by position, and the function that they are */
    private array $closures = [];

    public function __construct(private ReflectionProvider $reflectionProvider, private Pages $pages, private Effects $effects) {}

    /**
     * Starts a file, and gives its routes: each one is a function that calls its action.
     *
     * @return list<CallRow>
     */
    public function rows(FileNode $file, string $path): array
    {
        $this->closures = [];
        $finder = new NodeFinder();
        /** @var list<Expr\MethodCall|Expr\StaticCall> $calls */
        $calls = $finder->find($file->getNodes(), static fn(Node $node): bool => ($node instanceof Expr\MethodCall || $node instanceof Expr\StaticCall)
            && $node->name instanceof Node\Identifier && !$node->isFirstClassCallable() && [] !== $node->getArgs());

        $groups = [];
        foreach ($calls as $call) {
            if ('group' === self::name($call) && self::startsIn($call, self::ROUTE)) {
                $groups[] = [$call, ...self::settings($call)];
            }
        }

        $rows = [];
        foreach ($calls as $call) {
            $name = self::name($call);
            $arguments = $call->getArgs();
            if ('command' === $name && $call instanceof Expr\StaticCall && self::startsIn($call, self::ARTISAN)) {
                $closure = $arguments[1]->value ?? null;
                $signature = self::text($arguments[0]->value) ?? '*';
                if ($closure instanceof Expr\Closure || $closure instanceof Expr\ArrowFunction) {
                    $rows = [...$rows, ...$this->entry(self::command($signature), $signature, $closure, $call, $path, '')];
                }
                continue;
            }
            if (!self::startsIn($call, self::ROUTE)) {
                continue;
            }

            [$prefix, $controller] = self::settings($call);
            foreach (array_reverse($groups) as [$group, $groupPrefix, $groupController]) {
                if ($group->getStartFilePos() <= $call->getStartFilePos() && $call->getEndFilePos() < $group->getEndFilePos() && $call->getStartFilePos() > $group->name->getStartFilePos()) {
                    $prefix = $groupPrefix.$prefix;
                    $controller ??= $groupController;
                }
            }
            foreach (self::routes($name, $arguments, $controller) as [$verb, $uri, $action]) {
                $uri = '/'.trim($prefix.'/'.ltrim($uri, '/'), '/');
                $rows = [...$rows, ...$this->entry($verb.' '.$uri, $uri, $action, $call, $path, $verb)];
            }
        }

        return $rows;
    }

    /**
     * The function of the code that is inside of the closure of a route.
     */
    public function functionOf(Expr $node): ?string
    {
        foreach ($this->closures as $position => $function) {
            [$start, $end] = explode('-', $position);
            if ((int) $start < $node->getStartFilePos() && $node->getEndFilePos() <= (int) $end) {
                return $function;
            }
        }

        return null;
    }

    /**
     * The name of a command, without its arguments.
     */
    public static function command(string $signature): string
    {
        return 1 === preg_match('/^\s*([^\s{]+)/', $signature, $match) ? $match[1] : 'command';
    }

    /**
     * @param array<Node\Arg> $arguments
     *
     * @return list<array{string, string, Action}> verb, path and action
     */
    private static function routes(string $name, array $arguments, ?string $controller): array
    {
        $position = 'match' === $name ? 1 : 0;
        $isOne = 'match' === $name || in_array($name, self::VERBS, true);
        $path = $arguments[$position]->value ?? null;
        $action = $arguments[$position + 1]->value ?? null;
        if ($isOne && null !== $path && null !== $action) {
            $verb = strtoupper($name);
            if ('match' === $name) {
                $verb = strtoupper(implode('|', self::texts($arguments[0]->value)));
            }
            $action = self::action($action, $controller);

            return null !== $action ? [['' === $verb ? 'ANY' : $verb, self::text($path) ?? '*', $action]] : [];
        }
        if ('fallback' === $name) {
            $action = self::action($arguments[0]->value, $controller);

            return null !== $action ? [['ANY', '{fallback}', $action]] : [];
        }

        $resources = [];
        if (in_array($name, ['resource', 'apiresource', 'singleton', 'apisingleton'], true)) {
            $resources[] = [self::text($arguments[0]->value), $arguments[1]->value ?? null];
        } elseif (in_array($name, ['resources', 'apiresources'], true) && $arguments[0]->value instanceof Expr\Array_) {
            foreach ($arguments[0]->value->items as $item) {
                $resources[] = [null !== $item->key ? self::text($item->key) : null, $item->value];
            }
        }
        $routes = [];
        foreach ($resources as [$resource, $class]) {
            $class = null !== $class ? self::text($class) : null;
            if (null === $resource || null === $class) {
                continue;
            }
            $isSingleton = str_ends_with($name, 'singleton');
            $base = str_replace('.', '/{id}/', $resource);
            foreach (self::RESOURCE as [$method, $suffix, $verb]) {
                if (str_starts_with($name, 'api') && in_array($method, ['create', 'edit'], true)) {
                    continue; // the pages with the forms
                }
                $routes[] = [$verb, $base.($isSingleton ? str_replace('/{id}', '', $suffix) : $suffix), [$class, $method]];
            }
        }

        return $routes;
    }

    /**
     * @return Action|null
     */
    private static function action(Expr $node, ?string $controller): array|Expr\Closure|Expr\ArrowFunction|null
    {
        if ($node instanceof Expr\Closure || $node instanceof Expr\ArrowFunction) {
            return $node;
        }
        if ($node instanceof Expr\Array_) {
            $texts = self::texts($node);

            return 2 === count($node->items) && 2 === count($texts) ? [$texts[0], $texts[1]] : null;
        }
        $text = self::text($node);
        if (null === $text) {
            return null;
        }
        if (null !== $controller && 1 === preg_match('/^\w+$/', $text)) {
            return [$controller, $text];
        }
        [$class, $method] = explode('@', $text, 2) + [1 => '__invoke'];

        return [$class, $method];
    }

    /**
     * @param Action $action
     *
     * @return list<CallRow>
     */
    private function entry(string $label, string $uri, array|Expr\Closure|Expr\ArrowFunction $action, Expr\CallLike $call, string $path, string $verb): array
    {
        $line = $call->getStartLine();
        $id = 'route:'.$path.':'.$call->getStartFilePos().':'.$call->getEndFilePos().':'.$verb.$uri.(is_array($action) ? $action[1] : '');
        $calls = [];
        if (!is_array($action)) {
            $name = $label.'  '.$this->pages->relative($path);
            $this->closures[$action->getStartFilePos().'-'.$action->getEndFilePos()] = $id;
            foreach ($action->params as $parameter) {
                $type = $parameter->type instanceof Node\NullableType ? $parameter->type->type : $parameter->type;
                if ($type instanceof Node\Name && $parameter->var instanceof Expr\Variable && is_string($parameter->var->name) && $this->reflectionProvider->hasClass($type->toString())) {
                    $calls = [...$calls, ...$this->parameter($id, $line, $parameter->var->name, $this->reflectionProvider->getClass($type->toString()), $uri)];
                }
            }
        } else {
            [$class, $method] = $action;
            if (!$this->reflectionProvider->hasClass($class)) {
                return [];
            }
            $controller = $this->reflectionProvider->getClass($class);
            if (!$controller->hasNativeMethod($method)) {
                return []; // most controllers do not have all the methods of a resource
            }
            $reflection = $controller->getNativeMethod($method);
            $name = $label.'  '.$controller->getName().('__invoke' === $method ? '' : '::'.$reflection->getName());
            if ($controller->hasConstructor()) {
                $calls[] = $this->call($id, $line, $controller, '__construct', true);
            }
            $calls[] = $this->call($id, $line, $controller, $method, false);
            foreach ($reflection->getVariants()[0]->getParameters() as $parameter) {
                foreach (TypeCombinator::removeNull($parameter->getType())->getObjectClassReflections() as $type) {
                    $calls = [...$calls, ...$this->parameter($id, $line, $parameter->getName(), $type, $uri)];
                }
            }
        }

        return [['start', $id, $line, $label, true, [], [], $name], ...$calls];
    }

    /**
     * What Laravel does to create an argument: it looks for the models, and validates the form requests.
     *
     * @return list<CallRow>
     */
    private function parameter(string $id, int $line, string $name, ClassReflection $type, string $uri): array
    {
        if ($type->is(Models::MODEL)) {
            $snake = strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $name));
            $isInPath = 1 === preg_match('/\{(?:'.preg_quote($name, '/').'|'.$snake.'|id)[?:}]/', $uri);

            return $isInPath ? [['effect', $id, $line, 'database.read: '.$type->getName(), 'the parameter $'.$name]] : [];
        }
        $rows = [];
        if ($type->is(self::FORM)) {
            foreach (self::FORM_METHODS as $method) {
                if ($type->hasNativeMethod($method) && !str_starts_with($type->getNativeMethod($method)->getDeclaringClass()->getName(), 'Illuminate\\')) {
                    $rows[] = $this->call($id, $line, $type, $method, true);
                }
            }
        }

        return $rows;
    }

    /**
     * @return TargetRow
     */
    private function call(string $id, int $line, ClassReflection $class, string $method, bool $isHarmless): array
    {
        $reflection = $class->getNativeMethod($method);
        $short = substr((string) strrchr('\\'.$class->getName(), '\\'), 1);

        return [
            'call', $id, $line, strtolower($reflection->getDeclaringClass()->getName().'::'.$reflection->getName()), strtolower($class->getName()),
            strtolower($reflection->getName()), false, '__construct' === $method ? 'new '.$short.'()' : $short.'::'.$reflection->getName().'()',
            (new Annotations($reflection->getDocComment(), $this->effects))->does, $isHarmless, [],
        ];
    }

    /**
     * Prefix and controller of a chain: Route::prefix('admin')->controller(UserController::class), or
     * Route::group(['prefix' => 'admin'], ...).
     *
     * @return array{string, string|null}
     */
    private static function settings(Expr $node): array
    {
        $prefix = '';
        $controller = null;
        while ($node instanceof Expr\MethodCall || $node instanceof Expr\StaticCall) {
            $argument = $node->isFirstClassCallable() ? null : $node->getArgs()[0]->value ?? null;
            if (null !== $argument) {
                $name = self::name($node);
                if ('prefix' === $name) {
                    $prefix = '/'.trim(self::text($argument) ?? '*', '/').$prefix;
                } elseif ('controller' === $name) {
                    $controller ??= self::text($argument);
                } elseif ('group' === $name && $argument instanceof Expr\Array_) {
                    foreach ($argument->items as $item) {
                        if (null !== $item->key && 'prefix' === self::text($item->key)) {
                            $prefix = '/'.trim(self::text($item->value) ?? '*', '/').$prefix;
                        }
                    }
                }
            }
            if ($node instanceof Expr\StaticCall) {
                break;
            }
            $node = $node->var;
        }

        return [$prefix, $controller];
    }

    /**
     * @param list<string> $classes
     */
    private static function startsIn(Expr $node, array $classes): bool
    {
        while ($node instanceof Expr\MethodCall) {
            $node = $node->var;
        }

        return $node instanceof Expr\StaticCall && $node->class instanceof Node\Name && in_array($node->class->toLowerString(), $classes, true);
    }

    private static function name(Expr\MethodCall|Expr\StaticCall $node): string
    {
        return $node->name instanceof Node\Identifier ? $node->name->toLowerString() : '';
    }

    private static function text(Expr $node): ?string
    {
        if ($node instanceof Node\Scalar\String_) {
            return $node->value;
        }

        return $node instanceof Expr\ClassConstFetch && $node->class instanceof Node\Name && $node->name instanceof Node\Identifier && 'class' === $node->name->toLowerString()
            ? $node->class->toString()
            : null;
    }

    /**
     * @return list<string>
     */
    private static function texts(Expr $node): array
    {
        $texts = [];
        foreach ($node instanceof Expr\Array_ ? $node->items : [] as $item) {
            $texts[] = self::text($item->value);
        }

        return array_values(array_filter($texts, is_string(...)));
    }
}
