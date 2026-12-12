<?php

/**
 * Lean entry point for the objects API (ADR-015).
 *
 * A web-server rule routes `/apps/openregister/api/v2/objects/...` here. The request is rewritten to its
 * `/api/v1/objects/...` route first, so every middleware and the response see exactly the normal request.
 * Served on the lean path: list/search, show and (behind a second flag) create, for a consumer Bearer JWT,
 * while `lean_api_enabled` is on. Nextcloud's `OC::init()` runs as usual; what is skipped is
 * `OC::handleRequest()`: loading and booting every other app, the session/Basic/app-token login chain and the
 * route table. Everything else falls back to Nextcloud's `index.php` in this same process.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Entry
 * @package  OCA\OpenRegister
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

use OCA\OpenRegister\Middleware\Support\LeanBoot;
use OCA\OpenRegister\Middleware\Support\LeanGate;
use OCA\OpenRegister\Middleware\Support\LeanListenerManifest;
use OCA\OpenRegister\Middleware\Support\LeanRoute;
use OCA\OpenRegister\Middleware\Support\LeanRouter;

require_once __DIR__ . '/lib/Middleware/Support/LeanRoute.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanRouter.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanGate.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanBoot.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanListenerManifest.php';

$openRegisterLeanRoot = (static function (): string {
	$root = getenv('NEXTCLOUD_ROOT');
	if (is_string($root) === true && is_file($root . '/lib/base.php') === true) {
		return rtrim($root, '/');
	}

	$dir = __DIR__;
	for ($depth = 0; $depth < 4; $depth++) {
		$dir = dirname($dir);
		if (is_file($dir . '/lib/base.php') === true) {
			return $dir;
		}
	}

	http_response_code(500);
	exit('Nextcloud root not found');
})();

// Hand the request to Nextcloud's own front controller, in this process.
$openRegisterLeanFallback = static function (string $root): never {
	chdir($root);
	require $root . '/index.php';
	exit();
};

$openRegisterLeanMethod = (string)($_SERVER['REQUEST_METHOD'] ?? 'GET');
$openRegisterLeanUri    = (string)($_SERVER['REQUEST_URI'] ?? '/');
$openRegisterLeanQuery  = (string)(parse_url($openRegisterLeanUri, PHP_URL_QUERY) ?? '');
$openRegisterLeanPath   = (string)parse_url($openRegisterLeanUri, PHP_URL_PATH);
$openRegisterLeanV1Path = preg_replace(
	'#^(?:/index\.php)?/apps/openregister/api/v2/objects/#',
	'/apps/openregister/api/v1/objects/',
	$openRegisterLeanPath
);

// Present the request as the normal route on both paths: same IRequest, same middleware decisions.
$_SERVER['SCRIPT_NAME']     = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = $openRegisterLeanRoot . '/index.php';
$_SERVER['PHP_SELF']        = '/index.php' . $openRegisterLeanV1Path;
$_SERVER['PATH_INFO']       = $openRegisterLeanV1Path;
$_SERVER['REQUEST_URI']     = '/index.php' . $openRegisterLeanV1Path;
if ($openRegisterLeanQuery !== '') {
	$_SERVER['REQUEST_URI'] .= '?' . $openRegisterLeanQuery;
}

$openRegisterLeanRoute = (new LeanRouter())->match(method: $openRegisterLeanMethod, requestUri: $openRegisterLeanUri);
$openRegisterLeanAuth  = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '');
if ($openRegisterLeanRoute === null || LeanGate::isBearerJwt(authorization: $openRegisterLeanAuth) === false) {
	$openRegisterLeanFallback($openRegisterLeanRoot);
}

// Serve on the lean path: OpenRegister's controller, dispatched without Nextcloud's router and login chain.
$openRegisterLeanDispatch = static function (LeanRoute $route, string $entry): void {
	define('OPENREGISTER_LEAN', true);
	// Names the entry point that answered; the comparison test and operators read it.
	header('X-OpenRegister-Entry: ' . $entry);

	try {
		$openRegisterLeanRequest = \OCP\Server::get(\OCP\IRequest::class);
		$openRegisterLeanRequest->throwDecodingExceptionIfAny();
		$openRegisterLeanContainer = \OCP\Server::get(\OCA\OpenRegister\AppInfo\Application::class)->getContainer();
		\OC\AppFramework\App::main(
			'ObjectsController',
			$route->action,
			$openRegisterLeanContainer,
			$route->urlParams + ['_route' => $route->routeName()]
		);
	} catch (\Throwable $exception) {
		// The same last resort as Nextcloud's index.php: log and answer 500 without leaking the exception.
		\OCP\Server::get(\Psr\Log\LoggerInterface::class)->error(
			$exception->getMessage(),
			['app' => 'openregister', 'exception' => $exception]
		);
		http_response_code(500);
	}
};

// Step 2 (ADR-015): a read boots only what it needs, when config.php allows it and nothing argues against it.
if ($openRegisterLeanRoute->writes() === false) {
	$openRegisterLeanConfigDir = getenv('NEXTCLOUD_CONFIG_DIR');
	$openRegisterLeanConfigDir = is_string($openRegisterLeanConfigDir) === true && $openRegisterLeanConfigDir !== ''
		? rtrim($openRegisterLeanConfigDir, '/') . '/' : $openRegisterLeanRoot . '/config/';
	$openRegisterLeanConfig    = LeanBoot::readConfig(configDir: $openRegisterLeanConfigDir);
	$openRegisterLeanBase      = (string)file_get_contents($openRegisterLeanRoot . '/lib/base.php');
	$openRegisterLeanVersion   = (static function (string $root): array {
		$OC_Version = [];
		include $root . '/version.php';
		return $OC_Version;
	})($openRegisterLeanRoot);
	$openRegisterLeanHost      = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
	$openRegisterLeanPreflight = LeanBoot::preflight(
		config: $openRegisterLeanConfig,
		ocVersion: $openRegisterLeanVersion,
		host: $openRegisterLeanHost,
		baseSource: $openRegisterLeanBase,
		query: $openRegisterLeanQuery,
	);
	if ($openRegisterLeanPreflight === null) {
		chdir($openRegisterLeanRoot);
		require_once $openRegisterLeanRoot . '/lib/versioncheck.php';
		LeanBoot::loadOcClass(root: $openRegisterLeanRoot, config: $openRegisterLeanConfig, source: $openRegisterLeanBase);
		try {
			LeanBoot::boot(root: $openRegisterLeanRoot);
		} catch (\Throwable $exception) {
			// Past this point Nextcloud's own front controller cannot run in this process any more.
			error_log('OpenRegister lean boot failed: ' . $exception->getMessage());
			http_response_code(500);
			exit();
		}

		try {
			$openRegisterLeanAppConfig = \OCP\Server::get(\OCP\IAppConfig::class);
			$openRegisterLeanAppMgr    = \OCP\Server::get(\OCP\App\IAppManager::class);
			$openRegisterLeanManifest  = new LeanListenerManifest(
				cache: \OCP\Server::get(\OCP\ICacheFactory::class)->createDistributed('openregister_lean')
			);
			$openRegisterLeanMinimal   = \OCP\Util::needUpgrade() === false
				&& $openRegisterLeanAppMgr->isEnabledForAnyone('openregister') === true
				&& $openRegisterLeanAppConfig->getValueString('openregister', LeanGate::FLAG_ENABLED, '0') === '1'
				&& $openRegisterLeanManifest->noForeignListeners(
					key: LeanListenerManifest::foreignKey(appVersions: $openRegisterLeanAppMgr->getAppInstalledVersions(true))
				) === true;
			if ($openRegisterLeanMinimal === false) {
				// Something only the full stack handles: finish OC::init() and let Nextcloud answer.
				LeanBoot::completeAndHandle();
				exit();
			}

			LeanBoot::registerMinimal();
			LeanBoot::loadAuthenticationApps();
			$openRegisterLeanAppMgr->loadApp('openregister');
		} catch (\Throwable $exception) {
			\OCP\Server::get(\Psr\Log\LoggerInterface::class)->error(
				$exception->getMessage(),
				['app' => 'openregister', 'exception' => $exception]
			);
			http_response_code(500);
			exit();
		}

		$openRegisterLeanDispatch($openRegisterLeanRoute, 'lean-minimal');
		exit();
	}//end if
}//end if

chdir($openRegisterLeanRoot);
require_once $openRegisterLeanRoot . '/lib/versioncheck.php';
try {
	require_once $openRegisterLeanRoot . '/lib/base.php';
} catch (\Throwable $exception) {
	// OC::init() failed: let the normal front controller render that failure.
	$openRegisterLeanFallback($openRegisterLeanRoot);
}

$openRegisterLeanSystem    = \OCP\Server::get(\OC\SystemConfig::class);
$openRegisterLeanAppConfig = \OCP\Server::get(\OCP\IAppConfig::class);
$openRegisterLeanAppMgr    = \OCP\Server::get(\OCP\App\IAppManager::class);
$openRegisterLeanAvailable = (bool)$openRegisterLeanSystem->getValue('installed', false) === true
	&& (bool)$openRegisterLeanSystem->getValue('maintenance', false) === false
	&& \OCP\Util::needUpgrade() === false
	&& $openRegisterLeanAppMgr->isEnabledForAnyone('openregister') === true;

$openRegisterLeanEnabled = $openRegisterLeanAvailable === true
	&& $openRegisterLeanAppConfig->getValueString('openregister', LeanGate::FLAG_ENABLED, '0') === '1';
if ($openRegisterLeanEnabled === false) {
	$openRegisterLeanFallback($openRegisterLeanRoot);
}

// Boot OpenRegister only; its register() already ran in OC::init() with every other enabled app's.
$openRegisterLeanAppMgr->loadApp('openregister');

$openRegisterLeanListenersMatch = false;
if ($openRegisterLeanRoute->writes() === true) {
	$openRegisterLeanManifest       = new LeanListenerManifest(
		cache: \OCP\Server::get(\OCP\ICacheFactory::class)->createDistributed('openregister_lean')
	);
	$openRegisterLeanListenersMatch = $openRegisterLeanManifest->matches(
		key: LeanListenerManifest::key(appVersions: $openRegisterLeanAppMgr->getAppInstalledVersions(true)),
		counts: LeanListenerManifest::snapshot(dispatcher: \OCP\Server::get(\OCP\EventDispatcher\IEventDispatcher::class))
	);
}

$openRegisterLeanServes = (new LeanGate())->serves(
	route: $openRegisterLeanRoute,
	state: [
		'authorization'     => $openRegisterLeanAuth,
		'enabled'           => $openRegisterLeanEnabled,
		'createEnabled'     => $openRegisterLeanAppConfig->getValueString('openregister', LeanGate::FLAG_CREATE, '0') === '1',
		'instanceAvailable' => $openRegisterLeanAvailable,
		'listenersMatch'    => $openRegisterLeanListenersMatch,
	],
);
if ($openRegisterLeanServes === false) {
	$openRegisterLeanFallback($openRegisterLeanRoot);
}

$openRegisterLeanDispatch($openRegisterLeanRoute, 'lean');
