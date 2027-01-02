# Changelog

## 0.3.1 - 2027-01-02

Some effects are more precise now: update `hallpass.json` if it reports changes.

- Fixed: the details of the arguments with a name were lost, such as in `file_get_contents(filename: 'https://...')`, that
  was `disk.read` and not `network`
- Fixed: `(all rows)` was missing in a `DELETE` or `UPDATE` after a `WITH`, or with the conditions only in a subquery
- Fixed: the table of `"public"."users"` was `public`, and now it is `public.users`
- Fixed: a time without a date, such as `new DateTime('15:30')`, is of today: it uses the clock
- Fixed: `new SplFileObject($path)` only reads
- Fixed: the host of an address with IPv6
- Laravel: `apiResource()` does not have the routes `create` and `edit`

## 0.3.0 - 2027-01-01

- Message buses: whoever sends a message also does what its handlers do. The buses of the project are found by
  themselves, and `buses` or `@hallpass-dispatches` declare the ones that use a container
- New effects: `database.delete` and `database.schema`, that were part of `database.write`; `user` and `login`, that were
  part of `session` in some cases; and `cookie`. **Update `hallpass.json` once**, and add `database.delete` to the limits
  with `database.write` that also delete
- `customEffects`: effects of your own, such as `payment`
- A `DELETE` or `UPDATE` without conditions is shown with `(all rows)`
- A name in `effects` that is not an effect is an error
- Fixed: anonymous classes inside of the ignored namespaces, such as the ones of the tests, were not ignored

## 0.2.1 - 2026-12-31

- Fixed: functions of the project with the name of a helper of Laravel, such as `cache()`, were taken for it in projects
  without Laravel

## 0.2.0 - 2026-12-31

- Laravel: routes, commands, jobs, listeners and middleware are entries, and the effects of its classes are known
- The alias of a table is not in its name: `users as u` is `users`

## 0.1.1 - 2026-12-31

- New option `pages`, for PHP files that are run directly, without a framework
- The code outside of functions, and the files that it includes, count too
- Known: the HTML sanitizer, password hashers and polyfills of Symfony, and Composer's Semver
- Loading a class in `spl_autoload_register()` is not an unknown effect

## 0.1.0 - 2026-12-31

- First version: permissions file, limits, `@hallpass-only`, `@hallpass-does`, and the effects of PHP, Symfony and Doctrine
