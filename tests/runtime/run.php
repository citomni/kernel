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

namespace CitOmni\Kernel\Tests\Runtime;

use CitOmni\Kernel\App;
use CitOmni\Kernel\Mode;
use CitOmni\Kernel\Runtime;
use CitOmni\Kernel\Support\AppInfo;
use CitOmni\Kernel\Tests\Fixtures\RegistryFixture;

/*
 * Isolated suite for Runtime::configure(), the process-wide PHP settings of an app, and for what
 * AppInfo tells about the timezones.
 *
 * Each case makes an App of its own, whose config file holds the locale node. PHP starts a case in
 * another timezone than UTC, as php.ini may say.
 *
 * Usage:
 *   php tests/runtime/run.php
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

// App reads its vendor baselines from the mode packages' Registry classes.
// The kernel depends on neither package, so both names point at one fixture.
\class_alias(RegistryFixture::class, 'CitOmni\Http\Boot\Registry');
\class_alias(RegistryFixture::class, 'CitOmni\Cli\Boot\Registry');

\define('CITOMNI_APP_PATH', tempDir());


/**
 * Create an App and put PHP in a timezone that is not UTC.
 *
 * @param  array<string,mixed>  $locale  Cfg node locale.
 * @param  Mode  $mode
 * @return App
 */
function app(array $locale, Mode $mode = Mode::CLI): App {
	\date_default_timezone_set('Asia/Kathmandu');
	$config = tempDir();
	\file_put_contents($config . '/citomni_cfg.php', "<?php\nreturn " . \var_export(['locale' => $locale], true) . ";\n");

	return new App($config, $mode);
}


// ----------------------------------------------------------------
// Runtime
// ----------------------------------------------------------------

test('PHP runs in UTC in both modes, whatever cfg locale.timezone is', static function (): void {
	foreach (Mode::cases() as $mode) {
		foreach ([['timezone' => 'Europe/Copenhagen'], ['timezone' => 'UTC'], ['timezone' => null], ['language' => 'da']] as $locale) {
			Runtime::configure(app($locale, $mode)->cfg);
			check(\date_default_timezone_get() === 'UTC', $mode->value . ' with ' . \json_encode($locale) . ': PHP is in ' . \date_default_timezone_get());
		}
	}
});

test('A cfg locale.timezone that names no timezone fails, and leaves PHP in UTC', static function (): void {
	foreach (['Mars/Olympus_Mons', 'CEST', '+02:00', ''] as $timezone) {
		$e = expectThrows(\RuntimeException::class, static fn() => Runtime::configure(app(['timezone' => $timezone])->cfg), \var_export($timezone, true));
		check($e->getMessage() === 'Invalid timezone: ' . $timezone, 'message: ' . $e->getMessage());
		check(\date_default_timezone_get() === 'UTC', \var_export($timezone, true) . ': PHP is in ' . \date_default_timezone_get());
	}
});

test('A cfg locale.timezone that is no text fails in the same way', static function (): void {
	// App makes a Cfg node of an associative array, and leaves a list as it is.
	foreach ([['name' => 'Europe/Copenhagen'], ['Europe/Copenhagen'], false, 1] as $timezone) {
		$what = \json_encode($timezone);
		$e = expectThrows(\RuntimeException::class, static fn() => Runtime::configure(app(['timezone' => $timezone])->cfg), $what);
		check(\preg_match('/^Invalid timezone: \S+ in cfg locale\.timezone$/', $e->getMessage()) === 1, $what . ': message: ' . $e->getMessage());
		check(\date_default_timezone_get() === 'UTC', $what . ': PHP is in ' . \date_default_timezone_get());
	}
});

test('The default charset follows cfg, and is UTF-8 without it', static function (): void {
	Runtime::configure(app(['charset' => 'ISO-8859-1'])->cfg);
	check(\ini_get('default_charset') === 'ISO-8859-1', 'with cfg: ' . \ini_get('default_charset'));

	Runtime::configure(app(['language' => 'da'])->cfg);
	check(\ini_get('default_charset') === 'UTF-8', 'without cfg: ' . \ini_get('default_charset'));
});

test('The ICU locale follows cfg, and is en_US without it', static function (): void {
	requires(\class_exists(\Locale::class), 'PHP has no intl extension');

	Runtime::configure(app(['icu_locale' => 'da_DK'])->cfg);
	check(\Locale::getDefault() === 'da_DK', 'with cfg: ' . \Locale::getDefault());

	Runtime::configure(app(['language' => 'da'])->cfg);
	check(\Locale::getDefault() === 'en_US', 'without cfg: ' . \Locale::getDefault());
});


// ----------------------------------------------------------------
// AppInfo
// ----------------------------------------------------------------

test('AppInfo tells the timezone of PHP and that of the app, and one moment in both', static function (): void {
	$app = app(['timezone' => 'Europe/Copenhagen']);

	// Before boot: The timezone is the one that PHP has, and not the one that it should have.
	$runtime = (new AppInfo($app))->snapshot()['runtime'];
	check([$runtime['timezone'], $runtime['timezone_local']] === ['Asia/Kathmandu', 'Europe/Copenhagen'], 'before boot: ' . $runtime['timezone'] . ' and ' . $runtime['timezone_local']);

	Runtime::configure($app->cfg);
	$runtime = (new AppInfo($app))->snapshot()['runtime'];
	check([$runtime['timezone'], $runtime['timezone_local']] === ['UTC', 'Europe/Copenhagen'], 'after boot: ' . $runtime['timezone'] . ' and ' . $runtime['timezone_local']);

	$local = new \DateTimeImmutable($runtime['datetime_local']);
	check($local == new \DateTimeImmutable($runtime['datetime_utc']), 'two moments: ' . $runtime['datetime_local'] . ' and ' . $runtime['datetime_utc']);
	check($local->getOffset() === (new \DateTimeZone('Europe/Copenhagen'))->getOffset($local), 'not the local time: ' . $runtime['datetime_local']);
	check(\str_ends_with($runtime['datetime_utc'], '+00:00'), 'not in UTC: ' . $runtime['datetime_utc']);

	$runtime = (new AppInfo(app(['language' => 'da'])))->snapshot()['runtime'];
	check($runtime['timezone_local'] === 'UTC', 'without cfg locale.timezone: ' . $runtime['timezone_local']);
});

done();
