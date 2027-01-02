<?php

namespace Hallpass\Examples\Database;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\EntityRepository;

class User {}

/** @extends EntityRepository<User> */
class UserRepository extends EntityRepository
{
    public function active(): array // does: database.read: Hallpass\Examples\Database\User
    {
        return $this->findBy(['active' => true]);
    }
}

function magic(UserRepository $users): void // does: database.read: Hallpass\Examples\Database\User
{
    $users->findOneByEmail('x');
}

final class Queries
{
    private const SELECT = 'SELECT * FROM users u JOIN teams t ON t.id = u.team';

    public function __construct(private Connection $connection, private \PDO $pdo) {}

    public function read(int $id): void // does: database.read: teams, users
    {
        $this->connection->fetchAllAssociative(self::SELECT.' WHERE u.id = ?', [$id]);
    }
    public function write(): void // does: database.delete: users; database.write: logs
    {
        $this->connection->executeStatement("DELETE FROM users WHERE name = 'x from y'");
        $this->connection->insert('logs', []);
    }
    public function upsert(): void // does: database.read: old; database.write: users
    {
        $this->connection->executeStatement('INSERT INTO users SELECT * FROM old ON CONFLICT (id) DO UPDATE SET name = 1');
    }
    public function with(): void // does: database.read: orders
    {
        $this->connection->fetchOne('WITH recent AS (SELECT * FROM orders) SELECT * FROM recent');
    }
    public function table(string $table): void // does: database.delete: *; database.read: *
    {
        $this->connection->fetchOne('SELECT 1 FROM '.$table);
        $this->pdo->exec("TRUNCATE TABLE $table");
    }
    public function everything(): void // does: database.delete: users (all rows); database.write: teams (all rows)
    {
        $this->pdo->exec('TRUNCATE users');
        $this->pdo->exec('UPDATE teams SET points = 0');
    }
    public function everythingAfterWith(): void // does: database.delete: orders (all rows); database.read: old
    {
        $this->pdo->exec('WITH ids AS (SELECT id FROM old WHERE id > 1) DELETE FROM orders');
    }
    public function everythingWithSubquery(): void // does: database.read: old; database.write: teams (all rows)
    {
        $this->pdo->exec('UPDATE teams SET points = (SELECT MAX(points) FROM old WHERE id > 1)');
    }
    public function someRowsInsideWith(): void // does: database.delete: users; database.write: logs
    {
        $this->pdo->exec('WITH gone AS (DELETE FROM users WHERE id = 1 RETURNING *) INSERT INTO logs SELECT * FROM gone');
    }
    public function someRowsWithSubquery(): void // does: database.delete: users; database.read: old
    {
        $this->pdo->exec('DELETE FROM users WHERE id IN (SELECT id FROM old)');
    }
    public function quotedSchemas(): void // does: database.read: app.logs, app.teams, app.users, public.users
    {
        $this->pdo->query('SELECT * FROM "public"."users"');
        $this->pdo->query('SELECT * FROM `app`.`users` JOIN [app].[teams] ON 1 = 1 JOIN app."logs" ON 1 = 1');
    }
    public function named(): void // does: database.read: users
    {
        $this->pdo->query(query: 'SELECT * FROM users');
    }
    public function someRows(string $filter): void // does: database.delete: users
    {
        $this->pdo->exec('DELETE FROM users'.$filter);
    }
    public function schema(): void // does: database.schema: *, users
    {
        $this->pdo->exec('ALTER TABLE users ADD born DATE');
        $this->pdo->exec('CREATE INDEX users_born ON users (born)');
    }
    public function filtered(array $filters): void // does: database.read: users
    {
        $where = [] === $filters ? '' : ' WHERE '.implode(' AND ', $filters);
        $this->connection->fetchOne('SELECT COUNT(*) FROM users'.$where);
    }
    public function any(string $sql): void // does: database.read: *; database.write: *
    {
        $this->connection->fetchOne($sql);
        $this->connection->executeStatement($sql);
    }
    public function wordsLikeTables(): void // does: database.read: users
    {
        $this->connection->fetchOne('SELECT EXTRACT(YEAR FROM born) FROM users WHERE (:from IS NULL OR born IS DISTINCT FROM :from)');
    }
    public function session(): void
    {
        $this->connection->beginTransaction();
        $this->pdo->exec('PRAGMA foreign_keys = ON');
        $this->connection->fetchOne('SELECT total_changes()');
        $this->connection->fetchOne('SELECT value FROM json_each(?)');
    }
}

function orm(EntityManagerInterface $manager): void // does: database.delete: Hallpass\Examples\Database\User; database.read: Hallpass\Examples\Database\User; database.write: *, Hallpass\Examples\Database\User
{
    $manager->find(User::class, 1);
    $manager->persist(new User());
    $manager->remove(new User());
    $manager->flush();
}
