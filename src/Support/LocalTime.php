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

namespace CitOmni\Kernel\Support;

use CitOmni\Kernel\App;


/**
 * LocalTime: Support class for the local time of the app: now, today, typed times and form fields.
 *
 * An app computes and stores moments in UTC, but people read and type times in the zone of cfg
 * locale.timezone, and their day begins at its midnight. This class goes between the two, so that
 * every adapter reads a typed time in the same way. Showing a time belongs to the templates, and
 * converting a moment to UTC before it is stored to the Repositories.
 *
 * Rules:
 * - Never take PHP's timezone for that of the app.
 * - Return a moment as \DateTimeImmutable in the app's timezone. Return what is no moment, such as
 *   a date, as a string, so that no caller can convert it.
 * - Never leave it to PHP which of two moments a local time means: Its functions disagree.
 */
final class LocalTime {

	/** Format of a datetime column. */
	public const string FORMAT = 'Y-m-d H:i:s';

	/** Format of the value of an input type="datetime-local", to the minute. */
	public const string INPUT_FORMAT = 'Y-m-d\TH:i';

	/** Pattern of a typed time: Group 1 is the date, group 2 the time to the minute and group 3 the seconds with their colon. */
	private const string TYPED_PATTERN = '/^(\d{4}-\d{2}-\d{2})[ T](\d{2}:\d{2})(:\d{2})?$/D';

	/** Seconds from a local time to where the offset before or after a change of the clocks is read; more than any offset from UTC. */
	private const int OFFSET_DISTANCE = 86_400;

	/** Timezone of cfg locale.timezone, or UTC without it. */
	private readonly \DateTimeZone $zone;


	/**
	 * Read the app's timezone.
	 *
	 * @param  App  $app  App whose cfg may hold locale.timezone.
	 * @throws \DateInvalidTimeZoneException  When cfg locale.timezone is not a valid timezone.
	 */
	public function __construct(App $app) {
		$this->zone = new \DateTimeZone((string)($app->cfg->locale->timezone ?? 'UTC'));
	}


	// ----------------------------------------------------------------
	// The current time
	// ----------------------------------------------------------------

	/**
	 * Return the current time in the app's timezone.
	 *
	 * Notes:
	 * - modify() moves the reading of the clocks, which is right for the same time tomorrow and wrong
	 *   for a duration: When the clocks change, half an hour can become one and a half. Add a duration
	 *   to a time in UTC.
	 *
	 * @return \DateTimeImmutable
	 */
	public function now(): \DateTimeImmutable {
		return new \DateTimeImmutable('now', $this->zone);
	}


	/**
	 * Return the date of today in the app's timezone.
	 *
	 * In most timezones, the date in UTC, as \date('Y-m-d') gives it, is another one for some hours
	 * of every day.
	 *
	 * Typical usage:
	 *   $overdue = $task['due_date'] < (new LocalTime($this->app))->today();
	 *
	 * @return string  Y-m-d, as in a date column.
	 */
	public function today(): string {
		return $this->now()->format('Y-m-d');
	}


	/**
	 * Return the current time as a value to compare a _local column with.
	 *
	 * Such a column holds a local time as it was typed, so NOW(), which is in UTC, is wrong there.
	 *
	 * Typical usage:
	 *   $events = (new EventRepository($this->app))->listUpcoming((new LocalTime($this->app))->nowLocal());
	 *
	 * @return string  FORMAT, in the app's timezone.
	 */
	public function nowLocal(): string {
		return $this->now()->format(self::FORMAT);
	}


	// ----------------------------------------------------------------
	// Typed times and form fields
	// ----------------------------------------------------------------

	/**
	 * Read a date and time that a person typed as the moment it means.
	 *
	 * Behavior:
	 * - Accepts YYYY-MM-DD HH:MM, also with a T for the space, as an input type="datetime-local"
	 *   posts it, and with seconds. Surrounding whitespace is ignored.
	 * - Returns null for any other text, an empty one too, for a date or a time of day that does not
	 *   exist, and for a local time that the clocks skip when they go forward.
	 * - A local time that comes twice, because the clocks go back, is the first of the two moments.
	 * - With $stored, a text that is exactly what toInput() gives for it returns the stored moment:
	 *   with its seconds, and also when it is the second of two. A form that is saved without a
	 *   change therefore moves no time.
	 *
	 * Typical usage:
	 *   $publishAt = (new LocalTime($this->app))->parse($input['publish_at'], $news['publish_at']);
	 *
	 * @param  string  $input  Date and time in the app's timezone, as typed.
	 * @param  string|null  $stored  Moment that the form showed in the field, in UTC as a datetime column returns it; null when it showed none.
	 * @return \DateTimeImmutable|null  The moment, in the app's timezone.
	 * @throws \InvalidArgumentException  When $stored is no datetime.
	 */
	public function parse(string $input, ?string $stored = null): ?\DateTimeImmutable {
		$input = \trim($input);

		if ($stored !== null && $input === $this->toInput($stored)) {
			return $this->fromColumn($stored);
		}

		if (\preg_match(self::TYPED_PATTERN, $input, $parts) !== 1) {
			return null;
		}

		// Read as UTC, which skips and repeats no hour, the time only says what the clock shows.
		$clock = self::read(self::FORMAT, $parts[1] . ' ' . $parts[2] . ($parts[3] ?? ':00'));

		return $clock === null ? null : $this->moment($clock->getTimestamp());
	}


	/**
	 * Return a stored moment as the value of an input type="datetime-local".
	 *
	 * Notes:
	 * - The value does not show the seconds, nor which of two moments it is when the clocks have
	 *   gone back. Give parse() the stored moment too when the form comes back.
	 *
	 * Typical usage:
	 *   $value = (new LocalTime($this->app))->toInput($news['publish_at']);
	 *
	 * @param  string|null  $stored  Moment in UTC, as a datetime column returns it.
	 * @return string  INPUT_FORMAT, in the app's timezone; '' for null.
	 * @throws \InvalidArgumentException  When $stored is no datetime.
	 */
	public function toInput(?string $stored): string {
		return $stored === null ? '' : $this->fromColumn($stored)->format(self::INPUT_FORMAT);
	}


	// ----------------------------------------------------------------
	// Internals
	// ----------------------------------------------------------------

	/**
	 * Find the first moment at which the clocks of the app's timezone show a time.
	 *
	 * @param  int  $clock  The time on the clocks, as the Unix timestamp that it would have in UTC.
	 * @return \DateTimeImmutable|null  The moment, in the app's timezone; null when the clocks skip the time.
	 */
	private function moment(int $clock): ?\DateTimeImmutable {
		// The offset from before a change of the clocks goes first, because it gives the first of
		// two moments. An offset counts only when the moment that it gives has it.
		foreach ([-self::OFFSET_DISTANCE, self::OFFSET_DISTANCE] as $distance) {
			$offset = $this->zone->getOffset(new \DateTimeImmutable('@' . ($clock + $distance)));
			$moment = (new \DateTimeImmutable('@' . ($clock - $offset)))->setTimezone($this->zone);

			if ($moment->getOffset() === $offset) {
				return $moment;
			}
		}

		return null;
	}


	/**
	 * Read a stored moment.
	 *
	 * @param  string  $stored  Moment in UTC, as a datetime column returns it, also with fractions of a second.
	 * @return \DateTimeImmutable  The moment, in the app's timezone.
	 * @throws \InvalidArgumentException  When it is no datetime.
	 */
	private function fromColumn(string $stored): \DateTimeImmutable {
		$moment = self::read(\str_contains($stored, '.') ? self::FORMAT . '.u' : self::FORMAT, $stored);

		if ($moment === null) {
			throw new \InvalidArgumentException('Not a datetime in UTC, such as 2026-12-24 07:00:00: ' . $stored);
		}

		return $moment->setTimezone($this->zone);
	}


	/**
	 * Read a date and time in UTC.
	 *
	 * @param  string  $format  Format for \DateTimeImmutable::createFromFormat().
	 * @param  string  $text
	 * @return \DateTimeImmutable|null  Null when the text has another format, or its date or time does not exist.
	 */
	private static function read(string $format, string $text): ?\DateTimeImmutable {
		$time = \DateTimeImmutable::createFromFormat('!' . $format, $text, new \DateTimeZone('UTC'));

		// PHP makes 2 March of 30 February, and only warns about it.
		return $time === false || \DateTimeImmutable::getLastErrors() !== false ? null : $time;
	}


}
