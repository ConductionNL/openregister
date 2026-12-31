<?php

/**
 * Minimal bootstrap for the lean entry point (ADR-015, step 2).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Middleware
 * @package  OCA\OpenRegister\Middleware\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Middleware\Support;


/**
 * Decides, from config.php, version.php and the request alone, whether a lean read may boot without
 * `OC::init()` (ADR-015 Rule 2a). Runs before any autoloader, so it uses plain PHP only.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanPreflight {

	/**
	 * System config key (config.php) that lets the lean entry point boot without `OC::init()`.
	 */
	public const SYSTEM_FLAG = 'openregister.lean_boot';

	/**
	 * The Nextcloud major versions whose `OC::init()` LeanBoot mirrors.
	 */
	public const SUPPORTED_MAJORS = [34];

	/**
	 * The last statement of `lib/base.php`, the one LeanBaseCopy leaves out.
	 */
	public const INIT_CALL = 'OC::init();';

	/**
	 * Set in the merged config when a config file could not be read without Nextcloud loaded.
	 */
	public const CONFIG_UNREADABLE = 'openregister.lean_config_unreadable';

	/**
	 * Why the minimal boot cannot serve this request, decided from config.php and the version file alone.
	 *
	 * @param array<string, mixed> $request `config` (the merged system config, config.php and *.config.php),
	 *                                      `ocVersion` (`$OC_Version` from version.php), `host` (the requested
	 *                                      Host, without port), `baseSource` (the source of lib/base.php) and
	 *                                      `query` (the query string).
	 *
	 * @return string|null The reason to use the normal boot, or null when the minimal boot may run.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function reason(array $request): ?string {
		$passed = self::checks(request: $request);
		$failed = array_search(false, $passed, true);
		if ($failed === false) {
			return null;
		}

		return (string)$failed;
	}//end reason()

	/**
	 * Every check's result, keyed by the reason it gives when it fails, in order.
	 *
	 * @param array<string, mixed> $request See {@see self::reason()}.
	 *
	 * @return array<string, bool> Reason to passed.
	 */
	private static function checks(array $request): array {
		$config = ($request['config'] ?? []);

		return [
			'lean_boot off'                   => self::flagOn(request: $request),
			'config needs Nextcloud loaded'   => isset($config[self::CONFIG_UNREADABLE]) === false,
			'not installed or in maintenance' => self::installed(request: $request),
			'unsupported Nextcloud version'   => self::supportedMajor(request: $request),
			'core upgrade pending'            => self::coreCurrent(request: $request),
			'host not literally trusted'      => self::trustedRequest(request: $request),
			'unexpected base.php'             => self::knownBase(request: $request),
			'extend asked'                    => self::noExtend(request: $request),
		];
	}//end checks()

	/**
	 * Whether config.php opts in.
	 *
	 * @param array<string, mixed> $request See {@see self::reason()}.
	 *
	 * @return bool True when `openregister.lean_boot` is true.
	 */
	private static function flagOn(array $request): bool {
		return (($request['config'] ?? [])[self::SYSTEM_FLAG] ?? false) === true;
	}//end flagOn()

	/**
	 * Whether Nextcloud is installed and not in maintenance.
	 *
	 * @param array<string, mixed> $request See {@see self::reason()}.
	 *
	 * @return bool True when installed and serving.
	 */
	private static function installed(array $request): bool {
		$config = ($request['config'] ?? []);
		return ($config['installed'] ?? false) === true && ($config['maintenance'] ?? false) !== true;
	}//end installed()

	/**
	 * Whether this is a Nextcloud major whose `OC::init()` this class mirrors.
	 *
	 * @param array<string, mixed> $request See {@see self::reason()}.
	 *
	 * @return bool True for a supported major.
	 */
	private static function supportedMajor(array $request): bool {
		return in_array((int)(($request['ocVersion'] ?? [])[0] ?? 0), self::SUPPORTED_MAJORS, true);
	}//end supportedMajor()

	/**
	 * Whether no core upgrade is pending: config.php names the version the code has.
	 *
	 * @param array<string, mixed> $request See {@see self::reason()}.
	 *
	 * @return bool True when current.
	 */
	private static function coreCurrent(array $request): bool {
		$installed = (string)(($request['config'] ?? [])['version'] ?? '');
		return version_compare($installed, implode('.', ($request['ocVersion'] ?? [])), '==') === true;
	}//end coreCurrent()

	/**
	 * Whether the requested host is literally trusted.
	 *
	 * @param array<string, mixed> $request See {@see self::reason()}.
	 *
	 * @return bool True when trusted.
	 */
	private static function trustedRequest(array $request): bool {
		return self::trustedHost(config: ($request['config'] ?? []), host: (string)($request['host'] ?? ''));
	}//end trustedRequest()

	/**
	 * Whether lib/base.php has the shape this class can strip.
	 *
	 * @param array<string, mixed> $request See {@see self::reason()}.
	 *
	 * @return bool True for a known shape.
	 */
	private static function knownBase(array $request): bool {
		return self::strippable(source: (string)($request['baseSource'] ?? ''));
	}//end knownBase()

	/**
	 * Whether the read asks for no `_extend`, which can reach a provider of an app the minimal boot does not
	 * register.
	 *
	 * @param array<string, mixed> $request See {@see self::reason()}.
	 *
	 * @return bool True without extend.
	 */
	private static function noExtend(array $request): bool {
		parse_str((string)($request['query'] ?? ''), $parameters);
		return array_key_exists('_extend', $parameters) === false && array_key_exists('extend', $parameters) === false;
	}//end noExtend()

	/**
	 * Whether the host is one of `trusted_domains` written out in full (no wildcard, no pattern), on an
	 * instance that does not rewrite hosts or trust proxies.
	 *
	 * Wildcards and the trusted-proxy rules stay with Nextcloud's own check on the normal boot.
	 *
	 * @param array<string, mixed> $config The system config.
	 * @param string               $host   The requested host, without port.
	 *
	 * @return bool True when the host is literally trusted.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function trustedHost(array $config, string $host): bool {
		if ($host === '' || isset($config['overwritehost']) === true || isset($config['trusted_proxies']) === true) {
			return false;
		}

		$domains = $config['trusted_domains'] ?? [];
		if (is_array($domains) === false) {
			return false;
		}

		return in_array(strtolower($host), array_map(static fn (mixed $domain): string => strtolower((string)$domain), $domains), true);
	}//end trustedHost()

	/**
	 * Whether `lib/base.php` ends in exactly one `OC::init();`, the shape this class knows how to strip.
	 *
	 * @param string $source The source of `lib/base.php`.
	 *
	 * @return bool True when the source can be loaded without running `init()`.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function strippable(string $source): bool {
		return substr_count($source, "\n" . self::INIT_CALL) === 1
			&& str_ends_with(rtrim($source), "\n" . self::INIT_CALL) === true;
	}//end strippable()


	/**
	 * Read the system config the way `OC\Config` does: config.php, then every `*.config.php` beside it.
	 *
	 * A config file that needs Nextcloud's classes (the official image's `apps.config.php` uses
	 * `OC::$SERVERROOT`) cannot be read before boot. `$unreadable` gets a second chance at it (the lean entry
	 * passes {@see LeanServerRoot::read()}); when that returns null too, the result carries
	 * {@see self::CONFIG_UNREADABLE} and the request boots normally.
	 *
	 * @param string        $configDir  The config directory, with a trailing slash.
	 * @param \Closure|null $unreadable Called as `(string $file, array $configSoFar): ?array` for a file that
	 *                                  failed to read; returns its `$CONFIG` or null.
	 *
	 * @return array<string, mixed> The merged config, empty when config.php is missing.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function readConfig(string $configDir, ?\Closure $unreadable=null): array {
		$files = glob($configDir . '*.config.php');
		if (is_array($files) === false) {
			$files = [];
		}

		$merged = [];
		foreach ([$configDir . 'config.php', ...$files] as $file) {
			try {
				$merged = array_merge($merged, self::configFile(file: $file));
			} catch (\Throwable $exception) {
				$merged = array_merge($merged, self::secondChance(unreadable: $unreadable, failed: ['file' => $file, 'config' => $merged]));
			}
		}

		return $merged;
	}//end readConfig()

	/**
	 * The values of a file the plain read failed on, from the caller's reader, else the unreadable mark.
	 *
	 * @param \Closure|null        $unreadable See {@see self::readConfig()}; null when there is no second reader.
	 * @param array<string, mixed> $failed     The file the plain read failed on (`file`) and the config read so far (`config`).
	 *
	 * @psalm-param array{file: string, config: array<string, mixed>} $failed
	 *
	 * @return array<string, mixed> The file's values, or {@see self::CONFIG_UNREADABLE} set to its name.
	 */
	private static function secondChance(?\Closure $unreadable, array $failed): array {
		$file   = $failed['file'];
		$values = null;
		if ($unreadable !== null) {
			try {
				$values = $unreadable($file, $failed['config']);
			} catch (\Throwable $exception) {
				$values = null;
			}
		}

		if (is_array($values) === false) {
			return [self::CONFIG_UNREADABLE => basename($file)];
		}

		return $values;
	}//end secondChance()

	/**
	 * The `$CONFIG` array one config file sets.
	 *
	 * @param string $file The file.
	 *
	 * @return array<string, mixed> Its values, empty when the file is missing or sets none.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function configFile(string $file): array {
		if (is_file($file) === false) {
			return [];
		}

		$values = (static function (string $configFile): mixed {
			include $configFile;
			return (get_defined_vars()['CONFIG'] ?? null);
		})($file);
		if (is_array($values) === false) {
			return [];
		}

		return $values;
	}//end configFile()
}//end class
