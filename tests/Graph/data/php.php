<?php

namespace Hallpass\Examples\php;

function payment(): void {}
function pay(): void // does: network
{
    payment();
}
function clock(): array // does: clock
{
    return [time(), date('Y'), new \DateTimeImmutable(), new \DateTimeImmutable('tomorrow')];
}
function fixedDates(string $date): array
{
    return [date('Y', 0), new \DateTimeImmutable('2020-01-01'), new \DateTimeImmutable($date), new \DateTimeImmutable($date.' 10:00'), mktime(0, 0, 0, 1, 1, 2020)];
}
function reads(string $path): string // does: disk.read
{
    return file_get_contents($path).fopen($path, 'r');
}
function writes(string $path): void // does: disk.write
{
    file_put_contents($path, 'x');
    fopen($path, 'a+');
}
function memory(): void
{
    fopen('php://memory', 'w+');
    file_get_contents('php://input');
}
function downloads(string $id): void // does: network: api.example.com, cdn.example.com
{
    file_get_contents('https://api.example.com/users/'.$id);
    copy("https://cdn.example.com/$id", 'php://memory');
}
function anyHost(string $host): void // does: network: *
{
    file_get_contents('https://'.$host.'/x');
}
function computed(array $values): array
{
    sort($values);

    return array_map(static fn(string $value): string => trim(strtoupper($value)), $values);
}
function shell(): void // does: process; random
{
    `ls`;
    random_int(1, 2);
}
function dynamic(string $code): void // does: unknown: eval()
{
    eval($code);
}
function includes(string $file): void // does: unknown: include of a computed file
{
    include $file;
}
function postgres(\PgSql\Connection $connection): void // does: database.read: users; database.write: logs
{
    pg_select($connection, 'users', ['id' => 1]);
    pg_insert($connection, 'logs', ['x' => 1]);
}
function ftp(\FTP\Connection $connection): void // does: disk.write; network
{
    ftp_get($connection, '/tmp/x', 'x');
}
function calendar(): array // does: clock
{
    return [unixtojd(), easter_date()];
}
function fixedCalendar(): array
{
    return [unixtojd(0), easter_date(2020)];
}
function namedArguments(string $path): void // does: disk.read; network: api.example.com
{
    file_get_contents(filename: 'https://api.example.com/v1');
    fopen(mode: 'r', filename: $path);
}
function namedHarmless(): array
{
    return [fopen(mode: 'r+', filename: 'php://memory'), new \DateTimeImmutable(datetime: '2020-01-01'), new \DateTimeImmutable(timezone: new \DateTimeZone('UTC'), datetime: '2020-01-01'), date(timestamp: 0, format: 'Y')];
}
function namedClock(): string // does: clock
{
    return date(format: 'Y');
}
function unpackedArguments(array $arguments): string
{
    return date(...$arguments);
}
function timeOfToday(): array // does: clock
{
    return [new \DateTimeImmutable('15:30')];
}
function readsByDefault(string $path): void // does: disk.read
{
    new \SplFileObject($path);
}
function hostWithNumbers(): void // does: network: [::1]
{
    file_get_contents('http://[::1]:8080/api');
}
