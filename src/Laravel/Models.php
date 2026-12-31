<?php

declare(strict_types=1);

namespace Hallpass\Laravel;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Type\Generic\GenericObjectType;
use PHPStan\Type\ObjectType;
use PHPStan\Type\Type;
use PHPStan\Type\TypeCombinator;

/**
 * The models of Eloquent. Most of their methods only exist through __call(), so without Larastan PHPStan does not know
 * their types.
 */
final class Models
{
    public const MODEL = 'Illuminate\Database\Eloquent\Model';
    private const QUERY = 'Illuminate\Database\Eloquent\Builder';
    private const DATABASE_QUERY = 'Illuminate\Database\Query\Builder';
    private const RELATION = 'Illuminate\Database\Eloquent\Relations\Relation';

    /** Methods of a query that give one model */
    private const ONE = [
        'find', 'findorfail', 'findornew', 'first', 'firstorfail', 'firstornew', 'firstorcreate', 'firstwhere', 'sole',
        'create', 'createquietly', 'createorfirst', 'forcecreate', 'updateorcreate', 'make',
    ];

    public function __construct(private ReflectionProvider $reflectionProvider) {}

    /**
     * The type of a chain that starts in a model, such as User::where(...)->latest(), or null if it is not one.
     */
    public function type(Expr $node, Scope $scope): ?Type
    {
        if (!($node instanceof Expr\StaticCall || $node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall) || !$node->name instanceof Node\Identifier) {
            return null;
        }
        if ($node instanceof Expr\StaticCall) {
            $object = $node->class instanceof Node\Name ? $scope->resolveTypeByName($node->class) : $scope->getType($node->class);
        } else {
            $object = $scope->getType($node->var);
            if ([] === TypeCombinator::removeNull($object)->getObjectClassReflections()) {
                $object = $this->type($node->var, $scope);
            }
        }
        $model = null !== $object ? $this->model($object) : null;
        if (null === $model || !$this->reflectionProvider->hasClass(self::QUERY)) {
            return null;
        }

        $method = $node->name->toLowerString();
        if ($model->is(self::MODEL) && $object->getObjectClassNames() === [$model->getName()] && $model->hasNativeMethod($method)) {
            return null; // its own methods have their type
        }
        if (in_array($method, self::ONE, true)) {
            return new ObjectType($model->getName());
        }
        if (in_array($method, ['get', 'findmany'], true)) {
            return new ObjectType('Illuminate\Database\Eloquent\Collection');
        }
        $isQuery = null !== self::scope($model, $method);
        foreach ([self::QUERY, self::DATABASE_QUERY] as $query) {
            if (!$isQuery && $this->reflectionProvider->hasClass($query)) {
                $isQuery = $this->reflectionProvider->getClass($query)->hasNativeMethod($method);
            }
        }

        return $isQuery ? new GenericObjectType(self::QUERY, [new ObjectType($model->getName())]) : null;
    }

    /**
     * The model of a model, query or relation, if it is known.
     */
    public function model(Type $type): ?ClassReflection
    {
        foreach (TypeCombinator::removeNull($type)->getObjectClassReflections() as $class) {
            if ($class->is(self::MODEL)) {
                return $class;
            }
        }
        /** @var array<class-string, string> $templates */
        $templates = [self::QUERY => 'TModel', self::RELATION => 'TRelatedModel'];
        foreach ($templates as $class => $template) {
            foreach ($type->getTemplateType($class, $template)->getObjectClassReflections() as $model) {
                if ($model->is(self::MODEL) && self::MODEL !== $model->getName()) {
                    return $model;
                }
            }
        }

        return null;
    }

    /**
     * The method that a query runs in the model: scopeActive() for User::active().
     */
    public static function scope(ClassReflection $model, string $method): ?string
    {
        $scope = 'scope'.ucfirst($method);

        return $model->hasNativeMethod($scope) ? $model->getNativeMethod($scope)->getName() : null;
    }
}
