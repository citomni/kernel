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

namespace CitOmni\Kernel;

/**
 * Runtime: Process-wide PHP settings of an app, the same in every mode.
 *
 * Gives PHP its timezone, its default charset and its ICU locale. They belong to the process and
 * not to an App, so the kernel of each mode must apply them, once it has built its App. Whether a
 * mode needs the intl extension is for that kernel to check, and the local time of the app belongs
 * to LocalTime.
 *
 * Rules:
 * - Let the settings follow from cfg alone, so that applying the same cfg again changes nothing.
 * - Run PHP in UTC, whatever cfg says.
 * - Fail on a value that PHP refuses, and never put another one in its place.
 */
final class Runtime {

	/**
	 * Apply the process-wide PHP settings of an app.
	 *
	 * PHP gets UTC in every app, so that a time without a timezone is the same moment wherever the
	 * code runs. cfg locale.timezone is the zone in which people read and type times. It is only
	 * checked here, so that a wrong name fails at boot and not where the first time is shown.
	 *
	 * Behavior:
	 * - PHP's default timezone becomes UTC, also when the method throws.
	 * - The default charset becomes cfg locale.charset, or UTF-8 without it.
	 * - The ICU locale becomes cfg locale.icu_locale, or en_US without it, when the intl extension
	 *   is loaded. Without the extension, it is left out.
	 *
	 * @param  Cfg  $cfg  Merged cfg of the app.
	 * @return void
	 * @throws \RuntimeException  When cfg locale.timezone is not the name of a timezone, such as Europe/Copenhagen, or PHP refuses the charset or the ICU locale.
	 * @see \CitOmni\Kernel\Support\LocalTime  The times of cfg locale.timezone.
	 */
	public static function configure(Cfg $cfg): void {

		// -- 1. Timezone -------------------------------------------------
		// PHP itself says which names are valid: date_default_timezone_set() refuses an offset and an
		// abbreviation such as CEST. DateTimeZone takes both, and ICU then fails on them. Checked and
		// not cast, because PHP fails or warns when it casts an array, and it is not in UTC yet.
		$timezone = $cfg->locale->timezone ?? 'UTC';
		$isValid = \is_string($timezone) && @\date_default_timezone_set($timezone);
		\date_default_timezone_set('UTC');

		if (!$isValid) {
			throw new \RuntimeException('Invalid timezone: ' . (\is_string($timezone) ? $timezone : \get_debug_type($timezone) . ' in cfg locale.timezone'));
		}

		// -- 2. Default charset ------------------------------------------
		$charset = (string)($cfg->locale->charset ?? 'UTF-8');
		if (!@\ini_set('default_charset', $charset) || \ini_get('default_charset') !== $charset) {
			throw new \RuntimeException('Failed to set default charset to ' . $charset);
		}

		// -- 3. ICU locale -----------------------------------------------
		if (\class_exists(\Locale::class)) {
			$icu = (string)($cfg->locale->icu_locale ?? 'en_US');
			try {
				\Locale::setDefault($icu);
			} catch (\Throwable $e) {
				throw new \RuntimeException('Invalid ICU locale: ' . $icu);
			}
		}
	}


}
