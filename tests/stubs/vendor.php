<?php

// The part of Symfony, Doctrine and others that the examples use

namespace Doctrine\DBAL {
    class Connection
    {
        public function fetchAllAssociative(string $sql, array $params = []): array { return []; }
        public function fetchOne(string $sql, array $params = []) { return null; }
        public function executeStatement(string $sql, array $params = []): int { return 0; }
        public function insert(string $table, array $data): int { return 0; }
        public function beginTransaction(): void {}
    }
}
namespace Doctrine\Persistence {
    interface ObjectManager
    {
        public function find(string $className, $id);
        public function persist(object $object): void;
        public function flush(): void;
    }
}
namespace Doctrine\ORM {
    interface EntityManagerInterface extends \Doctrine\Persistence\ObjectManager {}
    /** @template T of object */
    class EntityRepository
    {
        public function findAll(): array { return []; }
        public function findBy(array $criteria): array { return []; }
        public function __call(string $method, array $arguments) { return null; }
    }
}
namespace Symfony\Contracts\HttpClient {
    interface HttpClientInterface { public function request(string $method, string $url, array $options = []); }
}
namespace Symfony\Component\Messenger {
    interface MessageBusInterface { public function dispatch(object $message, array $stamps = []); }
    final class Envelope
    {
        public function __construct(object $message, array $stamps = []) {}
        public static function wrap(object $message, array $stamps = []): self { return new self($message); }
    }
}
namespace Symfony\Component\Messenger\Attribute {
    #[\Attribute(\Attribute::TARGET_ALL | \Attribute::IS_REPEATABLE)] class AsMessageHandler { public function __construct(?string $bus = null, ?string $fromTransport = null, ?string $handles = null, ?string $method = null) {} }
}
namespace Symfony\Component\EventDispatcher {
    interface EventSubscriberInterface { public static function getSubscribedEvents(); }
}
namespace Symfony\Component\Console\Attribute {
    #[\Attribute] class AsCommand { public function __construct(string $name) {} }
}
namespace Symfony\Component\EventDispatcher\Attribute {
    #[\Attribute] class AsEventListener { public function __construct(?string $event = null, ?string $method = null) {} }
}
namespace Symfony\Component\Routing\Attribute {
    #[\Attribute] class Route { public function __construct(string|array|null $path = null, ?string $name = null, array|string $methods = []) {} }
}
namespace GuzzleHttp {
    interface ClientInterface { public function request(string $method, $uri, array $options = []); }
    class Client implements ClientInterface
    {
        public function request(string $method, $uri = '', array $options = []) { return null; }
        public function get($uri, array $options = []) { return null; }
        public function getAsync($uri, array $options = []) { return null; }
    }
}
namespace Symfony\Component\HtmlSanitizer {
    class HtmlSanitizer { public function sanitize(string $input): string { return $input; } }
}
namespace Symfony\Component\PasswordHasher {
    interface PasswordHasherInterface
    {
        public function hash(string $plain): string;
        public function verify(string $hash, string $plain): bool;
    }
}
namespace Composer\Semver {
    class Semver { public static function satisfies(string $version, string $constraints): bool { return true; } }
}
namespace Psr\Log {
    interface LoggerInterface { public function info(string $message): void; }
}
namespace Vendor {
    class Unknown
    {
        public function run(): void {}
        /** @hallpass-does network, log */
        public function declared(): void {}
        /** @hallpass-does */
        public function declaredNothing(): void {}
        /** @hallpass-does netwrk */
        public function mistake(): void {}
        /** @phpstan-pure */
        public function pure(): int { return 1; }
    }
    interface Contract
    {
        /** @hallpass-does email */
        public function send(): void;
    }
    /** @hallpass-does random */
    function declared(): void {}
}
namespace Symfony\Bundle\SecurityBundle {
    class Security
    {
        public function getUser(): ?object { return null; }
        public function login(object $user): void {}
    }
}
namespace Symfony\Component\Security\Http\Attribute {
    #[\Attribute(\Attribute::TARGET_PARAMETER)] class CurrentUser {}
    #[\Attribute(\Attribute::TARGET_ALL)] class IsGranted { public function __construct(string $attribute) {} }
}
namespace Symfony\Component\HttpFoundation {
    class ResponseHeaderBag { public function setCookie(object $cookie): void {} }
}
