# Local time suite

Isolated checks for `\CitOmni\Kernel\Support\LocalTime`: the local now and today, a typed time as the moment it means, and a stored moment as the value of a form field. They cover both changes of the clocks, midnight and New Year. No database, no Composer autoloader, and no setup per session.

## Run

```
php tests/local-time/run.php
```

Expected result:

```
14 passed, 0 failed
```

`PASS` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

The real `App` runs from `src/`, loaded by the autoloader in `tests/bootstrap.php`. Each `LocalTime` gets an App of its own, whose `config/citomni_cfg.php` holds `locale.timezone`. The files are in the suite's run directory, `citomni_kernel_local-time_test_<random>` under `sys_get_temp_dir()`, which is removed at shutdown. `\CitOmni\Cli\Boot\Registry` is an alias of `tests/Fixtures/RegistryFixture.php`, because the kernel does not depend on citomni/cli.

PHP runs in UTC, as `Runtime::configure()` sets it, except in the last check. Most checks use `Europe/Copenhagen`, where summer time begins on 29 March 2026 and ends on 25 October 2026, both at 01:00 UTC.

`now()`, `today()` and `nowLocal()` read the clock themselves. The check of `today()` needs no certain time of day: At any time there is a zone where the day has just begun and one where it is about to end, and it uses those two.

The check of whole years does not take its expectation from the class under test. It goes through the year in UTC, a quarter of an hour at a time, and notes for each moment what the clock shows according to `DateTimeZone`. The first moment that shows a local time is the one that it must mean, and a local time that no moment shows must be refused.

## Checks

None of the checks is a regression check, because the class was added together with them.

| Check | Covers |
|---|---|
| now() is the current time in the app timezone, and in UTC without one | The moment and its timezone; `UTC` without `locale.timezone` |
| today() is the local date on both sides of midnight | Two zones one hour apart, with midnight between them |
| nowLocal() is what the clock shows, in the form of a datetime column | The value to compare a `_local` column with |
| parse() reads the typed forms as local times, in winter and in summer | A space or `T`, with and without seconds, surrounding whitespace; the timezone of the result |
| parse() refuses other forms, and dates and times that do not exist | Relative texts, a date or a time alone, a zone in the text, `2026-02-30`, `24:00` and a 60th second |
| parse() takes the first of the two moments when the clocks go back | The repeated hour, from its first to its last second, and the seconds beside it |
| parse() refuses a time that the clocks skip when they go forward, and nothing beside it | The skipped hour, from its first to its last second, and the seconds beside it |
| parse() and toInput() agree on the day around midnight and at New Year | Local times whose date in UTC is the day, and the year, before |
| toInput() shows a stored moment in local time to the minute, and nothing for null | Winter and summer, seconds and fractions, the two moments of one local time |
| A field that comes back as it was shown keeps the stored moment | Seconds, fractions, and both moments of a repeated local time |
| A field that comes back changed is read as typed | Another minute, an emptied field, a skipped time, and a form without a stored moment |
| toInput() and parse() refuse a stored value that is no datetime | `\InvalidArgumentException` for other formats, `2026-02-30` and the zero date |
| Through a year of any timezone, a typed time is the first moment that shows it, and a field keeps its moment | A whole year of six zones: half an hour of summer time, a change at midnight, an offset of quarters of an hour, and a skipped day |
| Nothing depends on the timezone of PHP | `parse()`, `toInput()` and `now()` with PHP in three other zones |

`php tests/run.php` runs every suite in the package.
