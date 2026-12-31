<p align="center">
  <img src="doc/images/logo.svg" width="128" height="128" alt="">
</p>

<h1 align="center">Hallpass</h1>

A [PHPStan](https://phpstan.org) extension that keeps track of what each part of your code may **do**: read or write a
table, call another server, write to the disk, send an email...

Somebody, or an AI, changes a function five calls below a controller, and now that page also calls another server. The
diff does not show it, but Hallpass does:

```
GET /invoices/{id} may not do this: network: api.example.com.
Path: InvoiceService::show() (InvoiceController.php:39) → Invoices::find() (InvoiceService.php:27) → file_get_contents() (Invoices.php:16)
```

## The permissions file

`hallpass.json` lists what each route, command and listener does. You keep it in the repository:

```json
{
    "GET /invoices/{id}  App\\Controller\\InvoiceController::show": [
        "database.read: invoices, owners"
    ],
    "app:rates:update  App\\Command\\UpdateRatesCommand": [
        "clock",
        "database.write: rates",
        "network: api.example.com"
    ]
}
```

If the code does something that is not in the file, PHPStan fails. If the change is right, update the file, and the new
permission is a line in the diff that somebody can review:

```bash
vendor/bin/phpstan analyse --error-format=hallpass
```

Permissions that are no longer used are errors too, so the file is always what the code does today.

An AI can also run that command. Hallpass does not stop it: it makes the change **visible**. Review the changes in
`hallpass.json`, for example with a `CODEOWNERS` rule, and use limits for what must never happen.

## Installation

```bash
composer require --dev raulfraile/hallpass phpstan/extension-installer
vendor/bin/phpstan analyse --error-format=hallpass
```

Without the extension installer, include `vendor/raulfraile/hallpass/extension.neon` in your `phpstan.neon`.

It needs PHP 8.1 or later and PHPStan 2.1.2 or later. Analyse the whole project: with only some files, it says nothing.

## Limits

What a part of the code may do, also through what it calls. Anything else is an error:

```neon
parameters:
    hallpass:
        limits:
            'App\Domain\*': [] # nothing
            'App\Reporting\*': [database.read, clock]
```

Or in the code, in a class, trait, method or function:

```php
/** @hallpass-only database.read, clock */
final class MonthlyReport
```

Without effects, `@hallpass-only` means nothing at all. If a function has several limits, all of them must allow the
effect, so an annotation cannot loosen a limit of the configuration.

A limit counts what really happens in the end. If a service of the domain calls the interface of a repository, and its
implementation uses the database, the service reads the database, and `'App\Domain\*': []` is an error. An annotation in
an interface does not limit the classes that implement it.

## Effects

| | |
|---|---|
| Data | `database.read`, `database.write`, `database.delete`, `database.schema`, `disk.read`, `disk.write`, `cache` |
| Outside | `network`, `email`, `message`, `process` |
| Visitor | `user` (asks who it is, or what they may do), `login` (changes who is logged in), `session`, `cookie` |
| Others | `log`, `clock`, `random`, `environment`, `unknown` |

A route that writes and does not have `user` never asks who is there. It may be right, or it may be a problem. Rules that
are only in the configuration, such as `access_control` in `security.yaml`, are not seen.
If the project has its own login, tell Hallpass which method asks for the user, such as `'App\Auth\Sessions::current()': user`
in `effects`.

A `DELETE` or `UPDATE` without conditions says so: `database.delete: orders (all rows)`.

Hallpass already knows the functions of PHP, and the most used parts of Symfony, Laravel, Doctrine, Guzzle and the PSR
interfaces.
It looks at the arguments: a `SELECT` reads and a `DELETE` writes, `php://memory` is not the disk, and
`new DateTimeImmutable('2020-01-01')` does not need the clock. Tables, hosts and messages are shown if they are written in
the code, and `*` if they are only known when it runs.

You can add your own effects, and use them in limits, annotations and the file:

```neon
parameters:
    hallpass:
        customEffects: [payment, ai]
        effects:
            'App\StripeGateway::charge()': payment
        limits:
            'App\Import\*': [database.read, database.write] # it never charges
```

`unknown` is a call that Hallpass cannot follow, such as a library that it does not know. Tell it what it does:

```neon
parameters:
    hallpass:
        effects:
            'Vendor\Payments::charge()': network
            'Vendor\Payments::*()': none
        harmless:
            - 'Vendor\Text\*'
```

Or in the code, in a method or function:

```php
/** @hallpass-does network */
public function charge(string $driver): void
{
    $this->drivers->$driver();
}
```

It replaces the `unknown` of the calls that the function makes by itself. What Hallpass can see is still there, and so is
the `unknown` of other functions. It needs at least one effect, so it cannot be used to hide something.

A library can also use `@hallpass-does` to tell its users what it does, without installing anything. As its code is not
analysed, Hallpass believes it, and without effects it means that the function does nothing.

Mistakes in the annotations are errors, so a typo does not remove a limit.

## Message buses

A controller that only sends `new CreateOrder()` to a bus also does what its handler does. Hallpass follows it:

```
"POST /orders  App\\Controller\\OrderController::create": [
    "database.write: orders",
    "message: App\\Order\\CreateOrder"
]
```

- **Buses:** Symfony Messenger, PSR-14 events, Tactician and Laravel. Your own buses need no configuration, whatever their
  names are: a method that gives its parameter to a bus is a bus too.
- **Handlers:** methods with `#[AsMessageHandler]` or `#[AsEventListener]`, event subscribers, the jobs and listeners of
  Laravel, and any `__invoke()` or `handle()` whose only required parameter has the class of the message.
- **Recorded events:** in `$bus->publish(...$order->pullEvents())`, the events are the ones created by the code that the
  function calls.

If a bus finds the handler in a container by its name, declare it, or write `@hallpass-dispatches` in its method:

```neon
parameters:
    hallpass:
        buses:
            - 'App\Shared\QueryBus::query()'
```

Hallpass does not know if a message is handled now or later in a queue, as that is not in the code. It says what happens
in the end.

More options:

```neon
parameters:
    hallpass:
        file: %currentWorkingDirectory%/hallpass.json
        entryPoints: # besides routes, commands, listeners, message handlers and scheduled tasks
            - 'App\Job\*::handle'
        pages: # files that the web server or the console run directly, from the folder of hallpass.json
            - 'public/*.php'
        ignore: # their code does not count
            - 'Tests\*'
            - '*\Tests\*'
```

## Laravel

Its routes, commands, jobs, listeners and middleware are entries of the file. The routes are only seen if they are
analysed, and most projects only have `app` in their paths:

```neon
parameters:
    paths:
        - app
        - routes
```

Eloquent shows the class of the model, and `DB::table()` the table. The models that a route loads for its arguments, and
the rules of the form requests, count too. [Larastan](https://github.com/larastan/larastan) is not needed, but without it
PHPStan does not know the type of a query that is kept in a variable, `$query = User::where(...)`, and what it does later
is `unknown`.

The facades of the project are `unknown` too, as only the container knows their class. Tell Hallpass what they do:

```neon
parameters:
    hallpass:
        effects:
            'App\Facades\License::*()': cache
```

## What it does not see

- In Laravel: policies, events of the models and observers, casts and accessors, relations loaded by name such as
  `with('posts')`, validation rules that query the database, Blade, and the closures of `Schedule::call()`. The prefix that
  a route file gets in `bootstrap/app.php` is not in the names of its routes.
- Entities that Symfony loads for the arguments of a controller, such as `show(Post $post)`.
- Handlers and listeners that are only connected in YAML, if their method is not `__invoke()` or `handle()`, and the
  middleware of a bus.
- Code that PHP runs by itself: `__toString()`, `__get()`, destructors, property hooks, iterators.
- The constructors of the services that a container creates.
- Functions called by their name in a text, such as `call_user_func('unlink')`.
- Files that are included but not analysed.
- Templates, and what the database does by itself, such as triggers.
- Dates in a variable. `new DateTimeImmutable($text)` is not the clock, even if the text is `now`.

And it may show more than what really happens:

- A call to an interface counts for all its implementations.
- It does not look at conditions: something that only happens sometimes is also in the file.

## License

MIT
