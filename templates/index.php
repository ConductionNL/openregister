<?php

use OCA\OpenRegister\Service\ScriptManifestLoader;
use OCP\IRequest;
use OCP\Util;

$appId = OCA\OpenRegister\AppInfo\Application::APP_ID;
// The current route's view chunks first, so they are installed before the
// entry mounts the app (ScriptManifestLoader::addPageScripts).
(new ScriptManifestLoader())->addPageScripts($appId, (string) \OCP\Server::get(IRequest::class)->getPathInfo());
(new ScriptManifestLoader())->addEntryScripts($appId, 'main', $appId.'-main');
// nextcloud-vue's stylesheet, copied to css/ by the build
// (scripts/library-stylesheet-copy.js): linked, the browser keeps it parsed
// between page loads instead of the main bundle inserting it as text.
Util::addStyle($appId, 'nextcloud-vue');
Util::addStyle($appId, 'main');
?>
<div id="openregister"></div>


