<?php

// The part of Laravel that the examples use

namespace Illuminate\Contracts\Queue {
    interface ShouldQueue {}
}
namespace Illuminate\Console {
    class Command extends \Symfony\Component\Console\Command\Command
    {
        protected $signature;
        public function info($string) {}
    }
}
namespace Illuminate\Foundation\Bus {
    trait Dispatchable
    {
        public static function dispatch(...$arguments) { return null; }
    }
}
namespace Illuminate\Foundation\Http {
    class FormRequest {}
}
namespace Illuminate\Foundation\Auth\Access {
    trait AuthorizesRequests { public function authorize($ability, $arguments = []) { return null; } }
}
namespace Illuminate\Http {
    class Request {}
    class UploadedFile
    {
        public function store($path = '') { return ''; }
        public function getClientOriginalName() { return ''; }
    }
}
namespace Illuminate\Mail {
    class Mailable {}
}
namespace Illuminate\Routing {
    class RouteRegistrar { public function group($callback) { return $this; } }
}
namespace Illuminate\Database\Query {
    class Builder
    {
        /** @return $this */
        public function where($column, $operator = null, $value = null) { return $this; }
        /** @return $this */
        public function join($table, $first) { return $this; }
        public function get() { return null; }
        public function update(array $values) { return 0; }
        public function insert(array $values) { return true; }
        public function delete($id = null) { return 0; }
    }
}
namespace Illuminate\Database\Eloquent {
    /**
     * @template TModel of Model
     * @mixin \Illuminate\Database\Query\Builder
     */
    class Builder
    {
        /** @return $this */
        public function where($column, $operator = null, $value = null) { return $this; }
        /** @return $this */
        public function latest() { return $this; }
        public function first() { return null; }
        public function find($id) { return null; }
        public function update(array $values) { return 0; }
        public function delete() { return 0; }
        public function __call($method, $parameters) { return null; }
    }
    abstract class Model
    {
        /** @return Builder<static> */
        public static function query() { return new Builder(); }
        public function save(array $options = []) { return true; }
        public function getKey() { return null; }
        /**
         * @template TRelatedModel of Model
         * @param class-string<TRelatedModel> $related
         * @return Relations\HasMany<TRelatedModel, $this>
         */
        public function hasMany($related) { return new Relations\HasMany(); }
        public function __get($key) { return null; }
        public function __call($method, $parameters) { return null; }
        public static function __callStatic($method, $parameters) { return null; }
    }
    class Collection {}
}
namespace Illuminate\Database\Eloquent\Relations {
    /**
     * @template TRelatedModel of \Illuminate\Database\Eloquent\Model
     * @template TDeclaringModel of \Illuminate\Database\Eloquent\Model
     */
    abstract class Relation
    {
        public function create(array $attributes = []) { return null; }
        public function __call($method, $parameters) { return null; }
    }
    /**
     * @template TRelatedModel of \Illuminate\Database\Eloquent\Model
     * @template TDeclaringModel of \Illuminate\Database\Eloquent\Model
     * @extends Relation<TRelatedModel, TDeclaringModel>
     */
    class HasMany extends Relation {}
}
namespace Illuminate\Support\Facades {
    abstract class Facade { public static function __callStatic($method, $arguments) { return null; } }
    /**
     * @method static \Illuminate\Database\Query\Builder table(string $table)
     * @method static array select(string $query, array $bindings = [])
     * @method static int update(string $query, array $bindings = [])
     * @method static mixed transaction(callable $callback)
     */
    class DB extends Facade {}
    /**
     * @method static mixed get(string $url)
     */
    class Http extends Facade {}
    /**
     * @method static mixed get(string $key)
     * @method static static store(string $name)
     */
    class Cache extends Facade {}
    /**
     * @method static bool put(string $path, string $contents)
     * @method static string path(string $path)
     */
    class Storage extends Facade {}
    class Mail extends Facade {}
    class Log extends Facade {}
    /**
     * @method static mixed get(string $uri, mixed $action = null)
     * @method static mixed match(array $methods, string $uri, mixed $action = null)
     * @method static mixed resource(string $name, string $controller)
     * @method static mixed apiResource(string $name, string $controller)
     * @method static \Illuminate\Routing\RouteRegistrar prefix(string $prefix)
     * @method static \Illuminate\Routing\RouteRegistrar controller(string $controller)
     */
    class Route extends Facade {}
    class Artisan extends Facade {}
}
namespace {
    function now() { return null; }
    function config($key = null) { return null; }
    function event(...$arguments) { return null; }
    function cache($key = null) { return null; }
}
