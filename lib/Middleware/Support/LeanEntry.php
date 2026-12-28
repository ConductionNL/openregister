<?php

/**
 * The lean entry point for the objects API, as called by lean.php (ADR-015).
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

use Psr\Log\LoggerInterface;

/**
 * Serves a lean request, or hands it to Nextcloud's own front controller in this same process.
 *
 * Served on the lean path: list/search, show and (behind a second flag) create, for a consumer Bearer JWT,
 * while `lean_api_enabled` is on. Steps 2 and 3 boot only what the request needs and no session, when
 * config.php allows it and nothing argues against it (a create additionally needs lean_api_create). Step 1
 * runs Nextcloud's `OC::init()` as usual and skips `OC::handleRequest()`: loading and booting every other
 * app, the session/Basic/app-token login chain and the route table. Everything else falls back to
 * Nextcloud's `index.php`, with the reason in X-OpenRegister-Lean-Reason.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 *
 * @SuppressWarnings(PHPMD.StaticAccess)     The lean helpers are static.
 * @SuppressWarnings(PHPMD.ExitExpression)   A front controller ends the request itself.
 * @SuppressWarnings(PHPMD.Superglobals)     A front controller reads and rewrites the server array.
 * @SuppressWarnings(PHPMD.TooManyMethods)   One small method per step of the entry.
 */
final class LeanEntry {

	/**
	 * The Nextcloud root.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * The lean route the request matched, null when none.
	 *
	 * @var LeanRoute|null
	 */
	private ?LeanRoute $route = null;

	/**
	 * The caller's Authorization header, empty when none.
	 *
	 * @var string
	 */
	private string $auth = '';

	/**
	 * Whether the request came in on the normal v1 path.
	 *
	 * @var boolean
	 */
	private bool $defaultPath = false;

	/**
	 * The request as received.
	 *
	 * @var LeanRequest|null
	 */
	private ?LeanRequest $request = null;

	/**
	 * Serve the request lean.php received.
	 *
	 * @param string $appDir The OpenRegister app directory.
	 */
	public function __construct(private readonly string $appDir) {
	}//end __construct()

	/**
	 * Serve the request: minimal boot when the preflight allows it, else step 1 after OC::init().
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public function run(): void {
		$this->root    = self::nextcloudRoot(appDir: $this->appDir) ?? self::fail(message: 'Nextcloud root not found');
		$this->request = LeanRequest::fromServer(server: $_SERVER);
		$_SERVER       = $this->request->rewrite(server: $_SERVER, root: $this->root);
		$this->route   = (new LeanRouter())->match(method: $this->request->method, requestUri: $this->request->uri);
		// A read on the normal v1 path (a web-server rule routes it here) is served lean only while lean_api_default is on.
		$this->defaultPath = LeanRouter::isDefaultPath(requestUri: $this->request->uri);
		$this->passAuthorization();
		$preflight = $this->preflight();
		if ($preflight === null) {
			$this->serveMinimal();
		}

		$this->serveAfterInit(preflight: $preflight);
	}//end run()

	/**
	 * The Nextcloud root: NEXTCLOUD_ROOT when it holds Nextcloud, else the nearest of four parent directories.
	 *
	 * @param string $appDir The OpenRegister app directory.
	 *
	 * @return string|null
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function nextcloudRoot(string $appDir): ?string {
		$root = getenv('NEXTCLOUD_ROOT');
		if (is_string($root) === true && is_file($root . '/lib/base.php') === true) {
			return rtrim($root, '/');
		}

		return self::parentRoot(appDir: $appDir);
	}//end nextcloudRoot()

	/**
	 * The nearest of the app directory's four parent directories that holds Nextcloud, null when none does.
	 *
	 * @param string $appDir The OpenRegister app directory.
	 *
	 * @return string|null
	 */
	private static function parentRoot(string $appDir): ?string {
		for ($depth = 0, $dir = $appDir; $depth < 4; $depth++) {
			$dir = dirname($dir);
			if (is_file($dir . '/lib/base.php') === true) {
				return $dir;
			}
		}

		return null;
	}//end parentRoot()

	/**
	 * The directory config.php is read from: NEXTCLOUD_CONFIG_DIR when set, else the root's config/.
	 *
	 * @param string $root The Nextcloud root.
	 *
	 * @return string
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function configDir(string $root): string {
		$configDir = getenv('NEXTCLOUD_CONFIG_DIR');
		if (is_string($configDir) === true && $configDir !== '') {
			return rtrim($configDir, '/') . '/';
		}

		return $root . '/config/';
	}//end configDir()

	/**
	 * Read the Authorization header, hand it on as Nextcloud's .htaccess would, and refuse a non-lean request.
	 *
	 * @return void
	 */
	private function passAuthorization(): void {
		$headers = [];
		if (function_exists('apache_request_headers') === true && is_array(apache_request_headers()) === true) {
			$headers = apache_request_headers();
		}

		$this->auth = LeanGate::authorization(server: $_SERVER, headers: $headers);
		if ($this->auth !== '' && isset($_SERVER['HTTP_AUTHORIZATION']) === false) {
			$_SERVER['HTTP_AUTHORIZATION'] = $this->auth;
		}

		$this->matched();
		$this->fallbackIf(failed: LeanGate::isBearerJwt(authorization: $this->auth) === false, reason: 'no consumer JWT');
	}//end passAuthorization()

	/**
	 * Why the minimal boot cannot take the request, null when it can.
	 *
	 * @return string|null
	 */
	private function preflight(): ?string {
		$request = $this->preflightRequest();
		$reason  = LeanPreflight::reason(request: $request);
		// Without a writable data directory the copy of base.php cannot be kept: boot normally (step 1).
		if ($reason === null && LeanBoot::loadOcClass(root: $this->root, request: $request) === false) {
			return 'data directory not writable';
		}

		return $reason;
	}//end preflight()

	/**
	 * What the preflight reads: config.php, the Nextcloud version, the host, base.php's source and the query.
	 *
	 * @return array<string, mixed>
	 */
	private function preflightRequest(): array {
		// The official image's apps.config.php reads OC::$SERVERROOT: read it from a copy with the root written out.
		$unreadable = (new LeanServerRoot(root: $this->root))->read(...);
		return [
			'config'     => LeanPreflight::readConfig(configDir: self::configDir(root: $this->root), unreadable: $unreadable),
			'ocVersion'  => self::ocVersion(root: $this->root),
			'host'       => LeanRequest::host(server: $_SERVER),
			'baseSource' => (string) file_get_contents($this->root . '/lib/base.php'),
			'query'      => $this->request?->query() ?? '',
		];
	}//end preflightRequest()

	/**
	 * Nextcloud's $OC_Version, read from the root's version.php.
	 *
	 * @param string $root The Nextcloud root.
	 *
	 * @return array<int, int>
	 */
	private static function ocVersion(string $root): array {
		// Version.php sets $OC_Version in this scope.
		include $root . '/version.php';
		return get_defined_vars()['OC_Version'] ?? [];
	}//end ocVersion()

	/**
	 * Steps 2 and 3: boot only what the request needs, then dispatch it, or let the full stack answer.
	 *
	 * @return never
	 */
	private function serveMinimal(): never {
		chdir($this->root);
		require_once $this->root . '/lib/versioncheck.php';
		try {
			LeanBoot::boot(root: $this->root);
		} catch (\Throwable $exception) {
			// Past this point Nextcloud's own front controller cannot run in this process any more.
			self::logBootFailure(exception: $exception);
			self::fail(message: '');
		}

		$this->serveMinimalBooted();
	}//end serveMinimal()

	/**
	 * Log a failed lean boot to the PHP error log, never into the response: with display_errors on, a
	 * warning would otherwise be echoed to the caller with the exception's message in it.
	 *
	 * @param \Throwable $exception Why the boot failed.
	 *
	 * @return void
	 *
	 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
	 */
	public static function logBootFailure(\Throwable $exception): void {
		$display = ini_set('display_errors', '0');
		try {
			trigger_error('OpenRegister lean boot failed: ' . $exception->getMessage(), E_USER_WARNING);
		} finally {
			if ($display !== false) {
				ini_set('display_errors', $display);
			}
		}
	}//end logBootFailure()

	/**
	 * Dispatch the minimal-booted request, or finish OC::init() and let Nextcloud answer.
	 *
	 * @return never
	 */
	private function serveMinimalBooted(): never {
		try {
			$reason = (new LeanMinimalStack(route: $this->matched(), container: LeanBoot::container()))->reason(defaultPath: $this->defaultPath);
			if ($reason !== null) {
				self::completeAndHandle(reason: $reason);
			}
		} catch (\Throwable $exception) {
			LeanBoot::container()->get(LoggerInterface::class)->error($exception->getMessage(), ['app' => 'openregister', 'exception' => $exception]);
			self::fail(message: '');
		}

		LeanBoot::dispatch(route: $this->matched(), entry: 'lean-minimal');
		exit();
	}//end serveMinimalBooted()

	/**
	 * Something only the full stack handles: finish OC::init() and let Nextcloud answer.
	 *
	 * @param string $reason Why, for X-OpenRegister-Lean-Reason.
	 *
	 * @return never
	 */
	private static function completeAndHandle(string $reason): never {
		header(LeanGate::reasonHeader(reason: $reason));
		header('X-OpenRegister-Entry: full');
		LeanBoot::completeAndHandle();
		exit();
	}//end completeAndHandle()

	/**
	 * Step 1: run OC::init(), check the flags and the listeners, then dispatch on the lean path.
	 *
	 * @param string|null $preflight Why the minimal boot did not take the request.
	 *
	 * @return void
	 */
	private function serveAfterInit(?string $preflight): void {
		$this->init();
		$init = new LeanInitState(route: $this->matched(), container: LeanBoot::container());
		$this->fallbackIf(failed: $init->enabled() === false, reason: $init->disabledReason());
		$gateReason = (new LeanGate())->reason(route: $this->matched(), state: $init->state(authorization: $this->auth, defaultPath: $this->defaultPath));
		$this->fallbackIf(failed: $gateReason !== null, reason: (string) $gateReason);
		// Served by step 1: the header names why the minimal boot did not take it.
		header(LeanGate::reasonHeader(reason: (string) $preflight));
		LeanBoot::dispatch(route: $this->matched(), entry: 'lean');
	}//end serveAfterInit()

	/**
	 * Run OC::init(); when it fails, let the normal front controller render that failure.
	 *
	 * @return void
	 */
	private function init(): void {
		chdir($this->root);
		require_once $this->root . '/lib/versioncheck.php';
		try {
			require_once $this->root . '/lib/base.php';
		} catch (\Throwable $exception) {
			$this->fallback(reason: 'init failed');
		}
	}//end init()

	/**
	 * The lean route the request matched; a request that matched none goes to the full stack.
	 *
	 * @return LeanRoute
	 */
	private function matched(): LeanRoute {
		if ($this->route === null) {
			$this->fallback(reason: 'not a lean route');
		}

		return $this->route;
	}//end matched()

	/**
	 * Hand the request to Nextcloud's own front controller when a check failed.
	 *
	 * @param boolean $failed Whether the check failed.
	 * @param string  $reason Why, for X-OpenRegister-Lean-Reason.
	 *
	 * @return void
	 */
	private function fallbackIf(bool $failed, string $reason): void {
		if ($failed === true) {
			$this->fallback(reason: $reason);
		}
	}//end fallbackIf()

	/**
	 * Hand the request to Nextcloud's own front controller, in this process, naming why in X-OpenRegister-Lean-Reason.
	 *
	 * @param string $reason Why the lean path does not serve it.
	 *
	 * @return never
	 */
	private function fallback(string $reason): never {
		header(LeanGate::reasonHeader(reason: $reason));
		header('X-OpenRegister-Entry: full');
		chdir($this->root);
		require $this->root . '/index.php';
		exit();
	}//end fallback()

	/**
	 * End the request with a 500 and the given body.
	 *
	 * @param string $message The response body.
	 *
	 * @return never
	 */
	private static function fail(string $message): never {
		http_response_code(500);
		exit($message);
	}//end fail()
}//end class
