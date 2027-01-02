# CitOmni Kernel

Ultra-lean application kernel for CitOmni-based applications.

`citomni/kernel` is the smallest common runtime layer in the CitOmni ecosystem. It provides the structural primitives shared by CitOmni-based applications and packages, while deliberately avoiding transport runtimes, persistence logic, and framework-level magic.

The package exists to keep application boot deterministic, explicit, cheap to execute, and frugal with resources. In CitOmni terms, that means performance is not treated as a luxury feature bolted on later, but as part of the architectural contract from day one.

Small runtime surface. Predictable behavior. Less waste. Green by design.

## What this package is

The kernel provides:

- `App` as the central application object
- `Cfg` as a strict, deep, read-only configuration wrapper
- `Arr` for deterministic array normalization and merge helpers
- `Mode` for execution-mode selection
- `Runtime` for the settings of the PHP process, UTC as its timezone among them
- `LocalTime` for the local time of the app, such as the date of today and a time that a person typed
- `Moment` for a stored time that a program reads, such as in JSON
- thin abstract base classes for:
	- `BaseController`
	- `BaseCommand`
	- `BaseOperation`
	- `BaseRepository`
	- `BaseService`

In practice, the kernel gives the rest of CitOmni a shared structural contract without trying to become a transport runtime on its own.

## What this package is not

The kernel does **not** provide:

- HTTP routing runtime
- request / response handling
- session handling
- cookies
- CSRF protection
- template rendering
- CLI command dispatch
- error handling / exception rendering
- mail, logging, DB access, or other infrastructure services

Those concerns belong in mode packages such as `citomni/http` and `citomni/cli`, or in provider/application code.

## Design goals

CitOmni kernel is built around four priorities, in order. When they conflict, the earlier one wins:

1. Determinism
	- Boot order must be explicit and reviewable.
	- Merge rules must be stable.
	- No hidden registration or discovery.	

2. Low overhead
	- Minimal indirection.
	- Minimal runtime work.
	- No namespace scanning or reflection-driven service discovery.
	- Less framework work per request/process.

3. High performance
	- Predictable data shapes.
	- Fail-fast behavior.
	- Cheap runtime primitives.
	- Lower overhead means lower CPU time, lower memory churn, and less wasted work.

4. Maintainable structure
	- Transport concerns stay outside the kernel.
	- Persistence concerns stay outside the kernel.
	- Shared contracts stay small and explicit.

CitOmni's performance philosophy is practical rather than theatrical: do less, allocate less, surprise less. That is good for latency, good for hosting costs, and, at scale, simply better engineering hygiene.

## Installation

Install through Composer:

```bash
composer require citomni/kernel
````

In real applications, `citomni/kernel` is normally used together with one or both mode packages:

* `citomni/http`
* `citomni/cli`

## Package structure

| Folder | Holds |
|---|---|
| `src/` | The classes that boot an app: `App`, `Cfg`, `Arr`, `Mode` and `Runtime` |
| `src/Command/`, `src/Controller/`, `src/Operation/`, `src/Repository/`, `src/Service/` | The base class of each layer, and the parser and the help text of a command's arguments |
| `src/Support/` | Classes that take an App: `LocalTime`, and `AppInfo`, a snapshot of the app for diagnostics |
| `src/Util/` | Pure functions, which take no App: `Moment` |
| `install/` | The scaffold manifest, and the config files and the test runner that it gives an app |
| `tests/` | One folder for each suite, with a `README.md` that says what it covers |

PSR-4 autoload root:

```json
"CitOmni\\Kernel\\": "src/"
```

## Architectural role

Within CitOmni, the kernel defines the smallest shared contract used by applications and packages.

Conceptually:

* Adapters speak transport protocols.
* Operations decide what happens.
* Repositories talk to storage.
* Services provide reusable tools.
* Utils compute.
* Exceptions encode failure semantics.

The kernel itself only ships the shared primitives and thin base classes behind that structure. It does not implement transport runtimes or infrastructure services itself.

## Entry-point constants

CitOmni applications define a few constants early in the entrypoint.

Typical HTTP entrypoint:

```php
<?php
declare(strict_types=1);

define('CITOMNI_ENVIRONMENT', 'dev');           // dev | stage | prod
define('CITOMNI_PUBLIC_PATH', __DIR__);
define('CITOMNI_APP_PATH', \dirname(__DIR__));
// Optional (recommended for stage/prod):
// define('CITOMNI_PUBLIC_ROOT_URL', 'https://www.example.com');

require CITOMNI_APP_PATH . '/vendor/autoload.php';
```

Notes:

* `CITOMNI_PUBLIC_PATH` is HTTP-only.
* `CITOMNI_APP_PATH` points to the app root.
* `CITOMNI_PUBLIC_ROOT_URL` is optional in development, but recommended explicitly in stage/production.
* The kernel assumes these are defined by the delivery-layer entrypoint, not by the kernel itself.

## `Mode`

`Mode` selects the active execution mode.

```php
enum Mode: string {
	case HTTP = 'http';
	case CLI  = 'cli';
}
```

Pass this to `App` so the kernel can load the correct mode-specific baselines and provider constants.

## `Arr`

`Arr` contains small deterministic array helpers used by the kernel.

### `Arr::mergeAssocLastWins(array $a, array $b): array`

Recursive merge for associative arrays where the later side wins per key.

Behavior:

* associative arrays are merged recursively
* under a string key, an empty array merged into an associative array changes nothing; anywhere else it replaces the earlier value
* numeric arrays (lists) are replaced, not merged
* integer keys are overwritten directly by the later side

### `Arr::normalizeConfig(mixed $x): array`

Normalizes config-like input into a plain array.

Accepted inputs:

* array
* object
* `Traversable`

Anything else throws `RuntimeException`. An enum case is rejected as the root as well, because the root must be a map.

Nested arrays, objects, and `Traversable`s are converted to arrays recursively. Enum cases are the exception: they are preserved as-is (same instance), also when the enum implements `IteratorAggregate`. A cfg value such as `'fit' => Fit::Cover` therefore reaches `$app->cfg` as the enum case, not as `['name' => 'Cover', ...]`.

## `Cfg`

`Cfg` is a strict, deep, read-only wrapper around the merged configuration array.

Examples:

```php
$app->cfg->vendor_package->retry->max_attempts;
$app->cfg['vendor_package']['retry']['max_attempts'];
```

Behavior:

* associative arrays are wrapped as nested `Cfg` nodes
* numeric arrays remain plain arrays
* a direct read throws `OutOfBoundsException` at the first missing key, at any depth
* writes/unsets throw `LogicException`
* implements `ArrayAccess`, `IteratorAggregate`, and `Countable`
* `toArray()` returns the underlying raw array

### Reading cfg

`??` and `isset()` are existence guards. PHP calls `Cfg::__isset()` (or `offsetExists()` for array syntax) for every node on the path, so neither form throws on a missing key, at any depth. `??` also falls back when the value is `null`; `isset()` is true for a key whose value is `null`. The right operand of `??` is not guarded.

Choose the form by who owns the path:

* Own cfg, a path the package's Registry ships (`CFG_COMMON`, `CFG_HTTP`, `CFG_CLI`) or a key the app defines in its own config files: read it directly, with no `??`, `isset()`, `empty()` or `?->`. A guard duplicates the baseline's default and hides a missing baseline; fix the baseline instead.
* An option over own cfg: `$this->options['key'] ?? $this->app->cfg->vendor_package->key`. Do not append another `?? <default>`.
* App cfg read by a package, another package's cfg, or a path that exists in one mode only: `?? <default>`. Use `isset()` only to branch on whether a node exists.
* A runtime-chosen key in an own map, such as a profile or storage name: `?? null`, then throw a specific exception.

```php
// Own cfg: the package's Registry ships vendor_package.retry.max_attempts.
$maxAttempts = (int)$this->app->cfg->vendor_package->retry->max_attempts;

// Cfg owned by the app or another package.
$timezone = (string)($this->app->cfg->locale->timezone ?? 'UTC');
```

## `App`

`App` is the central application object.

```php
final class App {
	public readonly Cfg $cfg;
	public readonly array $routes;

	public function __construct(string $configDir, Mode $mode);
	public function __get(string $id): object;

	public function getAppRoot(): string;
	public function getConfigDir(): string;

	public function buildConfig(?string $env = null): array;
	public function warmCache(bool $overwrite = true, bool $opcacheInvalidate = true, ?string $env = null): array;
	public function clearCache(bool $opcacheInvalidate = true): array;

	public function hasService(string $id): bool;
	public function hasAnyService(string ...$ids): bool;
	public function hasPackage(string $slug): bool;
	public function hasNamespace(string $prefix): bool;

	public function vardumpServices(): void;
	public function memoryMarker(string $label, bool $asHeader = false): void;
}
```

### Responsibilities

`App` is responsible for:

* building final configuration
* building final route arrays
* building the final service map
* exposing services as lazy singletons
* exposing the final config as a strict read-only object

At a practical level, `App` is the one shared object used throughout a CitOmni request/process.

### Construction

`new App($configDir, $mode)` expects:

* a path that resolves to your app's `/config` directory
* a `Mode` enum (`Mode::HTTP` or `Mode::CLI`)

If the config directory cannot be resolved, construction fails fast.

If compiled cache files exist, the constructor prefers them:

* `<appRoot>/var/cache/cfg.{http|cli}.php`
* `<appRoot>/var/cache/routes.http.php` (HTTP) or `<appRoot>/var/cache/commands.cli.php` (CLI)
* `<appRoot>/var/cache/services.{http|cli}.php`

If a cache file is missing or does not return an array, the kernel falls back to the normal build pipeline. A cache file that returns an array is used without checking it against its sources; see [Caches](#caches).

### Service resolution

Services are resolved lazily from a deterministic service map.

Supported definition shapes:

```php
'mailer' => \App\Service\Mailer::class,
```

or:

```php
'mailer' => [
	'class' => \App\Service\Mailer::class,
	'options' => [
		'transport' => 'smtp',
	],
],
```

Instantiation behavior is explicit:

* string FQCN -> `new $class($this)`
* array definition -> `new $class($this, $options)`

Unknown service ids fail fast.

There is:

* no autowiring
* no namespace scanning
* no fallback discovery
* no hidden service registration

### Helper examples

```php
<?php
declare(strict_types=1);

// 1) Check availability
if (!$app->hasService('router')) {
	throw new RuntimeException('Router service missing.');
}
$app->router->run();

// 2) Pick the first available cache backend
$candidates = ['apcuCache', 'redisCache', 'fileCache'];
$cacheId = null;

foreach ($candidates as $id) {
	if ($app->hasService($id)) {
		$cacheId = $id;
		break;
	}
}

if ($cacheId !== null) {
	$app->{$cacheId}->set('healthcheck', 'ok', ttl: 60);
}

// 3) Feature toggle by package slug
if ($app->hasPackage('citomni/auth')) {
	$app->role->enforce('ADMIN');
}

// 4) Namespace presence
if ($app->hasNamespace('\CitOmni\Commerce')) {
	// Optional commerce module is installed
}

// 5) Read routes directly
$homeController = $app->routes['/']['controller'] ?? null;

// 6) Lightweight timing/memory markers (dev only)
$app->memoryMarker('boot', true);
$app->memoryMarker('after-routing');
```

## Merge model

CitOmni kernel follows deterministic merge rules.

### Config and dispatch maps

For configuration and dispatch maps, merge behavior is:

* deep associative merge
* last wins
* an empty array merged into an associative array changes nothing, so a source that declares a map as `[]` for other sources to fill can come before or after them

Configuration supports shared provider and app layers before mode-specific overlays. There is no vendor `CFG_COMMON`; the vendor baseline is supplied by the selected mode package.

Effective config order:

1. vendor mode-specific baseline
2. provider common cfg, if defined
3. provider mode-specific cfg, if defined
4. app common cfg, if present
5. app mode-specific cfg, if present
6. app common environment overlay, if present
7. app mode-specific environment overlay, if present

Dispatch maps remain mode-specific. HTTP uses routes, and CLI uses commands. There is no `ROUTES_COMMON` or `COMMANDS_COMMON`.

### Services

For services, merge behavior is:

* PHP array union (`+`)
* left wins

Service maps support shared provider and app layers before mode-specific overrides. There is no vendor `MAP_COMMON`; the vendor baseline is supplied by the selected mode package.

Effective precedence, highest first:

* app mode-specific service file
* app common service file
* provider mode-specific service map
* provider common service map
* vendor mode-specific service map

In short:

* config/dispatch maps: last wins
* services: left wins

That distinction is intentional and part of the contract.

## Build sources

Official app skeletons provide these standard config files:

* `config/citomni_cfg.php`
* `config/services.php`
* `config/providers.php`

Runtime tolerates missing standard files for backwards compatibility. New apps get them from `citomni/installer`.

Optional app overlays include:

* `config/citomni_cfg.{env}.php`
* `config/citomni_http_cfg.php`
* `config/citomni_http_cfg.{env}.php`
* `config/citomni_cli_cfg.php`
* `config/citomni_cli_cfg.{env}.php`
* `config/services_http.php`
* `config/services_cli.php`

An app also has `config/CONFIGURATION.md`, a summary of what each of these files is for and which one wins. The kernel's scaffold manifest gives every app the same text: `citomni/installer` writes the file and updates it with the installed kernel, so the app neither edits nor commits it. The full guide for config files is [`config/README.md`](https://github.com/citomni/demo-app/blob/main/config/README.md) in citomni/demo-app.

The text is in `install/scaffold/config/CONFIGURATION.md.stub`. It fits on about one screen, and it keeps the facts that comments in the other config files refer to: the role of each file, the merge order of cfg, the precedence of services, and how a layer changes or removes a route or a command. It must not contain double braces: The installer reads them as a placeholder and fails on one that it does not know.

### Config

`App::buildConfig()` builds config in this order. Later entries override earlier entries through deep associative merge.

For HTTP:

1. mode-package baseline `CFG_HTTP`
2. provider `CFG_COMMON`, if defined
3. provider `CFG_HTTP`, if defined
4. `config/citomni_cfg.php`, if present
5. `config/citomni_http_cfg.php`, if present
6. `config/citomni_cfg.{env}.php`, if present
7. `config/citomni_http_cfg.{env}.php`, if present

For CLI:

1. mode-package baseline `CFG_CLI`
2. provider `CFG_COMMON`, if defined
3. provider `CFG_CLI`, if defined
4. `config/citomni_cfg.php`, if present
5. `config/citomni_cli_cfg.php`, if present
6. `config/citomni_cfg.{env}.php`, if present
7. `config/citomni_cli_cfg.{env}.php`, if present

Missing app config files are ignored for backwards compatibility. Existing config files must return values accepted by `Arr::normalizeConfig()`. Official scaffolded config files return arrays.

### Dispatch maps

Dispatch maps remain mode-specific and use deep associative merge with last-wins behavior.

HTTP routes are built from:

1. mode-package baseline `ROUTES_HTTP`
2. provider `ROUTES_HTTP`, if defined
3. `config/citomni_http_routes.php`, if present
4. `config/citomni_http_routes.{env}.php`, if present

CLI commands are built from:

1. mode-package baseline `COMMANDS_CLI`
2. provider `COMMANDS_CLI`, if defined
3. `config/citomni_cli_commands.php`, if present
4. `config/citomni_cli_commands.{env}.php`, if present

A source removes an entry of an earlier source by setting it to `null`, like `'notice:schedule' => null` in `config/citomni_cli_commands.prod.php` for a command that a provider registers. The kernel drops `null` entries after the last merge, so a removed entry is missing from `$app->routes` or `$app->commands` and from the cache. A placeholder route under `'regex'` is removed the same way, and `'regex' => null` removes every placeholder route. Only whole entries are removed; a `null` field inside an entry stays as merged. An empty array removes nothing: `'regex' => []` keeps the placeholder routes of earlier sources.

There are no common dispatch constants. `ROUTES_HTTP` and `COMMANDS_CLI` stay tied to their transport adapters.

### Services

Services are built with PHP array union semantics. The first matching service id wins.

Effective HTTP precedence, highest first:

1. `config/services_http.php`, if present
2. `config/services.php`, if present
3. provider `MAP_HTTP`, if defined
4. provider `MAP_COMMON`, if defined
5. mode-package baseline `MAP_HTTP`

Effective CLI precedence, highest first:

1. `config/services_cli.php`, if present
2. `config/services.php`, if present
3. provider `MAP_CLI`, if defined
4. provider `MAP_COMMON`, if defined
5. mode-package baseline `MAP_CLI`

Later providers in `config/providers.php` have higher precedence than earlier providers. Existing service files must return arrays.

## Providers and boot metadata

Provider packages contribute boot metadata through:

```php
src/Boot/Registry.php
```

Typical constants are:

* `MAP_COMMON`
* `MAP_HTTP`
* `MAP_CLI`
* `CFG_COMMON`
* `CFG_HTTP`
* `CFG_CLI`
* `ROUTES_HTTP`
* `COMMANDS_CLI`

All are optional.

Important rules:

* routes must not be nested inside config constants
* commands must not be nested inside config constants
* there is no `ROUTES_COMMON` or `COMMANDS_COMMON`

A provider may contribute only services, only config, only routes, only commands, or any combination of these.

## Mode-package baseline note

The current kernel implementation reads mode-package baselines from:

* `\CitOmni\Http\Boot\Registry`
* `\CitOmni\Cli\Boot\Registry`

Specifically, it expects mode-specific constants such as:

* `CFG_HTTP` / `CFG_CLI`
* `MAP_HTTP` / `MAP_CLI`
* `ROUTES_HTTP` / `COMMANDS_CLI`

There is no vendor `CFG_COMMON` or vendor `MAP_COMMON`. Shared package defaults belong in provider `CFG_COMMON` / `MAP_COMMON` constants or in app-level common files.

So while provider packages are documented via `src/Boot/Registry.php`, the current kernel code also expects Registry-based baseline access from the mode packages it integrates with.

## Caches

The kernel can use compiled cache artifacts for configuration, dispatch maps (routes in HTTP mode, commands in CLI mode), and services.

Cache targets:

* `var/cache/cfg.http.php`
* `var/cache/routes.http.php`
* `var/cache/services.http.php`
* `var/cache/cfg.cli.php`
* `var/cache/commands.cli.php`
* `var/cache/services.cli.php`

An `App` reads, warms, and clears only the three files of its own mode.

These caches are performance tools, not correctness mechanisms.

Expected properties:

* side-effect free
* plain PHP files
* deterministic content
* safe to regenerate

While a cache file exists, the constructor uses it instead of the sources it was built from, and nothing checks whether it is still current. Changes to `/config`, `providers.php`, or the `Registry` constants of the mode package or a provider (for example after `composer update`) take effect only after the cache is warmed again or cleared. The same holds for the environment: A cache warmed with `warmCache(env: 'prod')` is used as is by the same app running as `dev`.

Only a missing file or a non-array return counts as a cache miss. Other failures do not fall back to a rebuild:

* A syntax error in a cache file, for example from a truncated copy, throws `ParseError`.
* A reference to an enum class or case that no longer exists throws `Error`.
* With `opcache.validate_timestamps=0`, the web server's OPcache keeps serving the old compiled file until the file is invalidated or OPcache is reset from that SAPI.

### `warmCache()`

`warmCache(bool $overwrite = true, bool $opcacheInvalidate = true, ?string $env = null): array` rebuilds config, dispatch, and services, then writes each of the three cache files atomically (temp file and rename). A build error leaves the existing files untouched. The three files are not replaced as a set: If a write fails, the files written before it stay in place.

Returned shape:

```php
[
	'cfg' => '/absolute/path/to/cfg.http.php' | null,
	'dispatch' => '/absolute/path/to/routes.http.php' | null, // commands.cli.php in CLI mode
	'services' => '/absolute/path/to/services.http.php' | null,
]
```

If `overwrite` is `false` and a target already exists, that entry returns `null`.

Typical deploy usage:

```php
$app = new \CitOmni\Kernel\App(__DIR__ . '/../config', \CitOmni\Kernel\Mode::HTTP);
$app->warmCache(overwrite: true, opcacheInvalidate: true);

$cli = new \CitOmni\Kernel\App(__DIR__ . '/../config', \CitOmni\Kernel\Mode::CLI);
$cli->warmCache(overwrite: true, opcacheInvalidate: true);
```

Ensure the process can write to `<appRoot>/var/cache/`.

### `clearCache()`

`clearCache(bool $opcacheInvalidate = true): array` removes the three cache files of the App's mode. Later `App` instances for that mode rebuild from sources until `warmCache()` runs again; the calling instance keeps what it already loaded.

The returned shape matches `warmCache()`: the removed path per entry, or `null` when that file was not present.

```php
$removed = $app->clearCache();
```

* With `opcacheInvalidate`, each file is invalidated in OPcache before it is unlinked, when `opcache_invalidate()` exists.
* OPcache is per SAPI. Called from the CLI, the invalidation does not reach the web server's OPcache (PHP-FPM, mod_php).
* A file that exists but cannot be removed throws `RuntimeException`. Files removed before the failure stay removed.
* The process needs write permission on `<appRoot>/var/cache/`.

`citomni/cli` exposes both methods as the `cache:warm` and `cache:clear` commands, including the HTTP caches.

## Time

An app has two kinds of time:

* A **moment** is a point in time, such as when an article was published. PHP runs in UTC in every mode, a `datetime` column holds a moment in UTC, and [`citomni/infrastructure`](https://github.com/citomni/infrastructure) runs the session of the `db` service in UTC.
* A **local time** is what a clock on the wall shows, such as when a concert begins. A column whose name ends in `_local` holds one as it was typed, and no code converts it. The same goes for a date without a time of day, such as a due date, in a `date` column.

`locale.timezone` in cfg is the zone of the app's local time: People read and type times in it, and a day begins at its midnight. Without the key, it is UTC. It decides nothing about how a moment is stored: `Runtime::configure()`, which the kernel of each mode calls at boot, gives PHP UTC whatever the key says, and throws a `RuntimeException` when it names no timezone.

PHP's own functions are therefore right for a stored moment: `new \DateTimeImmutable($article['published_at'])` reads it, and `\date('Y-m-d H:i:s')` is the current one as a column holds it. They are wrong for what a person reads or types, which has two homes:

* Templates show a time with the helpers of [`citomni/http`](https://github.com/citomni/http): `$dt()` shows a moment in the app's local time, and `$dtLocal()` a `_local` value as it was typed.
* All other code uses `\CitOmni\Kernel\Support\LocalTime`.

A program that reads a stored moment outside the database, such as the client of a JSON route, cannot tell from the text of the column that it is in UTC. So a moment leaves the app in the form that `\CitOmni\Kernel\Util\Moment` writes, which says so.

### `LocalTime`

| Call | Result |
|---|---|
| `now()` | The current time, as a `\DateTimeImmutable` in the app's timezone |
| `today()` | The date of today, such as `2026-12-24`, to compare with a `date` column |
| `nowLocal()` | The current local time, such as `2026-12-24 08:00:00`, to compare with a `_local` column, for which `NOW()` is wrong |
| `parse($input, $stored = null)` | The moment that a typed date and time means, as a `\DateTimeImmutable` in the app's timezone, or `null` when it means none |
| `toInput($stored)` | A stored moment as the value of an `input type="datetime-local"`, such as `2026-12-24T08:00`, and `''` for `null` |

A form shows a stored moment and reads it back. This is an app in `Europe/Copenhagen`, where the clocks are one hour ahead of UTC in the winter:

```php
use CitOmni\Kernel\Support\LocalTime;

$localTime = new LocalTime($this->app);

// The column has 2026-12-24 07:00:59, and the field shows 2026-12-24T08:00.
$value = $localTime->toInput($article['publish_at']);

// When the form comes back, give parse() the moment that the field showed as well.
$publishAt = $localTime->parse($input['publish_at'], $article['publish_at']);
```

`null` means that the text is no date with a time of day, or one that does not exist, so the form is shown again with an error. An empty text gives `null` as well, so check an optional field for it first. A Repository converts an object to UTC before it stores it, because the moment of a typed time is in the app's timezone:

```php
$publishAt->setTimezone(new \DateTimeZone('UTC'))->format(LocalTime::FORMAT);
```

Three rules hold when the clocks change:

* When they go back, an hour comes twice. A typed time in that hour is the first of the two moments.
* When they go forward, an hour does not come at all. `parse()` refuses a time in it.
* A field that comes back as it was shown keeps the stored moment, also when it is the second of two, and with the seconds that the field does not show. A form that is saved without a change therefore moves no time. This is what the second argument of `parse()` is for.

Leave every typed time to `parse()`: PHP's own functions do not agree on which moment is meant in the hour that comes twice, and turn a time in the hour that does not come into another one.

Add a duration to a time in UTC, such as `new \DateTimeImmutable('+30 minutes')`, and not to `now()`. On an object in a timezone that changes its clocks, `modify()` moves the reading of the clocks: That is right for the same time tomorrow, but half an hour becomes one and a half when they go back in the meantime.

### `Moment`

`Moment::iso($stored)` writes the value of a `datetime` column in ISO 8601, with the `Z` that stands for UTC:

| The column returns | `Moment::iso()` gives |
|---|---|
| `2026-12-24 07:00:00` | `2026-12-24T07:00:00Z` |
| `2026-12-24 07:00:00.123456`, as a `datetime(6)` does | `2026-12-24T07:00:00.123456Z` |
| `null` | `null` |

```php
use CitOmni\Kernel\Util\Moment;

$this->app->response->json([
	'title'        => $article['title'],
	'published_at' => Moment::iso($article['published_at']),
]);
```

Any other text throws an `\InvalidArgumentException`. PHP's own functions read an empty text as the current time and `2026-02-30 07:00:00` as 2 March, so without the exception, a wrong value would leave the app as a time that looks right.

The value of a `_local` column has the same form, but is a local time and no moment. `Moment::iso()` cannot tell the two apart, so never give it one: The `Z` would be false.

## Dev helpers

### `vardumpServices()`

Dev-only helper that dumps the current service map.

Outside `dev`, it throws `RuntimeException`.

### `memoryMarker(string $label, bool $asHeader = false): void`

Dev-oriented lightweight marker for memory/timing diagnostics.

Behavior:

* outside `dev`, it returns immediately
* with `$asHeader = true` and headers still open, it emits:

  * `X-CitOmni-MemMark: ...`
* otherwise it emits an HTML comment

This is intentionally cheap and practical, not a profiling framework.

## App test runner

The kernel's scaffold manifest gives an app its `tests/run.php`. `citomni/installer` writes it like the app's other package-managed files, so the app does not commit it.

* In `dev` and `stage`, it hands over to the [runner of citomni/testing](https://github.com/citomni/testing#runner), which runs the app's suites and then those of its installed packages. The app has that package in `require-dev`; without it, the file says so and exits with code 1.
* In `prod`, it runs no suite: it says why and exits with code 1.

[Package suites](https://github.com/citomni/demo-app/blob/main/tests/README.md#package-suites) in citomni/demo-app describes the arguments and `tests/vendors.php`.

## Base classes shipped by the kernel

The base classes in this package are intentionally thin.

They exist to standardize constructor contracts and shared access to `App`, not to hide behavior behind inheritance.

### `BaseController`

HTTP-facing adapter base.

Responsibilities belong to the adapter layer:

* request parsing
* CSRF/session checks
* response shaping
* view/model translation for transport output

A controller must not own SQL or non-trivial orchestration.

### `BaseCommand`

CLI-facing adapter base.

Responsibilities belong to the adapter layer:

* argument parsing
* terminal output
* exit codes

A command must not own SQL or cross-cutting workflow logic.

### `BaseOperation`

Transport-agnostic orchestration base.

An operation:

* is instantiated explicitly
* has one public entry method, `execute(...)`, and optionally a side-effect-free `preflight(...)`
* is SQL-free
* may coordinate services and repositories
* returns domain-shaped arrays, or void, never or a Generator where BaseOperation allows it

Operations are introduced when orchestration earns its existence, not by default.

### `BaseRepository`

Persistence base.

Repositories own:

* SQL
* datastore IO
* persistence-oriented mapping and lookup logic

Repositories do not own transport shaping or workflow orchestration.

### `BaseService`

Reusable App-aware service base.

Services are:

* registered in the service map
* resolved through `$app->{id}`
* typically infrastructure or cross-cutting helpers

Examples include mail, logging, text lookup, formatting, caching, and similar reusable tools.

## Recommended usage pattern

The normal decision path in CitOmni is:

* trivial read/write:

  * Controller/Command -> Repository

* non-trivial orchestration:

  * Controller/Command -> Operation -> Repository/Services

This keeps the call graph explicit and prevents needless abstraction.

## Example: explicit operation usage

```php
<?php
declare(strict_types=1);

use App\Operation\PublishArticle;

$operation = new PublishArticle($this->app);
$result = $operation->execute($articleId);
```

Operations are instantiated explicitly with `new ...($this->app)`. They are not hidden behind container magic.

## Example: service access

```php
<?php
declare(strict_types=1);

if ($this->app->hasService('mailer')) {
	$this->app->mailer->send($message);
}
```

## Example: config access

```php
<?php
declare(strict_types=1);

// locale.timezone is app cfg; a package reads it with a default.
$timezone = (string)($this->app->cfg->locale->timezone ?? 'UTC');
```

## Example: route access

```php
<?php
declare(strict_types=1);

$route = $this->app->routes['/dashboard'] ?? null;
```

## Application layout context

The kernel package itself is small, but it is designed to sit inside the wider CitOmni application structure.

Typical application-layer folders include:

* `src/Http/Controller`
* `src/Cli/Command`
* `src/Operation`
* `src/Repository`
* `src/Service`
* `src/Exception`
* `config`
* `language`
* `templates`
* `public`
* `bin`
* `var`

The kernel does not require every folder to exist in this package. It only supplies the shared structural primitives used by that architecture.

## Performance philosophy

The kernel is designed around mechanical sympathy with ordinary PHP runtimes.

That means:

- explicit wiring over discovery
- arrays with predictable shapes
- lazy service instantiation
- fail-fast behavior
- no hidden runtime work

The goal is not fashionable abstraction. The goal is a small, predictable runtime surface with low operating cost.

CitOmni prefers architecture that earns its keep. If a layer, helper, or boot mechanism adds overhead without adding proportional value, it does not belong in the kernel. The fastest code is not always the code with the cleverest story, but very often the code that simply does less.

That is part of what "green by design" means here: fewer moving parts, fewer wasted cycles, and less accidental framework work between input and outcome.

## Why "green by design" matters

CitOmni treats resource efficiency as an engineering concern, not a slogan.

When a framework avoids unnecessary discovery, hidden boot work, and inflated abstraction layers, the result is not only easier to reason about. It also tends to use less CPU time, less memory, and fewer machine cycles to complete the same job.

For a single request, that may look modest. Across many requests, many CLI runs, and many deployments, it adds up. Lower overhead is good for speed, good for operational cost, and good for the broader goal of building software that wastes fewer resources.

## Failure philosophy

The kernel fails fast by design.

Typical failure cases include:

* missing config directory
* malformed provider registration
* invalid service definitions
* unknown service ids
* failed cache writes or removals
* unknown config keys
* a `locale.timezone` that names no timezone

The kernel should not silently recover from structural mistakes that deserve to be fixed.

## Testing

```bash
php tests/run.php
```

The suites run on `src/` and load no other package. Their [runner](https://github.com/citomni/testing#runner) is in citomni/testing, which `tests/run.php` finds through the environment variable `CITOMNI_TEST_VENDOR`: It names a directory that holds packages as `<vendor>/<name>`, such as the `vendor/` of an app. Without it, `tests/run.php` fails, but a suite still runs alone, such as `php tests/local-time/run.php`. The `README.md` of each suite has its expected totals.

In an app that installs the package from a source checkout, `php tests/run.php citomni/kernel` runs the same suites.

---

## Contributing

* Code style: PHP 8.5+, PSR-4, tabs, K&R braces
* Keep vendor files side-effect free
* Do not hide failures behind silent fallbacks
* Prefer deterministic structure over cleverness

---

## Coding & Documentation Conventions

All CitOmni and LiteX projects follow the shared conventions documented here:
[CitOmni Coding & Documentation Conventions](https://github.com/citomni/docs/blob/main/contribute/CONVENTIONS.md)

---

## License

**CitOmni Kernel** is open source under the **MIT License**.
See: [LICENSE](LICENSE).

**Trademark notice:** "CitOmni" and the CitOmni logo are trademarks of **Lars Grove Mortensen**.
Use of the name or logo must follow the policy in **[NOTICE](NOTICE)**. Do not imply endorsement or affiliation without prior written permission.

### FAQ (licensing)

**Can I build proprietary providers or plugins on top of CitOmni?**
Yes. Your apps and providers may use any license terms you choose.

**Do I need to keep attribution?**
Yes. Keep the copyright and license notice from `LICENSE` in distributions of the Software.

**Can I call my product "CitOmni Something"?**
No. The name "CitOmni" and the logo are protected by trademark. Do not imply sponsorship, endorsement, or affiliation without permission.

---

## Trademarks

"CitOmni" and the CitOmni logo are trademarks of **Lars Grove Mortensen**.
You may make factual references to CitOmni, but do not modify the marks, create confusingly similar logos, or imply sponsorship, endorsement, or affiliation without prior written permission.

Do not register or use `citomni` (or confusingly similar terms) in company names, domains, social handles, or top-level vendor/package names.

For details, see [NOTICE](NOTICE).

---

## Author

Developed by **Lars Grove Mortensen** © 2012-present.
Contributions and pull requests are welcome.

---

CitOmni Kernel keeps the common core deliberately small, because efficient software should spend its resources on the application's work, not on the framework getting ready to do it.

Built with ❤️ on the CitOmni philosophy: **low overhead**, **high performance**, and **ready for anything**.
