# Moment suite

Isolated checks for `\CitOmni\Kernel\Util\Moment`: what it makes of the value of a `datetime` column, with and without fractions of a second, and which texts it refuses. No database, no Composer autoloader, and no setup per session.

## Run

```
php tests/moment/run.php
```

Expected result:

```
6 passed, 0 failed
```

`PASS` lines go to stdout, `FAIL` lines to stderr. The last line holds the totals, and the exit code is 1 when a check fails.

## How it works

The real `Moment` runs from `src/`, loaded by the autoloader in `tests/bootstrap.php`. PHP runs in UTC, as `Runtime::configure()` sets it, except in the check of its timezone.

Two checks do not take their expectation from the class under test. The one through a century starts from Unix times, and lets PHP read what `iso()` has written. The one of the calendar lets PHP read each date, and takes it for one that exists when PHP does not turn it into another.

## Checks

None of the checks is a regression check, because the class was added together with them.

| Check | Covers |
|---|---|
| iso() writes a stored moment with the Z of UTC, and null as null | The form, a leap day, and the first and the last value that a `datetime` column holds |
| iso() keeps the fraction of a second that the column has | One, three and six decimals, a fraction of zero, and the order of two moments in the same second |
| Through a century, PHP reads the same moment from the result as from the column | 1999 to 2100, in steps that change every part of the text |
| Nothing depends on the timezone of PHP | A time that the clocks of New York skip, with PHP there and in Kathmandu |
| iso() refuses a text that no datetime column returns | An empty and a relative text, a Unix time, a date or a time alone, other separators, a timezone, `24:00` and a 60th second, a fraction without digits or with seven, whitespace and a NUL byte around the value, and the zero date; the message, which has the text |
| iso() refuses every date that the calendar does not have, and no other | Each combination of the months 0 to 13 and the days 0 to 32 in 1900, 2000, 2026 and 2028 |

`php tests/run.php` runs every suite in the package.
