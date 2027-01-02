# Runtime suite

Isolated checks for `\CitOmni\Kernel\Runtime::configure()`, which gives the PHP process its timezone, default charset and ICU locale, and for the timezones that `\CitOmni\Kernel\Support\AppInfo` reports. No database, no Composer autoloader, and no setup per session.

## Run

```
php tests/runtime/run.php
```

Expected result:

```
6 passed, 0 failed
```

Without the intl extension, the check of the ICU locale is skipped:

```
5 passed, 0 failed, 1 skipped
```

`PASS` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

The real `App` runs from `src/`, loaded by the autoloader in `tests/bootstrap.php`. Each case gets an App of its own, whose `config/citomni_cfg.php` holds the `locale` node. The files are in the suite's run directory, `citomni_kernel_runtime_test_<random>` under `sys_get_temp_dir()`, which is removed at shutdown.

`\CitOmni\Http\Boot\Registry` and `\CitOmni\Cli\Boot\Registry` are aliases of `tests/Fixtures/RegistryFixture.php`, because the kernel depends on neither package.

PHP is in `Asia/Kathmandu` before each case, as it can be from `date.timezone` in `php.ini`, so a case cannot pass because PHP was in UTC already.

## Checks

R marks a regression check. Against the kernel as it was in `1c8b52d`, which gave PHP the timezone of cfg `locale.timezone`, every R check fails: `2 passed, 4 failed`. The check of a value that is no text also fails against `7f427f3`, which cast the value before it put PHP in UTC: `5 passed, 1 failed`. The other checks pin existing behavior.

| | Check | Covers |
|---|---|---|
| R | PHP runs in UTC in both modes, whatever cfg locale.timezone is | HTTP and CLI, with a timezone, with `UTC`, with `null` and without the key |
| R | A cfg locale.timezone that names no timezone fails, and leaves PHP in UTC | An unknown name, an abbreviation, an offset and an empty text; the message |
| R | A cfg locale.timezone that is no text fails in the same way | An associative array, a list, a boolean and a number; the message, which names the cfg key, and the timezone that PHP is left in |
| | The default charset follows cfg, and is UTF-8 without it | `default_charset` of PHP |
| | The ICU locale follows cfg, and is en_US without it | `\Locale::getDefault()`. Skipped without the intl extension. |
| R | AppInfo tells the timezone of PHP and that of the app, and one moment in both | `timezone`, `timezone_local`, `datetime_utc` and `datetime_local`, before and after boot, and without `locale.timezone` |

`php tests/run.php` runs every suite in the package.
