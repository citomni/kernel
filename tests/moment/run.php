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

namespace CitOmni\Kernel\Tests\Moment;

use CitOmni\Kernel\Util\Moment;

/*
 * Isolated suite for Moment: what it makes of the value of a datetime column, with and without
 * fractions of a second, and which texts it refuses.
 *
 * Usage:
 *   php tests/moment/run.php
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

\date_default_timezone_set('UTC');


/**
 * Check what iso() writes for each value of a column.
 *
 * @param  array<string,string>  $cases  The expected texts by the value of the column.
 * @return void
 * @throws \CheckFailed  When it writes another text.
 */
function writes(array $cases): void {
	foreach ($cases as $stored => $expected) {
		check(Moment::iso($stored) === $expected, $stored . ' became ' . Moment::iso($stored) . ' and not ' . $expected);
	}
}


/**
 * Tell whether iso() takes a text for the value of a datetime column.
 *
 * @param  string  $text
 * @return bool
 * @throws \Throwable  When it refuses the text with another exception than an \InvalidArgumentException that names it.
 */
function accepts(string $text): bool {
	try {
		Moment::iso($text);

		return true;
	} catch (\InvalidArgumentException $e) {
		check(\str_ends_with($e->getMessage(), ': ' . $text), 'the message does not name the text: ' . $e->getMessage());

		return false;
	}
}


// ----------------------------------------------------------------
// What it writes
// ----------------------------------------------------------------

test('iso() writes a stored moment with the Z of UTC, and null as null', static function (): void {
	writes([
		'2026-12-24 07:00:00' => '2026-12-24T07:00:00Z',
		'2028-02-29 23:59:59' => '2028-02-29T23:59:59Z',
		'1000-01-01 00:00:00' => '1000-01-01T00:00:00Z',
		'9999-12-31 23:59:59' => '9999-12-31T23:59:59Z',
	]);
	check(Moment::iso(null) === null, 'null became a time');
});

test('iso() keeps the fraction of a second that the column has', static function (): void {
	writes([
		'2026-12-24 07:00:00.5'      => '2026-12-24T07:00:00.5Z',
		'2026-12-24 07:00:00.123'    => '2026-12-24T07:00:00.123Z',
		'2026-12-24 07:00:00.123456' => '2026-12-24T07:00:00.123456Z',
		'2026-12-24 07:00:00.000000' => '2026-12-24T07:00:00.000000Z',
	]);
	check(Moment::iso('2026-12-24 07:00:00.000009') < Moment::iso('2026-12-24 07:00:00.000010'), 'two moments in one second lost their order');
});

test('Through a century, PHP reads the same moment from the result as from the column', static function (): void {
	$end = \gmmktime(0, 0, 0, 1, 1, 2101);

	// A step of a day, an hour, a minute and a second changes every part of the text.
	for ($time = \gmmktime(0, 0, 0, 1, 1, 1999); $time < $end; $time += 90_061) {
		$stored = \gmdate('Y-m-d H:i:s', $time);
		$read = new \DateTimeImmutable((string)Moment::iso($stored));
		check($read->getTimestamp() === $time && $read->getTimezone()->getName() === 'Z', $stored . ' is read as ' . $read->format('c'));
	}
});

test('Nothing depends on the timezone of PHP', static function (): void {
	try {
		// The clocks in New York skip this hour on this day.
		foreach (['America/New_York', 'Asia/Kathmandu'] as $zone) {
			\date_default_timezone_set($zone);
			writes(['2026-03-08 02:30:00' => '2026-03-08T02:30:00Z']);
		}
	} finally {
		\date_default_timezone_set('UTC');
	}
});


// ----------------------------------------------------------------
// What it refuses
// ----------------------------------------------------------------

test('iso() refuses a text that no datetime column returns', static function (): void {
	check(accepts('2026-12-24 07:00:00'), 'the text that the others differ from is refused');

	foreach ([
		'', ' ', 'now', 'tomorrow 07:00', '1798095600',
		'2026-12-24', '07:00:00', '2026-12-24 07:00', '2026-1-2 7:00:00',
		'2026-12-24T07:00:00', '2026-12-24T07:00:00Z', '2026-12-24 07:00:00Z', '2026-12-24 07:00:00 UTC', '2026-12-24 07:00:00+01:00',
		'2026-12-24 24:00:00', '2026-12-24 07:60:00', '2026-12-31 23:59:60',
		'2026-12-24 07:00:00.', '2026-12-24 07:00:00.1234567', '2026-12-24 07:00:00,5',
		' 2026-12-24 07:00:00', "2026-12-24 07:00:00\n", "2026-12-24 07:00:00\0", "2026-12-24\t07:00:00",
		'0000-00-00 00:00:00', '0000-00-00 00:00:00.000000',
	] as $text) {
		check(!accepts($text), \json_encode($text) . ' is accepted');
	}
});

test('iso() refuses every date that the calendar does not have, and no other', static function (): void {
	foreach ([1900, 2000, 2026, 2028] as $year) {
		for ($month = 0; $month <= 13; ++$month) {
			for ($day = 0; $day <= 32; ++$day) {
				$date = \sprintf('%04d-%02d-%02d', $year, $month, $day);
				// PHP makes another date of one that does not exist, such as 2 March of 30 February.
				$exists = \DateTimeImmutable::createFromFormat('!Y-m-d', $date) ?: null;
				check(accepts($date . ' 07:00:00') === ($exists?->format('Y-m-d') === $date), $date . ' is taken for ' . ($exists?->format('Y-m-d') ?? 'no date'));
			}
		}
	}
});

done();
