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
use OCA\OpenRegister\Middleware\Support\LeanMinimalPlan;
use OCA\OpenRegister\Middleware\Support\LeanPreflight;
use OCA\OpenRegister\Middleware\Support\LeanRoute;
use OCA\OpenRegister\Middleware\Support\LeanRouter;
use OCA\OpenRegister\Middleware\Support\LeanServerRoot;

require_once __DIR__ . '/lib/Middleware/Support/LeanRoute.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanRouter.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanGate.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanPreflight.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanBoot.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanServerRoot.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanListenerManifest.php';
require_once __DIR__ . '/lib/Middleware/Support/LeanMinimalPlan.php';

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

// Hand the request to Nextcloud's own front controller, in this process, naming why in X-OpenRegister-Lean-Reason.
$openRegisterLeanFallback = static function (string $root, string $reason): never {
	header(LeanGate::reasonHeader(reason: $reason));
	header('X-OpenRegister-Entry: full');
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
// A read on the normal v1 path (a web-server rule routes it here) is served lean only while lean_api_default is on.
$openRegisterLeanDefaultPath = LeanRouter::isDefaultPath(requestUri: $openRegisterLeanUri);
$openRegisterLeanHeaders = [];
if (function_exists('apache_request_headers') === true && is_array(apache_request_headers()) === true) {
	$openRegisterLeanHeaders = apache_request_headers();
}

$openRegisterLeanAuth = LeanGate::authorization(server: $_SERVER, headers: $openRegisterLeanHeaders);
// Hand the header on as Nextcloud's .htaccess would, so the lean path and the fallback both see the caller.
if ($openRegisterLeanAuth !== '' && isset($_SERVER['HTTP_AUTHORIZATION']) === false) {
	$_SERVER['HTTP_AUTHORIZATION'] = $openRegisterLeanAuth;
}
if ($openRegisterLeanRoute === null) {
	$openRegisterLeanFallback($openRegisterLeanRoot, 'not a lean route');
}

if (LeanGate::isBearerJwt(authorization: $openRegisterLeanAuth) === false) {
	$openRegisterLeanFallback($openRegisterLeanRoot, 'no consumer JWT');
}


// Steps 2 and 3 (ADR-015): boot only what the request needs and no session, when config.php allows it and nothing
// argues against it. A create additionally needs lean_api_create.
$openRegisterLeanConfigDir = getenv('NEXTCLOUD_CONFIG_DIR');
$openRegisterLeanConfigDir = is_string($openRegisterLeanConfigDir) === true && $openRegisterLeanConfigDir !== ''
	? rtrim($openRegisterLeanConfigDir, '/') . '/' : $openRegisterLeanRoot . '/config/';
// The official image's apps.config.php reads OC::$SERVERROOT: read it from a copy with the root written out.
$openRegisterLeanConfig    = LeanPreflight::readConfig(
	configDir: $openRegisterLeanConfigDir,
	unreadable: (new LeanServerRoot(root: $openRegisterLeanRoot))->read(...)
);
$openRegisterLeanBase      = (string)file_get_contents($openRegisterLeanRoot . '/lib/base.php');
$openRegisterLeanVersion   = (static function (string $root): array {
	$OC_Version = [];
	include $root . '/version.php';
	return $OC_Version;
})($openRegisterLeanRoot);
$openRegisterLeanHost      = strtolower((string)preg_replace('/:\d+$/', '', (string)($_SERVER['HTTP_HOST'] ?? '')));
$openRegisterLeanRequest   = [
	'config'     => $openRegisterLeanConfig,
	'ocVersion'  => $openRegisterLeanVersion,
	'host'       => $openRegisterLeanHost,
	'baseSource' => $openRegisterLeanBase,
	'query'      => $openRegisterLeanQuery,
];
$openRegisterLeanPreflight = LeanPreflight::reason(request: $openRegisterLeanRequest);
// Without a writable data directory the copy of base.php cannot be kept: boot normally (step 1).
if ($openRegisterLeanPreflight === null
	&& LeanBoot::loadOcClass(root: $openRegisterLeanRoot, request: $openRegisterLeanRequest) === false
) {
	$openRegisterLeanPreflight = 'data directory not writable';
}

if ($openRegisterLeanPreflight === null) {
	chdir($openRegisterLeanRoot);
	require_once $openRegisterLeanRoot . '/lib/versioncheck.php';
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
		$openRegisterLeanWrites    = $openRegisterLeanRoute->writes();
		$openRegisterLeanPlan      = (new LeanMinimalPlan(
			cache: \OCP\Server::get(\OCP\ICacheFactory::class)->createDistributed('openregister_lean')
		))->plan(key: LeanMinimalPlan::key(appVersions: $openRegisterLeanAppMgr->getAppInstalledVersions(true)));
		$openRegisterLeanReason    = LeanGate::firstFailed(
			checks: [
				'listener plan not recorded' => $openRegisterLeanPlan !== null,
				'upgrade pending'            => \OCP\Util::needUpgrade() === false,
				'app disabled'               => $openRegisterLeanAppMgr->isEnabledForAnyone('openregister') === true,
				'lean_api_enabled off'       => $openRegisterLeanAppConfig->getValueString('openregister', LeanGate::FLAG_ENABLED, '0') === '1',
				'lean_api_default off'       => $openRegisterLeanDefaultPath === false
					|| $openRegisterLeanAppConfig->getValueString('openregister', LeanGate::FLAG_DEFAULT, '0') === '1',
				'lean_api_create off'        => $openRegisterLeanWrites === false
					|| $openRegisterLeanAppConfig->getValueString('openregister', LeanGate::FLAG_CREATE, '0') === '1',
			]
		);
		$openRegisterLeanMinimal   = $openRegisterLeanReason === null;
		if ($openRegisterLeanMinimal === true && $openRegisterLeanWrites === true) {
			LeanBoot::registerForWrite();
		} else if ($openRegisterLeanMinimal === true) {
			LeanBoot::registerMinimal(planApps: $openRegisterLeanPlan['apps']);
		}

		if ($openRegisterLeanMinimal === true) {
			$openRegisterLeanAppMgr->loadApp('openregister');
			// Every listener of an OpenRegister event the full stack has must be there, else the full stack answers.
			$openRegisterLeanMinimal = LeanMinimalPlan::counts(
				dispatcher: LeanBoot::container()->get(\OCP\EventDispatcher\IEventDispatcher::class)
			) === $openRegisterLeanPlan['counts'];
			$openRegisterLeanReason  = $openRegisterLeanMinimal === true ? null : 'listener manifest';
		}

		if ($openRegisterLeanMinimal === false) {
			// Something only the full stack handles: finish OC::init() and let Nextcloud answer.
			header(LeanGate::reasonHeader(reason: (string)$openRegisterLeanReason));
			header('X-OpenRegister-Entry: full');
			LeanBoot::completeAndHandle();
			exit();
		}
	} catch (\Throwable $exception) {
		\OCP\Server::get(\Psr\Log\LoggerInterface::class)->error(
			$exception->getMessage(),
			['app' => 'openregister', 'exception' => $exception]
		);
		http_response_code(500);
		exit();
	}

	LeanBoot::dispatch(route: $openRegisterLeanRoute, entry: 'lean-minimal');
	exit();
}//end if

chdir($openRegisterLeanRoot);
require_once $openRegisterLeanRoot . '/lib/versioncheck.php';
try {
	require_once $openRegisterLeanRoot . '/lib/base.php';
} catch (\Throwable $exception) {
	// OC::init() failed: let the normal front controller render that failure.
	$openRegisterLeanFallback($openRegisterLeanRoot, 'init failed');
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
	$openRegisterLeanFallback($openRegisterLeanRoot, $openRegisterLeanAvailable === true ? 'lean_api_enabled off' : 'instance unavailable');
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

$openRegisterLeanGateReason = (new LeanGate())->reason(
	route: $openRegisterLeanRoute,
	state: [
		'authorization'     => $openRegisterLeanAuth,
		'enabled'           => $openRegisterLeanEnabled,
		'createEnabled'     => $openRegisterLeanAppConfig->getValueString('openregister', LeanGate::FLAG_CREATE, '0') === '1',
		'instanceAvailable' => $openRegisterLeanAvailable,
		'listenersMatch'    => $openRegisterLeanListenersMatch,
		'defaultPath'       => $openRegisterLeanDefaultPath,
		'defaultEnabled'    => $openRegisterLeanAppConfig->getValueString('openregister', LeanGate::FLAG_DEFAULT, '0') === '1',
	],
);
if ($openRegisterLeanGateReason !== null) {
	$openRegisterLeanFallback($openRegisterLeanRoot, $openRegisterLeanGateReason);
}

// Served by step 1: the header names why the minimal boot did not take it.
header(LeanGate::reasonHeader(reason: (string)$openRegisterLeanPreflight));
LeanBoot::dispatch(route: $openRegisterLeanRoute, entry: 'lean');
