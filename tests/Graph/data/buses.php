<?php

namespace Hallpass\Examples\Buses;

use Psr\Container\ContainerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Routing\Attribute\Route;

interface Command {}
final class CreateOrder implements Command {}
final class DeleteOrder implements Command {}
final class Forgotten implements Command {}
interface Query {}
final class ListOrders implements Query {}
interface DomainEvent {}
final class OrderCreated implements DomainEvent {}

// The buses of the project, with their own names
interface CommandBus
{
    public function handle(Command $command): void;
}
trait Unwraps
{
    private function unwrapped(MessageBusInterface $bus, object $message): void // does: message: *
    {
        $bus->dispatch($message);
    }
}
final class MessengerCommandBus implements CommandBus
{
    use Unwraps;

    public function __construct(private MessageBusInterface $bus) {}
    public function handle(Command $command): void // does: message: Hallpass\Examples\Buses\Command
    {
        $this->unwrapped($this->bus, $command);
    }
}
final class LoggedCommandBus implements CommandBus
{
    public function __construct(private CommandBus $bus) {}
    public function handle(Command $command): void // does: disk.write; message: Hallpass\Examples\Buses\Command
    {
        file_put_contents('/tmp/log', $command::class);
        $this->bus->handle($command);
    }
}
final class EventBus
{
    public function __construct(private MessageBusInterface $bus) {}
    public function publish(DomainEvent ...$events): void // does: message: Hallpass\Examples\Buses\DomainEvent
    {
        foreach ($events as $event) {
            $this->bus->dispatch(new Envelope($event));
        }
    }
}
final class ContainerQueryBus
{
    public function __construct(private ContainerInterface $container) {}
    /** @hallpass-dispatches */
    public function ask(Query $query): mixed // does: unknown: ->handle() on an object of unknown type
    {
        return $this->container->get($query::class)->handle($query);
    }
}
final class DeclaredBus
{
    public function send(object $message): void // does: unknown: a method whose name is computed
    {
        $this->{'find'.$message::class}();
    }
}

// The handlers
final class CreateOrderHandler
{
    public function __construct(private EventBus $events) {}
    public function __invoke(CreateOrder $command): void // does: clock; message: Hallpass\Examples\Buses\OrderCreated; network: orders.example.com; random
    {
        file_get_contents('https://orders.example.com');
        $this->events->publish(new OrderCreated());
    }
}
final class DeleteOrderHandler
{
    public function handle(DeleteOrder $command, bool $force = false): void // does: disk.write
    {
        unlink('/tmp/order');
    }
}
final class ListOrdersHandler
{
    public function handle(ListOrders $query): array // does: disk.read
    {
        return (array) file('/tmp/orders');
    }
}
/** Not a handler: it needs something else */
final class CreateOrderPrinter
{
    public function handle(CreateOrder $command, string $printer): void // does: process
    {
        exec('print');
    }
}
/** Not a handler: it is a controller */
final class CreateOrderController
{
    #[Route('/orders')] public function __invoke(CreateOrder $command): void // does: process
    {
        exec('web');
    }
}
/** Not a handler: it only has the type */
final class OrderFormatter
{
    public function format(CreateOrder $command): string // does: environment
    {
        return (string) getenv('FORMAT');
    }
}
#[AsMessageHandler(method: 'count')]
final class EventCounter
{
    public function count(DomainEvent $event): void // does: random
    {
        rand();
    }
}
final class Mailing implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [OrderCreated::class => 'onOrder'];
    }
    public function onOrder(OrderCreated $event): void // does: clock
    {
        time();
    }
}

// Events that an object records, and somebody else publishes
final class OrderPaid implements DomainEvent {}
final class OrderLost implements DomainEvent {}
final class Order
{
    /** @var list<DomainEvent> */
    private array $events = [];
    public function pay(): void
    {
        $this->events[] = new OrderPaid();
    }
    public function lose(): void
    {
        $this->events[] = new OrderLost();
    }
    /** @return list<DomainEvent> */
    public function pullEvents(): array
    {
        return $this->events;
    }
}
final class SendReceipt
{
    public function __invoke(OrderPaid $event): void // does: email
    {
        mail('a@example.com', 'Receipt', '');
    }
}
final class CallLostProperty
{
    public function __invoke(OrderLost $event): void // does: process
    {
        exec('call');
    }
}

// Who sends them
final class Controller
{
    public function __construct(private CommandBus $commands, private ContainerQueryBus $queries, private EventBus $events, private DeclaredBus $declared, private MessageBusInterface $bus) {}
    public function create(): void // does: clock; disk.write; message: Hallpass\Examples\Buses\CreateOrder, Hallpass\Examples\Buses\OrderCreated; network: orders.example.com; random
    {
        $this->commands->handle(new CreateOrder());
    }
    public function delete(): void // does: disk.write; message: Hallpass\Examples\Buses\DeleteOrder
    {
        $this->bus->dispatch(Envelope::wrap(new DeleteOrder()));
    }
    public function named(): void // does: disk.write; message: Hallpass\Examples\Buses\DeleteOrder
    {
        $command = new DeleteOrder();
        $this->commands->handle(command: $command);
    }
    /** As a controller that gets the message from the request */
    public function given(DeleteOrder $command): void // does: disk.write; message: Hallpass\Examples\Buses\DeleteOrder
    {
        $this->commands->handle($command);
    }
    public function forgotten(): void // does: message: Hallpass\Examples\Buses\Forgotten
    {
        $this->bus->dispatch(new Forgotten());
    }
    public function events(): void // does: clock; message: Hallpass\Examples\Buses\Forgotten, Hallpass\Examples\Buses\OrderCreated; random
    {
        $this->events->publish(new OrderCreated(), new OrderCreated());
        $this->bus->dispatch(new Forgotten());
    }
    public function recorded(Order $order): void // does: email; message: Hallpass\Examples\Buses\OrderPaid; random
    {
        $order->pay();
        $this->events->publish(...$order->pullEvents());
    }
    public function list(): mixed // does: disk.read; message: Hallpass\Examples\Buses\ListOrders
    {
        return $this->queries->ask(new ListOrders());
    }
    public function declared(): void // does: disk.read; message: Hallpass\Examples\Buses\ListOrders
    {
        $this->declared->send(new ListOrders());
    }
    /** @param list<DomainEvent> $events */
    public function any(array $events): void // does: message: Hallpass\Examples\Buses\DomainEvent; random
    {
        $this->events->publish(...$events);
    }
}

function namedMessage(MessageBusInterface $bus): void // does: message: Hallpass\Examples\Buses\Forgotten
{
    $bus->dispatch(stamps: [], message: new Forgotten());
}
