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

namespace CitOmni\Kernel\Util;


/**
 * Moment: Util that writes a stored moment for a program.
 *
 * A datetime column returns a moment in UTC without saying so, and whoever reads it outside the
 * database cannot know that. Moment writes it in a form that does say so, the same one for the JSON
 * of every package and app. What a person reads or types is in the local time of the app, which
 * belongs to the templates and LocalTime.
 *
 * Rules:
 * - Pure: Every result depends only on the arguments, never on PHP's timezone.
 */
final class Moment {

	/** Pattern of a value of a datetime column: Groups 1, 2 and 3 are the year, the month and the day. */
	private const string COLUMN_PATTERN = '/^(\d{4})-(\d{2})-(\d{2}) (?:[01]\d|2[0-3]):[0-5]\d:[0-5]\d(?:\.\d{1,6})?$/D';


	/**
	 * Write a stored moment in ISO 8601, with the Z that stands for UTC.
	 *
	 * Notes:
	 * - The value of a _local column has the same form, but is a local time and no moment. Never pass
	 *   one, because the Z would be false.
	 *
	 * Typical usage:
	 *   $answer['published_at'] = Moment::iso($article['published_at']);
	 *
	 * @param  string|null  $stored  Moment in UTC, as a datetime column returns it, also with fractions of a second.
	 * @return string|null  Such as 2026-12-24T07:00:00Z, with the fraction that the column has; null for null.
	 * @throws \InvalidArgumentException  When $stored is anything else, such as an empty text, a date alone or 30 February.
	 */
	public static function iso(?string $stored): ?string {
		if ($stored === null) {
			return null;
		}

		if (\preg_match(self::COLUMN_PATTERN, $stored, $date) !== 1 || !\checkdate((int)$date[2], (int)$date[3], (int)$date[1])) {
			throw new \InvalidArgumentException('Not a datetime in UTC, such as 2026-12-24 07:00:00: ' . $stored);
		}

		// Both forms are in UTC, so the text changes and not the time. That also keeps the fraction.
		return \strtr($stored, ' ', 'T') . 'Z';
	}


}
