<?php
declare(strict_types=1);
/*
 * This file is part of the CitOmni framework.
 * Low overhead, high performance, ready for anything.
 *
 * For more information, visit https://github.com/citomni
 *
 * Copyright (c) 2012-present Lars Grove Mortensen
 * SPDX-License-Identifier: MIT
 *
 * For full copyright, trademark, and license information,
 * please see the LICENSE file distributed with this source code.
 */

namespace CitOmni\Kernel\Tests\LocalTime;

use CitOmni\Kernel\App;
use CitOmni\Kernel\Mode;
use CitOmni\Kernel\Support\LocalTime;
use CitOmni\Kernel\Tests\Fixtures\RegistryFixture;

/*
 * Isolated suite for LocalTime: the local now and today, a typed time as the moment it means, and
 * a stored moment as the value of a form field, through both changes of the clocks, around
 * midnight and at New Year.
 *
 * The cases run with PHP in UTC, as an app does. Each makes an App of its own, whose config file
 * holds locale.timezone.
 *
 * Usage:
 *   php tests/local-time/run.php
 */

if (\PHP_SAPI !== 'cli') {
	throw new \RuntimeException('CLI only.');
}

// Fail fast on every diagnostic; leave diagnostics silenced with @ to PHP.
\set_error_handler(static function (int $errno, string $errstr, string $errfile, int $errline): bool {
	if ((\error_reporting() & $errno) === 0) {
		return false;
	}
	throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
});

require \dirname(__DIR__) . '/bootstrap.php';

// App reads its vendor baseline from the Registry of the mode package, which the kernel does not
// depend on.
\class_alias(RegistryFixture::class, 'CitOmni\Cli\Boot\Registry');

\define('CITOMNI_APP_PATH', tempDir());
\date_default_timezone_set('UTC');

/** Timezone of most cases. Its clocks go from 02:00 to 03:00 on 29 March 2026, and from 03:00 back to 02:00 on 25 October 2026. */
const ZONE = 'Europe/Copenhagen';


/**
 * Create a LocalTime for an app with a timezone.
 *
 * @param  string|null  $timezone  Value of cfg locale.timezone; null leaves the key out.
 * @return LocalTime
 */
function localTime(?string $timezone = ZONE): LocalTime {
	$config = tempDir();
	\file_put_contents($config . '/citomni_cfg.php', "<?php\nreturn " . \var_export(['locale' => $timezone === null ? ['language' => 'da'] : ['timezone' => $timezone]], true) . ";\n");

	return new LocalTime(new App($config, Mode::CLI));
}


/**
 * Show a moment as a datetime column has it: in UTC.
 *
 * @param  \DateTimeImmutable|null  $moment
 * @return string|null
 */
function column(?\DateTimeImmutable $moment): ?string {
	return $moment?->setTimezone(new \DateTimeZone('UTC'))->format(LocalTime::FORMAT);
}


/**
 * Fail the current case unless two values are the same.
 *
 * @param  mixed  $expected
 * @param  mixed  $actual
 * @param  string  $what  Names what was compared.
 * @return void
 * @throws \CheckFailed  When they differ.
 */
function same(mixed $expected, mixed $actual, string $what): void {
	check($expected === $actual, $what . ': expected ' . \var_export($expected, true) . ', got ' . \var_export($actual, true));
}


// ----------------------------------------------------------------
// The current time
// ----------------------------------------------------------------

test('now() is the current time in the app timezone, and in UTC without one', static function (): void {
	$before = \time();
	$now = localTime()->now();

	check($now->getTimestamp() >= $before && $now->getTimestamp() <= \time(), 'another moment: ' . $now->format('c'));
	same(ZONE, $now->getTimezone()->getName(), 'timezone');
	same('UTC', localTime(null)->now()->getTimezone()->getName(), 'timezone without locale.timezone');
});

test('today() is the local date on both sides of midnight', static function (): void {
	// Whatever the time is, there is a zone where the clock shows 00:mm now, and one an hour
	// further west where it shows 23:mm. Once more when the hour changes meanwhile.
	do {
		$now = \time();
		$hour = (int)\gmdate('G', $now);
		$midnight = $hour < 12 ? -$hour : 24 - $hour;
		$expected = [];
		$today = [];

		foreach ([$midnight - 1, $midnight] as $offset) {
			$expected[] = \gmdate('Y-m-d', $now + $offset * 3600);
			// The names have the opposite sign: Etc/GMT+3 is 3 hours behind UTC.
			$today[] = localTime(\sprintf('Etc/GMT%+d', -$offset))->today();
		}
	} while ((int)\gmdate('G') !== $hour);

	check($expected[0] < $expected[1], 'the case has no midnight between ' . \implode(' and ', $expected));
	same($expected, $today, 'the dates on the two sides');
});

test('nowLocal() is what the clock shows, in the form of a datetime column', static function (): void {
	$zone = new \DateTimeZone(ZONE);
	$before = (new \DateTimeImmutable('now', $zone))->format('Y-m-d H:i:s');
	$now = localTime()->nowLocal();
	$after = (new \DateTimeImmutable('now', $zone))->format('Y-m-d H:i:s');

	check($now === $before || $now === $after, 'got ' . $now . ', not ' . $before);
});


// ----------------------------------------------------------------
// Typed times
// ----------------------------------------------------------------

test('parse() reads the typed forms as local times, in winter and in summer', static function (): void {
	$time = localTime();

	foreach (['2026-12-24 08:00', '2026-12-24T08:00', '2026-12-24 08:00:00', " 2026-12-24T08:00:00\n"] as $input) {
		same('2026-12-24 07:00:00', column($time->parse($input)), \var_export($input, true));
	}

	same('2026-07-01 06:00:15', column($time->parse('2026-07-01T08:00:15')), 'in summer');
	same('2026-07-01 08:00 CEST ' . ZONE, $time->parse('2026-07-01T08:00')?->format('Y-m-d H:i T e'), 'the timezone of the moment');
	same('2026-07-01 08:00:00', column(localTime(null)->parse('2026-07-01T08:00')), 'without locale.timezone');
});

test('parse() refuses other forms, and dates and times that do not exist', static function (): void {
	$time = localTime();

	foreach ([
		'', 'now', 'tomorrow 08:00', '2026-12-24', '08:00', '24-12-2026 08:00', '2026-12-24  08:00', '2026-12-24 8:00',
		'2026-12-24 08:00 tomorrow', '2026-12-24T08:00Z', '2026-12-24T08:00+01:00', '2026-12-24 08:00:00.5',
		'2026-02-30 08:00', '2026-13-01 08:00', '2026-12-24 24:00', '2026-12-24 08:60', '2026-12-24 08:00:60',
	] as $input) {
		same(null, $time->parse($input), \var_export($input, true));
	}
});

test('parse() takes the first of the two moments when the clocks go back', static function (): void {
	$time = localTime();

	// Summer time ends at 01:00 UTC, so the clock shows 02:00 to 02:59 from 00:00 and again from 01:00.
	foreach ([
		'2026-10-25 01:59:59' => '2026-10-24 23:59:59',
		'2026-10-25 02:00:00' => '2026-10-25 00:00:00',
		'2026-10-25 02:30:00' => '2026-10-25 00:30:00',
		'2026-10-25 02:59:59' => '2026-10-25 00:59:59',
		'2026-10-25 03:00:00' => '2026-10-25 02:00:00',
	] as $input => $expected) {
		same($expected, column($time->parse($input)), $input);
	}
});

test('parse() refuses a time that the clocks skip when they go forward, and nothing beside it', static function (): void {
	$time = localTime();

	foreach ([
		'2026-03-29 01:59:59' => '2026-03-29 00:59:59',
		'2026-03-29 02:00:00' => null,
		'2026-03-29 02:30:00' => null,
		'2026-03-29 02:59:59' => null,
		'2026-03-29 03:00:00' => '2026-03-29 01:00:00',
	] as $input => $expected) {
		same($expected, column($time->parse($input)), $input);
	}
});

test('parse() and toInput() agree on the day around midnight and at New Year', static function (): void {
	$time = localTime();

	// For one hour of the winter and two of the summer, UTC is still on the day before.
	foreach ([
		'2026-12-31T23:59' => '2026-12-31 22:59:00',
		'2027-01-01T00:00' => '2026-12-31 23:00:00',
		'2027-01-01T00:59' => '2026-12-31 23:59:00',
		'2027-01-01T01:00' => '2027-01-01 00:00:00',
		'2026-06-30T23:59' => '2026-06-30 21:59:00',
		'2026-07-01T00:00' => '2026-06-30 22:00:00',
		'2026-07-01T01:59' => '2026-06-30 23:59:00',
	] as $input => $stored) {
		same($stored, column($time->parse($input)), 'parse() of ' . $input);
		same($input, $time->toInput($stored), 'toInput() of ' . $stored);
	}
});


// ----------------------------------------------------------------
// Form fields
// ----------------------------------------------------------------

test('toInput() shows a stored moment in local time to the minute, and nothing for null', static function (): void {
	$time = localTime();

	same('2026-12-24T08:00', $time->toInput('2026-12-24 07:00:59'), 'in winter');
	same('2026-07-01T08:00', $time->toInput('2026-07-01 06:00:00'), 'in summer');
	same('2026-07-01T08:00', $time->toInput('2026-07-01 06:00:00.123456'), 'with fractions of a second');
	same(['2026-10-25T02:30', '2026-10-25T02:30'], [$time->toInput('2026-10-25 00:30:00'), $time->toInput('2026-10-25 01:30:00')], 'the two moments of one local time');
	same('', $time->toInput(null), 'null');
});

test('A field that comes back as it was shown keeps the stored moment', static function (): void {
	$time = localTime();

	foreach ([
		'with its seconds'                          => '2026-12-24 07:00:59',
		'the first of two moments'                  => '2026-10-25 00:30:15',
		'the second of two moments'                 => '2026-10-25 01:30:15',
		'the last second before the clocks go back' => '2026-10-25 00:59:59',
		'the first second after they have'          => '2026-10-25 01:00:00',
	] as $what => $stored) {
		same($stored, column($time->parse($time->toInput($stored), $stored)), $what);
	}

	same('2026-12-24 07:00:59.123456', $time->parse('2026-12-24T08:00', '2026-12-24 07:00:59.123456')?->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u'), 'with fractions of a second');
	same(ZONE, $time->parse('2026-12-24T08:00', '2026-12-24 07:00:59')?->getTimezone()->getName(), 'the timezone of the moment');
});

test('A field that comes back changed is read as typed', static function (): void {
	$time = localTime();

	same('2026-12-24 07:01:00', column($time->parse('2026-12-24T08:01', '2026-12-24 07:00:59')), 'a minute later');
	same('2026-10-25 00:31:00', column($time->parse('2026-10-25T02:31', '2026-10-25 01:30:00')), 'another time that comes twice');
	same([null, null], [$time->parse('', '2026-12-24 07:00:59'), $time->parse('2026-03-29T02:30', '2026-12-24 07:00:59')], 'an emptied field and a skipped time');
	same('2026-12-24 07:00:00', column($time->parse('2026-12-24T08:00')), 'without a stored moment');
});

test('toInput() and parse() refuse a stored value that is no datetime', static function (): void {
	$time = localTime();

	foreach (['', 'not a time', '2026-12-24', '2026-12-24T07:00:00Z', '2026-12-24 07:00', '2026-02-30 07:00:00', '0000-00-00 00:00:00'] as $stored) {
		expectThrows(\InvalidArgumentException::class, static fn() => $time->toInput($stored), 'toInput() of ' . \var_export($stored, true));
		expectThrows(\InvalidArgumentException::class, static fn() => $time->parse('2026-12-24T08:00', $stored), 'parse() with ' . \var_export($stored, true));
	}
});


// ----------------------------------------------------------------
// Every timezone
// ----------------------------------------------------------------

test('Through a year of any timezone, a typed time is the first moment that shows it, and a field keeps its moment', static function (): void {
	// Besides the usual hour of summer time: half an hour of it, a change at midnight, an offset of
	// quarters of an hour, and a zone that skipped a whole day. Every 15 minutes, because of that offset.
	foreach ([ZONE => 2026, 'America/New_York' => 2026, 'Australia/Lord_Howe' => 2026, 'America/Santiago' => 2026, 'Asia/Kathmandu' => 2026, 'Pacific/Apia' => 2011] as $name => $year) {
		$time = localTime($name);
		$zone = new \DateTimeZone($name);
		$first = [];

		for ($moment = \gmmktime(0, 0, 0, 1, 1, $year), $end = \gmmktime(0, 0, 0, 1, 1, $year + 1); $moment < $end; $moment += 900) {
			$stored = \gmdate('Y-m-d H:i:s', $moment);
			$shown = (new \DateTimeImmutable('@' . $moment))->setTimezone($zone)->format('Y-m-d\TH:i');
			$first[$shown] ??= $stored;

			if ($time->toInput($stored) !== $shown || column($time->parse($shown, $stored)) !== $stored || column($time->parse($shown)) !== $first[$shown]) {
				check(false, $name . ', ' . $stored . ' UTC: shown as ' . $time->toInput($stored) . ', kept as ' . column($time->parse($shown, $stored)) . ', typed as ' . column($time->parse($shown)));
			}
		}

		// What no moment showed is what the clocks skipped.
		for ($clock = \gmmktime(0, 0, 0, 1, 2, $year), $end = \gmmktime(0, 0, 0, 12, 30, $year); $clock < $end; $clock += 900) {
			$typed = \gmdate('Y-m-d\TH:i', $clock);
			same(isset($first[$typed]), $time->parse($typed) !== null, $name . ', whether ' . $typed . ' exists');
		}
	}
});

test('Nothing depends on the timezone of PHP', static function (): void {
	$time = localTime();

	try {
		foreach (['Asia/Kathmandu', 'America/New_York', ZONE] as $name) {
			\date_default_timezone_set($name);

			same('2026-10-25 00:30:00', column($time->parse('2026-10-25 02:30')), 'parse() with PHP in ' . $name);
			same('2026-07-01T08:00', $time->toInput('2026-07-01 06:00:00'), 'toInput() with PHP in ' . $name);
			same(ZONE, $time->now()->getTimezone()->getName(), 'now() with PHP in ' . $name);
		}
	} finally {
		\date_default_timezone_set('UTC');
	}
});

done();
