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

use Closure;

/**
 * Boots Nextcloud for one lean objects read without `OC::init()`.
 *
 * `OC::init()` registers every enabled app, starts a PHP session, runs the server checks and sets up hooks a
 * stateless consumer read never uses. This class loads Nextcloud's `OC` class without running `init()` (from a
 * copy of `lib/base.php` without its last line), then runs only: PHP settings, the autoloaders, the server
 * container, the error handlers, the registration of core, OpenRegister and the authentication apps, an
 * in-memory session, and the user and group backends. What it skips and why is in ADR-015.
 *
 * Everything that cannot be decided before the boot is checked after it; when one of those checks fails,
 * {@see self::completeAndHandle()} runs the rest of `OC::init()` and hands the request to
 * `OC::handleRequest()`, the normal stack. This file runs before any autoloader, so it uses plain PHP only
 * until {@see self::boot()} has loaded Nextcloud.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanBoot {

	/**
	 * System config key (config.php) that lets the lean entry point boot without `OC::init()`.
	 */
	public const SYSTEM_FLAG = 'openregister.lean_boot';

	/**
	 * The Nextcloud major versions whose `OC::init()` this class mirrors.
	 */
	public const SUPPORTED_MAJORS = [34];

	/**
	 * The last statement of `lib/base.php`, the one this class leaves out.
	 */
	private const INIT_CALL = 'OC::init();';

	/**
	 * App ids this class registered with the bootstrap coordinator.
	 *
	 * @var list<string>
	 */
	private static array $registered = [];

	/**
	 * Why the minimal boot cannot serve this request, decided from config.php and the version file alone.
	 *
	 * @param array<string, mixed> $config     The merged system config (config.php and *.config.php).
	 * @param array<int, int>      $ocVersion  `$OC_Version` from `version.php`.
	 * @param string               $host       The Host the client asked for, without port.
	 * @param string               $baseSource The source of `lib/base.php`.
	 *
	 * @return string|null The reason to use the normal boot, or null when the minimal boot may run.
	 */
	public static function preflight(array $config, array $ocVersion, string $host, string $baseSource): ?string {
		if (($config[self::SYSTEM_FLAG] ?? false) !== true) {
			return 'flag off';
		}

		if (($config['installed'] ?? false) !== true || ($config['maintenance'] ?? false) === true) {
			return 'not installed or in maintenance';
		}

		if (in_array((int)($ocVersion[0] ?? 0), self::SUPPORTED_MAJORS, true) === false) {
			return 'unsupported Nextcloud version';
		}

		// A pending core upgrade: config.php still names the old version.
		if (version_compare((string)($config['version'] ?? ''), implode('.', $ocVersion), '!=') === true) {
			return 'core upgrade pending';
		}

		if (self::trustedHost(config: $config, host: $host) === false) {
			return 'host not literally trusted';
		}

		if (self::strippable(source: $baseSource) === false) {
			return 'unexpected base.php';
		}

		return null;
	}//end preflight()

	/**
	 * Whether the host is one of `trusted_domains` written out in full (no wildcard, no pattern).
	 *
	 * Wildcards and the trusted-proxy rules stay with Nextcloud's own check on the normal boot.
	 *
	 * @param array<string, mixed> $config The system config.
	 * @param string               $host   The requested host, without port.
	 *
	 * @return bool True when the host is literally trusted.
	 */
	public static function trustedHost(array $config, string $host): bool {
		if ($host === '' || isset($config['overwritehost']) === true || isset($config['trusted_proxies']) === true) {
			return false;
		}

		$domains = $config['trusted_domains'] ?? [];
		if (is_array($domains) === false) {
			return false;
		}

		foreach ($domains as $domain) {
			if (is_string($domain) === true && strtolower($domain) === strtolower($host)) {
				return true;
			}
		}

		return false;
	}//end trustedHost()

	/**
	 * Whether `lib/base.php` ends in exactly one `OC::init();`, the shape this class knows how to strip.
	 *
	 * @param string $source The source of `lib/base.php`.
	 *
	 * @return bool True when the source can be loaded without running `init()`.
	 */
	public static function strippable(string $source): bool {
		return substr_count($source, "\n" . self::INIT_CALL) === 1
			&& str_ends_with(rtrim($source), "\n" . self::INIT_CALL) === true;
	}//end strippable()

	/**
	 * The source of `lib/base.php` without its last `OC::init();`.
	 *
	 * @param string $source The source of `lib/base.php`, {@see self::strippable()}.
	 *
	 * @return string The source that declares `OC` and runs nothing.
	 */
	public static function strip(string $source): string {
		$trimmed = rtrim($source);
		return substr($trimmed, 0, (strlen($trimmed) - strlen(self::INIT_CALL))) . "\n";
	}//end strip()

	/**
	 * Read the system config the way `OC\Config` does: config.php, then every `*.config.php` beside it.
	 *
	 * @param string $configDir The config directory, with a trailing slash.
	 *
	 * @return array<string, mixed> The merged config, empty when config.php is missing.
	 */
	public static function readConfig(string $configDir): array {
		$merged = [];
		$files  = glob($configDir . '*.config.php');
		if (is_array($files) === false) {
			$files = [];
		}

		array_unshift($files, $configDir . 'config.php');
		foreach ($files as $file) {
			if (is_file($file) === false) {
				continue;
			}

			$CONFIG = [];
			include $file;
			if (is_array($CONFIG) === true) {
				$merged = array_merge($merged, $CONFIG);
			}
		}

		return $merged;
	}//end readConfig()

	/**
	 * Load the `OC` class from a stripped copy of `lib/base.php`, cached in the data directory.
	 *
	 * @param string               $root   The Nextcloud root.
	 * @param array<string, mixed> $config The system config.
	 * @param string               $source The source of `lib/base.php`.
	 *
	 * @return void
	 */
	public static function loadOcClass(string $root, array $config, string $source): void {
		$dataDir = rtrim((string)($config['datadirectory'] ?? ($root . '/data')), '/');
		$dir     = $dataDir . '/openregister_lean';
		$file    = $dir . '/base-' . sha1($root . "\0" . $source) . '.php';
		if (is_file($file) === false) {
			$stripped = self::strip(source: $source);
			// `__DIR__` and relative includes in base.php name lib/; the copy lives elsewhere.
			$stripped = str_replace('__DIR__', var_export($root . '/lib', true), $stripped);
			$stripped = (string)preg_replace(
				'/\\b((?:require|include)(?:_once)?)\\s+\'(?!\\/)([^\']+)\';/',
				'$1 ' . var_export($root . '/lib/', true) . " . '$2';",
				$stripped
			);
			if (is_dir($dir) === false) {
				@mkdir($dir, 0750, true);
			}

			$tmp = $file . '.' . bin2hex(random_bytes(4));
			if (@file_put_contents($tmp, $stripped) === false || @rename($tmp, $file) === false) {
				@unlink($tmp);
				// Not writable: compile it from memory instead (slower, still correct).
				eval('?>' . $stripped);
				return;
			}
		}

		require_once $file;
	}//end loadOcClass()

	/**
	 * Boot: everything of `OC::init()` a stateless objects read needs, nothing else.
	 *
	 * @param string $root The Nextcloud root.
	 *
	 * @return void
	 */
	public static function boot(string $root): void {
		\OC::setRequiredIniValues();
		self::inOc(
			static function (): void {
				static::handleAuthHeaders();
			}
		);
		libxml_set_external_entity_loader(
			static function () {
				return null;
			}
		);
		date_default_timezone_set('UTC');

		\OC::$SERVERROOT = $root;
		\OC::$CLI        = false;
		\OC::$composerAutoloader = require_once $root . '/lib/composer/autoload.php';
		\OC::$composerAutoloader->setApcuPrefix(null);
		\OC::initPaths();
		require_once $root . '/3rdparty/autoload.php';

		$config = self::inOc(
			static function (): \OC\Config {
				return static::$config;
			}
		);
		\OC\AppFramework\Utility\SimpleContainer::$useLazyObjects = (bool)$config->getValue('enable_lazy_objects', true);
		\OC::$server = new \OC\Server(\OC::$WEBROOT, $config);
		\OC::$server->boot();

		self::installErrorHandlers();
		register_shutdown_function([\OCP\Server::get(\OCP\ITempManager::class), 'clean']);
		register_shutdown_function([\OCP\Server::get(\OCP\Lock\ILockingProvider::class), 'releaseAll']);
	}//end boot()

	/**
	 * Register core, OpenRegister and the authentication apps, set up the user backends and send the
	 * security headers: the rest of the minimal boot, once the checks after {@see self::boot()} passed.
	 *
	 * @return void
	 */
	public static function registerMinimal(): void {
		$appManager = \OCP\Server::get(\OCP\App\IAppManager::class);
		$apps       = ['core', 'openregister'];
		foreach ($appManager->getEnabledApps() as $appId) {
			if ($appId !== 'openregister' && $appManager->isType($appId, ['authentication', 'prelogin']) === true) {
				$apps[] = $appId;
			}
		}

		self::register(apps: $apps);

		// Users and groups: the database backends and the configured extra backends, as OC::init() does.
		\OCP\Server::get(\OCP\IUserManager::class)->registerBackend(new \OC\User\Database());
		\OCP\Server::get(\OCP\IGroupManager::class)->addBackend(new \OC\Group\Database());
		\OC_User::setupBackends();

		self::inOc(
			static function (): void {
				static::addSecurityHeaders();
			}
		);
	}//end registerMinimal()

	/**
	 * Load (boot) the authentication apps registered by {@see self::boot()}, as the normal stack does first.
	 *
	 * @return void
	 */
	public static function loadAuthenticationApps(): void {
		\OCP\Server::get(\OCP\App\IAppManager::class)->loadApps(['authentication']);
	}//end loadAuthenticationApps()

	/**
	 * After a minimal boot: run the rest of `OC::init()` and let `OC::handleRequest()` answer.
	 *
	 * Used when a check that needs the booted server says the lean path must not serve. Mirrors the part of
	 * `OC::init()` that {@see self::boot()} skips, in the same order.
	 *
	 * @return void
	 */
	public static function completeAndHandle(): void {
		$appManager = \OCP\Server::get(\OCP\App\IAppManager::class);
		self::register(apps: ['core', ...$appManager->getEnabledApps()]);

		$systemConfig = \OCP\Server::get(\OC\SystemConfig::class);
		$config       = \OCP\Server::get(\OCP\IConfig::class);
		$appManager->loadApps(['session']);
		\OC::initSession();
		\OC::checkConfig();
		\OC::checkInstalled($systemConfig);
		self::inOc(
			static function () use ($config): void {
				static::performSameSiteCookieProtection($config);
			}
		);

		$errors = \OC_Util::checkServer($systemConfig);
		if (count($errors) > 0) {
			http_response_code(503);
			\OCP\Server::get(\OCP\Template\ITemplateManager::class)->printGuestPage('', 'error', ['errors' => $errors]);
			exit();
		}

		\OCP\Server::get(\OCP\IUserManager::class)->registerBackend(new \OC\User\Database());
		\OCP\Server::get(\OCP\IGroupManager::class)->addBackend(new \OC\Group\Database());
		\OCP\Util::connectHook(
			'\OCA\Files_Sharing\API\Server2Server',
			'preLoginNameUsedAsUserName',
			'\OC\User\Database',
			'preLoginNameUsedAsUserName'
		);
		\OC_User::setupBackends();
		\OC::registerCleanupHooks($systemConfig);
		\OC::registerShareHooks($systemConfig);
		self::inOc(
			static function (): void {
				static::registerEncryptionWrapperAndHooks();
				static::registerAccountHooks();
				static::registerResourceCollectionHooks();
				static::registerFileReferenceEventListener();
				static::registerRenderReferenceEventListener();
				static::registerAppRestrictionsHooks();
			}
		);
		$appManager->loadApp('settings');
		self::inOc(
			static function (): void {
				static::addSecurityHeaders();
			}
		);

		\OC::handleRequest();
	}//end completeAndHandle()

	/**
	 * Register apps with Nextcloud's bootstrap coordinator, each once.
	 *
	 * @param list<string> $apps The app ids, `core` first when present.
	 *
	 * @return void
	 */
	private static function register(array $apps): void {
		$apps = array_values(array_diff($apps, self::$registered));
		if ($apps === []) {
			return;
		}

		self::$registered = array_merge(self::$registered, $apps);
		$coordinator      = \OCP\Server::get(\OC\AppFramework\Bootstrap\Coordinator::class);
		Closure::bind(
			static function (\OC\AppFramework\Bootstrap\Coordinator $coordinator, array $apps): void {
				$coordinator->registerApps($apps);
			},
			null,
			\OC\AppFramework\Bootstrap\Coordinator::class
		)($coordinator, $apps);
	}//end register()

	/**
	 * The error, exception and shutdown handlers `OC::init()` installs.
	 *
	 * @return void
	 */
	private static function installErrorHandlers(): void {
		$errorHandler = new \OC\Log\ErrorHandler(\OCP\Server::get(\Psr\Log\LoggerInterface::class));
		if (\OCP\Server::get(\OCP\IConfig::class)->getSystemValueBool('debug', false) === true) {
			set_error_handler([$errorHandler, 'onAll'], E_ALL);
		} else {
			set_error_handler([$errorHandler, 'onError']);
		}

		register_shutdown_function([$errorHandler, 'onShutdown']);
		set_exception_handler([$errorHandler, 'onException']);
	}//end installErrorHandlers()

	/**
	 * Run a closure in the scope of `OC`, for its non-public static members.
	 *
	 * @param Closure $closure The closure; `static::` inside it is `OC`.
	 *
	 * @return mixed What the closure returns.
	 */
	private static function inOc(Closure $closure): mixed {
		return Closure::bind($closure, null, \OC::class)();
	}//end inOc()
}//end class
