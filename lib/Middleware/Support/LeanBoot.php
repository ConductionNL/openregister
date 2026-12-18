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
use OC\Group\Database as GroupDatabase;
use OC\Log\ErrorHandler;
use OC\Server;
use OC\SystemConfig;
use OC\User\Database as UserDatabase;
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
 *
 * @SuppressWarnings(PHPMD.StaticAccess)           A bootstrap: it works on Nextcloud's static OC class.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) It wires the server container's services, as OC::init() does.
 */
final class LeanBoot {


	/**
	 * App ids this class registered with the bootstrap coordinator.
	 *
	 * @var list<string>
	 */
	private static array $registered = [];

	/**
	 * The boot steps that ran in this request ({@see self::once()}).
	 *
	 * @var array<string, true>
	 */
	private static array $done = [];

	/**
	 * The source of `lib/base.php` without its last `OC::init();`.
	 *
	 * @param string $source The source of `lib/base.php`, {@see LeanPreflight::strippable()}.
	 *
	 * @return string The source that declares `OC` and runs nothing.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function strip(string $source): string {
		$trimmed = rtrim($source);
		return substr($trimmed, 0, (strlen($trimmed) - strlen(LeanPreflight::INIT_CALL))) . "\n";
	}//end strip()

	/**
	 * Load the `OC` class from a stripped copy of `lib/base.php`, cached in the data directory.
	 *
	 * @param string               $root    The Nextcloud root.
	 * @param array<string, mixed> $request The preflight request ({@see LeanPreflight::reason()}): `config`
	 *                                      for the data directory, `baseSource` for the source.
	 *
	 * @return bool False when the copy cannot be written; `OC` is then not loaded and the caller boots normally.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function loadOcClass(string $root, array $request): bool {
		$source  = (string)($request['baseSource'] ?? '');
		$dataDir = (string)(($request['config'] ?? [])['datadirectory'] ?? ($root . '/data'));
		$file    = rtrim($dataDir, '/') . '/openregister_lean/base-' . sha1($root . "\0" . $source) . '.php';
		if (is_file($file) === false && self::writeCopy(file: $file, content: self::relocate(root: $root, source: $source)) === false) {
			return false;
		}

		require_once $file;
		return true;
	}//end loadOcClass()

	/**
	 * The stripped `base.php` with `__DIR__` and its relative includes pointing at the real `lib/`.
	 *
	 * @param string $root   The Nextcloud root.
	 * @param string $source The source of `lib/base.php`.
	 *
	 * @return string The source to store.
	 */
	private static function relocate(string $root, string $source): string {
		$stripped = str_replace('__DIR__', var_export($root . '/lib', true), self::strip(source: $source));
		return (string)preg_replace(
			'/\\b((?:require|include)(?:_once)?)\\s+\'(?!\\/)([^\']+)\';/',
			'$1 ' . var_export($root . '/lib/', true) . " . '$2';",
			$stripped
		);
	}//end relocate()

	/**
	 * Write the copy atomically, only into a directory that is (or can be made) writable.
	 *
	 * @param string $file    The target file.
	 * @param string $content The content.
	 *
	 * @return bool True when the file is in place.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function writeCopy(string $file, string $content): bool {
		if (self::writableDirectory(dir: dirname($file)) === false) {
			return false;
		}

		$tmp = $file . '.' . bin2hex(random_bytes(4));
		return file_put_contents($tmp, $content) !== false && rename($tmp, $file) === true;
	}//end writeCopy()

	/**
	 * Whether the directory exists and is writable, creating it when its parent is writable.
	 *
	 * @param string $dir The directory.
	 *
	 * @return bool True when files can be written there.
	 */
	private static function writableDirectory(string $dir): bool {
		if (is_dir($dir) === false && is_writable(dirname($dir)) === true) {
			mkdir($dir, 0750, true);
		}

		return is_dir($dir) === true && is_writable($dir) === true;
	}//end writableDirectory()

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
		self::preparePhp();
		self::loadAutoloaders(root: $root);
		self::startServer();
		self::installErrorHandlers();
		register_shutdown_function([self::container()->get(\OCP\ITempManager::class), 'clean']);
		register_shutdown_function([self::container()->get(\OCP\Lock\ILockingProvider::class), 'releaseAll']);
	}//end boot()

	/**
	 * PHP settings, the auth-header copy, the libxml guard and UTC, as `OC::init()` sets them first.
	 *
	 * @return void
	 *
	 * @psalm-suppress UndefinedMethod The closure runs bound to the OC class (see inOc()), so static:: is OC and
	 *                                  its private methods exist there, not on this class.
	 */
	private static function preparePhp(): void {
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
	}//end preparePhp()

	/**
	 * The composer and 3rdparty autoloaders and the paths (config, web root).
	 *
	 * @param string $root The Nextcloud root.
	 *
	 * @return void
	 */
	private static function loadAutoloaders(string $root): void {
		\OC::$SERVERROOT         = $root;
		\OC::$CLI                = false;
		\OC::$composerAutoloader = require_once $root . '/lib/composer/autoload.php';
		\OC::$composerAutoloader->setApcuPrefix(apcuPrefix: null);
		\OC::initPaths();
		require_once $root . '/3rdparty/autoload.php';
	}//end loadAutoloaders()

	/**
	 * The server container on the config `initPaths()` read: database, caches, every core service.
	 *
	 * @return void
	 *
	 * @psalm-suppress UndefinedPropertyFetch The closure runs bound to the OC class (see inOc()), so static:: is OC
	 *                                         and its private $config exists there, not on this class.
	 */
	private static function startServer(): void {
		$config = self::inOc(
			closure: static function (): \OC\Config {
				return static::$config;
			}
		);
		\OC\AppFramework\Utility\SimpleContainer::$useLazyObjects = (bool)$config->getValue(key: 'enable_lazy_objects', default: true);
		\OC::$server = new Server(webRoot: \OC::$WEBROOT, config: $config);
		\OC::$server->boot();
	}//end startServer()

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
	 * Register core, OpenRegister, the authentication apps and the plan's apps, set up the user backends, send
	 * the security headers and load (boot) the authentication apps, as the normal stack does before it
	 * authenticates anyone: the rest of the minimal boot of a read, once the checks after {@see self::boot()}
	 * passed. No session is started: the server keeps its in-memory one.
	 *
	 * @param list<string> $planApps The apps that listen to an OpenRegister event ({@see LeanMinimalPlan}).
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 *
	 * @psalm-suppress UndefinedMethod The closure runs bound to the OC class (see inOc()), so static:: is OC and
	 *                                  its private methods exist there, not on this class.
	 */
	public static function registerMinimal(array $planApps=[]): void {
		self::register(apps: [...self::minimalApps(), ...$planApps]);
		self::setUpUserBackends();
		self::inOc(
			closure: static function (): void {
				static::addSecurityHeaders();
			}
		);
		self::container()->get(\OCP\App\IAppManager::class)->loadApps(types: ['authentication']);
	}//end registerMinimal()

	/**
	 * The boot of a create: every enabled app registered, every hook of `OC::init()`, the authentication,
	 * filesystem and logging apps loaded as `OC::handleRequest()` loads them. Only the session, the server
	 * checks and the same-site cookie check of `OC::init()` are left out: a consumer JWT request needs none.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 *
	 * @psalm-suppress UndefinedMethod The closure runs bound to the OC class (see inOc()), so static:: is OC and
	 *                                  its private methods exist there, not on this class.
	 */
	public static function registerForWrite(): void {
		$appManager = self::container()->get(\OCP\App\IAppManager::class);
		self::register(apps: ['core', ...(array) $appManager->getEnabledApps()]);
		self::completeHooks();
		self::inOc(
			closure: static function (): void {
				static::addSecurityHeaders();
			}
		);
		$appManager->loadApps(types: ['authentication']);
		$appManager->loadApps(types: ['filesystem', 'logging']);
	}//end registerForWrite()

	/**
	 * Whether a boot step runs for the first time in this request; marks it done. A fallback to the full
	 * stack after a minimal boot then does not register a backend or hook twice.
	 *
	 * @param string $step The step name.
	 *
	 * @return bool True the first time.
	 */
	private static function once(string $step): bool {
		if (isset(self::$done[$step]) === true) {
			return false;
		}

		self::$done[$step] = true;
		return true;
	}//end once()

	/**
	 * Core, OpenRegister and every enabled app of type authentication or prelogin.
	 *
	 * @return list<string> The app ids, core first.
	 */
	private static function minimalApps(): array {
		$appManager = self::container()->get(\OCP\App\IAppManager::class);
		$apps       = ['core', 'openregister'];
		foreach ($appManager->getEnabledApps() as $appId) {
			if ($appId !== 'openregister' && $appManager->isType(app: $appId, types: ['authentication', 'prelogin']) === true) {
				$apps[] = $appId;
			}
		}

		return $apps;
	}//end minimalApps()

	/**
	 * Users and groups: the database backends and the configured extra backends, as `OC::init()` does.
	 *
	 * @return void
	 */
	private static function setUpUserBackends(): void {
		if (self::once(step: 'backends') === false) {
			return;
		}

		self::container()->get(\OCP\IUserManager::class)->registerBackend(backend: new UserDatabase());
		self::container()->get(\OCP\IGroupManager::class)->addBackend(backend: new GroupDatabase());
		\OC_User::setupBackends();
	}//end setUpUserBackends()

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
		$appManager = self::container()->get(\OCP\App\IAppManager::class);
		self::register(apps: ['core', ...(array) $appManager->getEnabledApps()]);
		$appManager->loadApps(types: ['session']);
		if (self::completeSessionAndChecks() === false) {
			return;
		}

		self::completeHooks();
		$appManager->loadApp(app: 'settings');
		\OC::handleRequest();
	}//end completeAndHandle()

	/**
	 * The session, config and installation checks, same-site cookies, security headers and server checks.
	 *
	 * @return bool False when the server checks answered with their error page.
	 *
	 * @psalm-suppress UndefinedMethod The closure runs bound to the OC class (see inOc()), so static:: is OC and
	 *                                  its private methods exist there, not on this class.
	 */
	private static function completeSessionAndChecks(): bool {
		$container    = self::container();
		$systemConfig = $container->get(SystemConfig::class);
		$config       = $container->get(\OCP\IConfig::class);
		\OC::initSession();
		\OC::checkConfig();
		\OC::checkInstalled(systemConfig: $systemConfig);
		self::inOc(
			closure: static function () use ($config): void {
				static::performSameSiteCookieProtection(config: $config);
				static::addSecurityHeaders();
			}
		);

		return self::serverBroken(container: $container, systemConfig: $systemConfig) === false;
	}//end completeSessionAndChecks()

	/**
	 * The user backends and every hook `OC::init()` registers.
	 *
	 * @return void
	 */
	private static function completeHooks(): void {
		if (self::once(step: 'hooks') === true) {
			self::registerHooks();
		}
	}//end completeHooks()

	/**
	 * Register the hooks of `OC::init()`, once ({@see self::completeHooks()}).
	 *
	 * @return void
	 */
	private static function registerHooks(): void {
		$systemConfig = self::container()->get(SystemConfig::class);
		\OCP\Util::connectHook(
			signalClass: '\OCA\Files_Sharing\API\Server2Server',
			signalName: 'preLoginNameUsedAsUserName',
			slotClass: '\OC\User\Database',
			slotName: 'preLoginNameUsedAsUserName'
		);
		self::setUpUserBackends();
		\OC::registerCleanupHooks(systemConfig: $systemConfig);
		\OC::registerShareHooks(systemConfig: $systemConfig);
		self::inOc(closure: self::privateHooks());
	}//end registerHooks()

	/**
	 * The hooks `OC::init()` registers through its private methods, as a closure to run in `OC`'s scope.
	 *
	 * @return Closure The closure.
	 *
	 * @psalm-suppress UndefinedMethod The closure runs bound to the OC class (see inOc()), so static:: is OC and
	 *                                  its private methods exist there, not on this class.
	 */
	private static function privateHooks(): Closure {
		return static function (): void {
			static::registerEncryptionWrapperAndHooks();
			static::registerAccountHooks();
			static::registerResourceCollectionHooks();
			static::registerFileReferenceEventListener();
			static::registerRenderReferenceEventListener();
			static::registerAppRestrictionsHooks();
		};
	}//end privateHooks()

	/**
	 * Nextcloud's server checks, as `OC::init()` runs them; on a finding, the same 503 error page.
	 *
	 * @param ContainerInterface $container    The server container.
	 * @param SystemConfig       $systemConfig The system config.
	 *
	 * @return bool True when the error page was sent and the request is answered.
	 */
	private static function serverBroken(ContainerInterface $container, SystemConfig $systemConfig): bool {
		$errors = \OC_Util::checkServer(config: $systemConfig);
		if (count($errors) === 0) {
			return false;
		}

		http_response_code(503);
		$container->get(\OCP\Template\ITemplateManager::class)->printGuestPage(
			application: '',
			name: 'error',
			parameters: ['errors' => $errors]
		);
		return true;
	}//end serverBroken()

	/**
	 * Serve on the lean path: OpenRegister's controller action through `App::main`, without Nextcloud's
	 * router and login chain. The answer carries `X-OpenRegister-Entry: <entry>`.
	 *
	 * @param LeanRoute $route The matched route.
	 * @param string    $entry The entry point name for the header (`lean` or `lean-minimal`).
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function dispatch(LeanRoute $route, string $entry): void {
		define('OPENREGISTER_LEAN', true);
		// Names the entry point that answered; the comparison test and operators read it.
		header('X-OpenRegister-Entry: ' . $entry);

		try {
			self::runController(route: $route);
		} catch (\Throwable $exception) {
			// The same last resort as Nextcloud's index.php: log and answer 500 without leaking the exception.
			self::container()->get(\Psr\Log\LoggerInterface::class)->error(
				$exception->getMessage(),
				['app' => 'openregister', 'exception' => $exception]
			);
			http_response_code(500);
		}
	}//end dispatch()

	/**
	 * The controller action through `App::main`, with the request's decoding error raised first.
	 *
	 * @param LeanRoute $route The matched route.
	 *
	 * @return void
	 */
	private static function runController(LeanRoute $route): void {
		$container = self::container();
		$container->get(\OCP\IRequest::class)->throwDecodingExceptionIfAny();
		\OC\AppFramework\App::main(
			controllerName: 'ObjectsController',
			methodName: $route->action,
			container: $container->get(\OCA\OpenRegister\AppInfo\Application::class)->getContainer(),
			urlParams: $route->urlParams + ['_route' => $route->routeName()]
		);
	}//end runController()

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
		$errorHandler = new ErrorHandler(logger: $container->get(\Psr\Log\LoggerInterface::class));
		$method = 'onError';
		if ($container->get(\OCP\IConfig::class)->getSystemValueBool(key: 'debug', default: false) === true) {
			$method = 'onAll';
		}

		set_error_handler([$errorHandler, $method], E_ALL);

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
