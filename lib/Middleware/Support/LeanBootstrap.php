<?php

/**
 * Minimal Nextcloud bootstrap for the lean objects entry point (ADR-015, phase 2).
 *
 * Replaces `OC::init()` on the lean path. It keeps what an objects request authenticated by a consumer JWT
 * needs: the config, the autoloaders, the server container (database, caches, logger), the error handler,
 * the user and group backends, the trusted-domain check and the registration of core and OpenRegister.
 * It skips the PHP session (a memory session stands in), the registration of every other app (writes keep it,
 * so their listeners fire), the server self-checks, the CSRF/CSP nonce, the same-site cookies, the profiler,
 * the share, encryption and file-reference hooks and loading the settings app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Entry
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

use OC;

/**
 * Boots the parts of Nextcloud the lean path needs, without `OC::init()` and without a PHP session.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */
final class LeanBootstrap {

	/**
	 * Whether `boot()` got as far as registering apps; from then on a fallback must not run `OC::init()` again.
	 *
	 * @var bool
	 */
	public static bool $registered = false;

	/**
	 * Nextcloud's config, read without the server container.
	 *
	 * @param string $root      The Nextcloud root.
	 * @param string $configDir The config directory.
	 *
	 * @return \OC\Config The config.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function config(string $root, string $configDir): \OC\Config {
		// Not through the composer autoloader: OC::init() loads that with require_once on the fallback path.
		require_once $root.'/lib/private/Config.php';
		return new \OC\Config($configDir);
	}//end config()

	/**
	 * Whether this instance asks for the minimal bootstrap and is in a state it serves.
	 *
	 * The web server can decide per virtual host or per request with the environment variable
	 * `OPENREGISTER_LEAN_BOOTSTRAP` (`on` or `off`); otherwise `openregister.lean_bootstrap` in config.php does.
	 *
	 * @param \Closure $systemValue Reads a config.php value: fn (string $key, mixed $default): mixed.
	 *
	 * @return bool True when the minimal bootstrap is on and the instance is installed and not in maintenance.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function wanted(\Closure $systemValue): bool {
		$wanted = match (self::environment(name: 'OPENREGISTER_LEAN_BOOTSTRAP')) {
			'on'    => true,
			'off'   => false,
			default => (bool)$systemValue('openregister.lean_bootstrap', false),
		};

		$installed   = (bool)$systemValue('installed', false);
		$maintenance = (bool)$systemValue('maintenance', false);

		return $wanted === true && $installed === true && $maintenance === false;
	}//end wanted()

	/**
	 * A web-server or process environment variable, '' when unset.
	 *
	 * @param string $name The variable.
	 *
	 * @return string The value.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	private static function environment(string $name): string {
		$value = getenv($name);
		if (is_string($value) === true && $value !== '') {
			return $value;
		}

		return (string)($_SERVER[$name] ?? '');
	}//end environment()

	/**
	 * The user this PHP process runs as (getmyuid() is the script file's owner, not the process).
	 *
	 * @return int The effective uid, or -1 when it cannot be told.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	private static function processUid(): int {
		if (function_exists('posix_geteuid') === true) {
			return posix_geteuid();
		}

		return -1;
	}//end processUid()

	/**
	 * `lib/base.php` without its closing `OC::init();`, with the paths it derives from its own location pinned.
	 *
	 * @param string $source The source of `lib/base.php`.
	 * @param string $root   The Nextcloud root.
	 *
	 * @return string|null The copy, or null when the source does not end in `OC::init();` (a changed Nextcloud).
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function sourceWithoutInit(string $source, string $root): ?string {
		$cut = strrpos($source, "\nOC::init();");
		if ($cut === false || trim(substr($source, $cut + strlen("\nOC::init();"))) !== '') {
			return null;
		}

		return str_replace(
			["require_once 'public/Constants.php';", '__DIR__'],
			['require_once '.var_export($root.'/lib/public/Constants.php', true).';', var_export($root.'/lib', true)],
			substr($source, 0, $cut)."\n"
		);
	}//end sourceWithoutInit()

	/**
	 * Whether a directory is owned by the given user and not writable by group or others.
	 *
	 * @param string $dir The directory.
	 * @param int    $uid The user that must own it.
	 *
	 * @return bool True when only that user can write the code loaded from it.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function isPrivateDirectory(string $dir, int $uid): bool {
		clearstatcache(true, $dir);
		$owner = @fileowner($dir);
		$perms = @fileperms($dir);
		return $uid >= 0 && $owner === $uid && $perms !== false && ($perms & 0022) === 0;
	}//end isPrivateDirectory()

	/**
	 * Load class `OC` without running `OC::init()`.
	 *
	 * `lib/base.php` defines the class and calls `OC::init()` at its end. A copy without that call is written
	 * once per Nextcloud build and then served from opcache. It cannot live in the data directory: reading
	 * config.php already needs class `OC`. The directory is `OPENREGISTER_LEAN_CACHE_DIR`, else a private
	 * directory under the system temp directory that must be owned by this process's user.
	 *
	 * @param string $root The Nextcloud root.
	 *
	 * @return bool False when the copy could not be made or its directory is not private; the caller falls back.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function loadClassWithoutInit(string $root): bool {
		$base = $root.'/lib/base.php';
		$tag  = md5('2|'.$root.'|'.(string)filemtime($base).'|'.(string)filesize($base));
		$dir  = self::environment(name: 'OPENREGISTER_LEAN_CACHE_DIR');
		if ($dir === '') {
			$dir = sys_get_temp_dir().'/openregister-lean-'.(string)self::processUid();
		}

		if (is_dir($dir) === false && @mkdir($dir, 0700, true) === false && is_dir($dir) === false) {
			return false;
		}

		if (self::isPrivateDirectory(dir: $dir, uid: self::processUid()) === false) {
			return false;
		}

		$copy = $dir.'/base-'.$tag.'.php';
		if (is_file($copy) === false) {
			$source = self::sourceWithoutInit(source: (string)file_get_contents($base), root: $root);
			$tmp    = $copy.'.'.bin2hex(random_bytes(4));
			if ($source === null || @file_put_contents($tmp, $source) === false || @rename($tmp, $copy) === false) {
				return false;
			}
		}

		require_once $copy;
		OC::$SERVERROOT = $root;
		return true;
	}//end loadClassWithoutInit()

	/**
	 * The minimal init.
	 *
	 * @param string $root    The Nextcloud root.
	 * @param bool   $allApps Register every enabled app (writes: their listeners must fire) or only core and OpenRegister.
	 *
	 * @return bool False when this instance is not in a state the lean path serves (not installed, maintenance,
	 *              upgrade pending, untrusted host); the caller falls back to the full stack.
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function boot(string $root, bool $allApps): bool {
		OC::setRequiredIniValues();
		libxml_set_external_entity_loader(static fn () => null);
		date_default_timezone_set('UTC');

		OC::$SERVERROOT = $root;
		OC::$CLI        = false;
		OC::$composerAutoloader = require_once $root.'/lib/composer/autoload.php';
		OC::$composerAutoloader->setApcuPrefix(null);
		OC::initPaths();
		require_once $root.'/3rdparty/autoload.php';

		$config = \Closure::bind(static fn (): \OC\Config => self::$config, null, OC::class)();
		\OC\AppFramework\Utility\SimpleContainer::$useLazyObjects = (bool)$config->getValue('enable_lazy_objects', true);
		$server     = new \OC\Server(OC::$WEBROOT, $config);
		OC::$server = $server;
		$server->boot();

		$errorHandler = new \OC\Log\ErrorHandler($server->get(\Psr\Log\LoggerInterface::class));
		set_error_handler([$errorHandler, 'onError']);
		register_shutdown_function([$errorHandler, 'onShutdown']);
		set_exception_handler([$errorHandler, 'onException']);

		$system = $server->get(\OC\SystemConfig::class);
		if ((bool)$system->getValue('installed', false) === false
			|| (bool)$system->getValue('maintenance', false) === true
			|| \OCP\Util::needUpgrade() === true
		) {
			return false;
		}

		$host = $server->get(\OCP\IRequest::class)->getInsecureServerHost();
		if ($server->get(\OC\Security\TrustedDomainHelper::class)->isTrustedDomain($host) === false) {
			return false;
		}

		// No PHP session: nothing on this path reads one, and a JWT call must not open one per request.
		$server->setSession(new \OC\Session\Memory());

		self::$registered = true;
		$coordinator      = $server->get(\OC\AppFramework\Bootstrap\Coordinator::class);
		if ($allApps === true) {
			$coordinator->runInitialRegistration();
		} else {
			\Closure::bind(
				static fn () => $coordinator->registerApps(['core', 'openregister']),
				null,
				\OC\AppFramework\Bootstrap\Coordinator::class
			)();
		}

		$server->get(\OCP\IUserManager::class)->registerBackend(new \OC\User\Database());
		$server->get(\OCP\IGroupManager::class)->addBackend(new \OC\Group\Database());
		\OC_User::setupBackends();

		if ($allApps === true) {
			// Writes keep the hooks OC::init() connects; their listeners may react to what a write touches.
			\Closure::bind(
				static function () use ($system): void {
					self::registerCleanupHooks(systemConfig: $system);
					self::registerShareHooks(systemConfig: $system);
					self::registerEncryptionWrapperAndHooks();
					self::registerAccountHooks();
					self::registerResourceCollectionHooks();
					self::registerFileReferenceEventListener();
					self::registerRenderReferenceEventListener();
					self::registerAppRestrictionsHooks();
				},
				null,
				OC::class
			)();
			$server->get(\OCP\App\IAppManager::class)->loadApp('settings');
		}

		register_shutdown_function([$server->get(\OCP\ITempManager::class), 'clean']);
		register_shutdown_function([$server->get(\OCP\Lock\ILockingProvider::class), 'releaseAll']);

		if (getenv('modHeadersAvailable') !== 'true') {
			header('Referrer-Policy: no-referrer');
			header('X-Content-Type-Options: nosniff');
			header('X-Frame-Options: SAMEORIGIN');
			header('X-Permitted-Cross-Domain-Policies: none');
			header('X-Robots-Tag: noindex, nofollow');
		}

		return true;
	}//end boot()
}//end class
