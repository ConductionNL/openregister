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
use Psr\Container\ContainerInterface;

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
	 * @param string               $query      The query string of the request.
	 *
	 * @return string|null The reason to use the normal boot, or null when the minimal boot may run.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function preflight(array $config, array $ocVersion, string $host, string $baseSource, string $query=''): ?string {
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

		// `_extend` can reach a provider of another app, which the minimal boot does not register.
		parse_str($query, $parameters);
		if (array_key_exists('_extend', $parameters) === true || array_key_exists('extend', $parameters) === true) {
			return 'extend asked';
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
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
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
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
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
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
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

			$values = (static function (string $configFile): mixed {
				include $configFile;
				return (get_defined_vars()['CONFIG'] ?? null);
			})($file);
			if (is_array($values) === true) {
				$merged = array_merge($merged, $values);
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
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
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
	 * Boot: everything of `OC::init()` a stateless objects read needs before any app is registered.
	 *
	 * @param string $root The Nextcloud root.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function boot(string $root): void {
		\OC::setRequiredIniValues();
		self::inOc(
			closure: static function (): void {
				static::handleAuthHeaders();
			}
		);
		libxml_set_external_entity_loader(
			static function () {
				return null;
			}
		);
		date_default_timezone_set('UTC');

		\OC::$SERVERROOT         = $root;
		\OC::$CLI                = false;
		\OC::$composerAutoloader = require_once $root . '/lib/composer/autoload.php';
		\OC::$composerAutoloader->setApcuPrefix(apcuPrefix: null);
		\OC::initPaths();
		require_once $root . '/3rdparty/autoload.php';

		$config = self::inOc(
			closure: static function (): \OC\Config {
				return static::$config;
			}
		);
		\OC\AppFramework\Utility\SimpleContainer::$useLazyObjects = (bool)$config->getValue(key: 'enable_lazy_objects', default: true);
		\OC::$server = new \OC\Server(webRoot: \OC::$WEBROOT, config: $config);
		\OC::$server->boot();

		self::installErrorHandlers();
		register_shutdown_function([self::container()->get(\OCP\ITempManager::class), 'clean']);
		register_shutdown_function([self::container()->get(\OCP\Lock\ILockingProvider::class), 'releaseAll']);
	}//end boot()

	/**
	 * The booted server container.
	 *
	 * @return ContainerInterface Nextcloud's server container.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function container(): ContainerInterface {
		return \OC::$server;
	}//end container()

	/**
	 * Register core, OpenRegister and the authentication apps, set up the user backends and send the
	 * security headers: the rest of the minimal boot, once the checks after {@see self::boot()} passed.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function registerMinimal(): void {
		$container  = self::container();
		$appManager = $container->get(\OCP\App\IAppManager::class);
		$apps       = ['core', 'openregister'];
		foreach ($appManager->getEnabledApps() as $appId) {
			if ($appId !== 'openregister' && $appManager->isType(app: $appId, types: ['authentication', 'prelogin']) === true) {
				$apps[] = $appId;
			}
		}

		self::register(apps: $apps);

		// Users and groups: the database backends and the configured extra backends, as OC::init() does.
		$container->get(\OCP\IUserManager::class)->registerBackend(backend: new \OC\User\Database());
		$container->get(\OCP\IGroupManager::class)->addBackend(backend: new \OC\Group\Database());
		\OC_User::setupBackends();

		self::inOc(
			closure: static function (): void {
				static::addSecurityHeaders();
			}
		);
	}//end registerMinimal()

	/**
	 * Load (boot) the authentication apps {@see self::registerMinimal()} registered, as the normal stack
	 * does before it authenticates anyone.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function loadAuthenticationApps(): void {
		self::container()->get(\OCP\App\IAppManager::class)->loadApps(types: ['authentication']);
	}//end loadAuthenticationApps()

	/**
	 * After {@see self::boot()}: run the rest of `OC::init()` and let `OC::handleRequest()` answer.
	 *
	 * Used when a check that needs the booted server says the minimal boot must not serve. Mirrors, in the
	 * same order, the part of `OC::init()` that {@see self::boot()} skips.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function completeAndHandle(): void {
		$container  = self::container();
		$appManager = $container->get(\OCP\App\IAppManager::class);
		self::register(apps: ['core', ...$appManager->getEnabledApps()]);

		$systemConfig = $container->get(\OC\SystemConfig::class);
		$config       = $container->get(\OCP\IConfig::class);
		$appManager->loadApps(types: ['session']);
		\OC::initSession();
		\OC::checkConfig();
		\OC::checkInstalled(systemConfig: $systemConfig);
		self::inOc(
			closure: static function () use ($config): void {
				static::performSameSiteCookieProtection(config: $config);
				static::addSecurityHeaders();
			}
		);

		$errors = \OC_Util::checkServer(config: $systemConfig);
		if (count($errors) > 0) {
			http_response_code(503);
			$container->get(\OCP\Template\ITemplateManager::class)->printGuestPage(
				application: '',
				name: 'error',
				parameters: ['errors' => $errors]
			);
			exit();
		}

		$container->get(\OCP\IUserManager::class)->registerBackend(backend: new \OC\User\Database());
		$container->get(\OCP\IGroupManager::class)->addBackend(backend: new \OC\Group\Database());
		\OCP\Util::connectHook(
			signalClass: '\OCA\Files_Sharing\API\Server2Server',
			signalName: 'preLoginNameUsedAsUserName',
			slotClass: '\OC\User\Database',
			slotName: 'preLoginNameUsedAsUserName'
		);
		\OC_User::setupBackends();
		\OC::registerCleanupHooks(systemConfig: $systemConfig);
		\OC::registerShareHooks(systemConfig: $systemConfig);
		self::inOc(
			closure: static function (): void {
				static::registerEncryptionWrapperAndHooks();
				static::registerAccountHooks();
				static::registerResourceCollectionHooks();
				static::registerFileReferenceEventListener();
				static::registerRenderReferenceEventListener();
				static::registerAppRestrictionsHooks();
			}
		);
		$appManager->loadApp(app: 'settings');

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
		$coordinator      = self::container()->get(\OC\AppFramework\Bootstrap\Coordinator::class);
		// The coordinator registers a list of apps only through its private registerApps().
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
		$container    = self::container();
		$errorHandler = new \OC\Log\ErrorHandler(logger: $container->get(\Psr\Log\LoggerInterface::class));
		if ($container->get(\OCP\IConfig::class)->getSystemValueBool(key: 'debug', default: false) === true) {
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
