<?php

namespace Hallpass\Examples\Calls;

use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Vendor\Unknown;

final class Welcome {}

interface Mailer
{
    public function send(): void;
}
abstract class BaseMailer
{
    public function send(): void // does: network: mail.example.com
    {
        $this->deliver();
    }
    abstract protected function deliver(): void;
}
final class HttpMailer extends BaseMailer implements Mailer
{
    public function __construct(private HttpClientInterface $client) {}
    protected function deliver(): void // does: network: mail.example.com
    {
        $this->client->request('POST', 'https://mail.example.com/send');
    }
}
final class FileMailer implements Mailer
{
    public function send(): void // does: disk.write
    {
        file_put_contents('/tmp/mail', '');
    }
}
final class FakeMailer implements Mailer
{
    public function send(): void
    {
        exec('fake');
    }
}
interface Orphan
{
    public function run(): void;
}
trait Sleeps
{
    public function pause(): void // does: clock
    {
        sleep(1);
    }
}
final class Service
{
    use Sleeps;

    public function __construct(private Mailer $mailer) {}

    public function throughInterface(): void // does: disk.write; network: mail.example.com
    {
        $this->mailer->send();
    }
    public function throughClosure(array $values): array // does: disk.write; network: mail.example.com
    {
        return array_map(function () { $this->mailer->send(); }, $values);
    }
    public function throughCallable(array $values): array // does: clock
    {
        return array_map($this->pause(...), $values);
    }
    public function recursive(int $n): void // does: random
    {
        $n > 0 ? $this->other($n - 1) : null;
        random_int(0, 1);
    }
    private function other(int $n): void // does: random
    {
        $this->recursive($n);
    }
    public static function create(): static
    {
        return new static(new FileMailer());
    }
}
final class Invokable
{
    public function __invoke(): void // does: environment
    {
        getenv('X');
    }
}

function invokes(Invokable $object): void // does: environment
{
    $object();
}
function noImplementation(Orphan $orphan): void // does: unknown: Orphan::run()
{
    $orphan->run();
}
function vendor(Unknown $object): void // does: unknown: Unknown::run()
{
    $object->run();
    $object->pure();
}
function untyped($object): void // does: unknown: ->run() on an object of unknown type
{
    $object->run();
}
function computedName(Service $service, string $method): void // does: unknown: a method whose name is computed
{
    $service->$method();
}
function messages(MessageBusInterface $bus, LoggerInterface $logger): void // does: log; message: Hallpass\Examples\Calls\Welcome
{
    $bus->dispatch(new Welcome());
    $logger->info('x');
}
function guzzle(\GuzzleHttp\Client $client): void // does: network: api.example.com, www.example.com
{
    $client->get('https://api.example.com/users');
    $client->request('POST', 'https://www.example.com/users');
}
function guzzleWithAnyUrl(\GuzzleHttp\Client $client, string $url): void // does: network: *
{
    $client->get($url);
}
function guzzleWithBaseUri(\GuzzleHttp\Client $client): void // does: network: *
{
    $client->get('/users');
}
function guzzleInterface(\GuzzleHttp\ClientInterface $client): void // does: network
{
    $client->request('GET', 'https://api.example.com/users');
}
function builtInClasses(): void
{
    $list = new \ArrayObject();
    $list->append(1);
    (new \DateTimeImmutable('2020-01-01'))->modify('+1 day');
}
