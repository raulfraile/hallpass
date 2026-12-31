<?php

namespace App;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Routing\Attribute\Route;

final class Invoices
{
    public function __construct(private Connection $connection) {}

    public function find(int $id): array
    {
        return $this->connection->fetchAllAssociative('SELECT * FROM invoices WHERE id = ?', [$id]);
    }
}

final class InvoiceService
{
    public function __construct(private Invoices $invoices) {}

    public function show(int $id): array
    {
        return $this->invoices->find($id);
    }
}

#[Route('/invoices')]
final class InvoiceController
{
    public function __construct(private InvoiceService $service) {}

    #[Route('/{id}', methods: ['GET'])]
    public function show(int $id): array
    {
        return $this->service->show($id);
    }

    #[Route('/help')]
    public function help(): string
    {
        return 'help';
    }
}

#[AsCommand('app:clean')]
final class CleanCommand
{
    public function __invoke(): int
    {
        unlink('/tmp/x');

        return 0;
    }
}

final class Listener
{
    #[AsEventListener]
    public function onRequest(): void
    {
        time();
    }
}
