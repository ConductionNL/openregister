<?php

/**
 * Lean entry point for the objects API (ADR-015).
 *
 * A web-server rule routes `/apps/openregister/api/v2/objects/...` here. The request is rewritten to its
 * `/api/v1/objects/...` route first, so every middleware and the response see exactly the normal request.
 * Served on the lean path: list/search, show and (behind a second flag) create, for a consumer Bearer JWT,
 * while `lean_api_enabled` is on. By default Nextcloud's `OC::init()` runs as usual and what is skipped is
 * `OC::handleRequest()`: loading and booting every other app, the session/Basic/app-token login chain and the
 * route table. With the minimal bootstrap on (ADR-015 Rule 7), `LeanBootstrap` replaces `OC::init()` as well
 * and no PHP session is started. Everything else falls back to the normal stack in this same process.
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

use OCA\OpenRegister\Middleware\Support\LeanBootstrap;
use OCA\OpenRegister\Middleware\Support\LeanGate;
use OCA\OpenRegister\Middleware\Support\LeanListenerManifest;
use OCA\OpenRegister\Middleware\Support\LeanRouter;

require_once __DIR__ . '/lib/Middleware/Support/LeanRoute.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanRouter.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanGate.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanBootstrap.php';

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

chdir($openRegisterLeanRoot);
require_once $openRegisterLeanRoot . '/lib/versioncheck.php';

if (LeanBootstrap::loadClassWithoutInit(root: $openRegisterLeanRoot) === false) {
	$openRegisterLeanFallback($openRegisterLeanRoot);
}

// Class OC now exists, so index.php cannot be required any more: the fallback runs its steps here, and
// skips OC::init() once boot() registered the apps (registering them twice would double every listener).
$openRegisterLeanFallback = static function (string $root): never {
	try {
		if (LeanBootstrap::$registered === false) {
			OC::init();
		}

		OC::handleRequest();
	} catch (\Throwable $exception) {
		\OCP\Log\logger('openregister')->error($exception->getMessage(), ['exception' => $exception]);
		http_response_code(500);
	}

	exit();
};

$openRegisterLeanConfigDir = $openRegisterLeanRoot . '/config/';
if (is_string(getenv('NEXTCLOUD_CONFIG_DIR')) === true && getenv('NEXTCLOUD_CONFIG_DIR') !== '') {
	$openRegisterLeanConfigDir = rtrim(getenv('NEXTCLOUD_CONFIG_DIR'), '/') . '/';
}

$openRegisterLeanMinimal = LeanBootstrap::wanted(
	systemValue: LeanBootstrap::config(root: $openRegisterLeanRoot, configDir: $openRegisterLeanConfigDir)->getValue(...)
);
try {
	if ($openRegisterLeanMinimal === true) {
		$openRegisterLeanBooted = LeanBootstrap::boot(root: $openRegisterLeanRoot, allApps: $openRegisterLeanRoute->writes());
	} else {
		OC::init();
		LeanBootstrap::$registered = true;
		$openRegisterLeanBooted    = true;
	}
} catch (\Throwable $exception) {
	$openRegisterLeanBooted = false;
}

if ($openRegisterLeanBooted === false) {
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

define('OPENREGISTER_LEAN', true);
// Names the entry point that answered; the comparison test and operators read it.
$openRegisterLeanEntry = 'lean';
if ($openRegisterLeanMinimal === true) {
	$openRegisterLeanEntry = 'lean-minimal';
}

header('X-OpenRegister-Entry: ' . $openRegisterLeanEntry);

try {
	$openRegisterLeanRequest = \OCP\Server::get(\OCP\IRequest::class);
	$openRegisterLeanRequest->throwDecodingExceptionIfAny();
	$openRegisterLeanContainer = \OCP\Server::get(\OCA\OpenRegister\AppInfo\Application::class)->getContainer();
	\OC\AppFramework\App::main(
		'ObjectsController',
		$openRegisterLeanRoute->action,
		$openRegisterLeanContainer,
		$openRegisterLeanRoute->urlParams + ['_route' => $openRegisterLeanRoute->routeName()]
	);
} catch (\Throwable $exception) {
	// The same last resort as Nextcloud's index.php: log and answer 500 without leaking the exception.
	\OCP\Server::get(\Psr\Log\LoggerInterface::class)->error(
		$exception->getMessage(),
		['app' => 'openregister', 'exception' => $exception]
	);
	http_response_code(500);
}
