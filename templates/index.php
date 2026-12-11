<?php

use OCA\OpenRegister\Service\ScriptManifestLoader;
use OCP\IRequest;
use OCP\Util;

$appId = OCA\OpenRegister\AppInfo\Application::APP_ID;
// The current route's view chunks first, so they are installed before the
// entry mounts the app (ScriptManifestLoader::addPageScripts).
// nextcloud-vue's stylesheet, copied to css/ by the build
// (scripts/library-stylesheet-copy.js): linked, the browser keeps it parsed
// between page loads instead of the main bundle inserting it as text. Added
// before the entry, whose component sheets (linked by addEntryScripts) come
// after it in the cascade, as their <style> tags did.
Util::addStyle($appId, 'nextcloud-vue');
Util::addStyle($appId, 'main');
ScriptManifestLoader::addPageScripts($appId, (string) \OCP\Server::get(IRequest::class)->getPathInfo());
ScriptManifestLoader::addEntryScripts($appId, 'main', $appId.'-main');
?>
<div id="openregister"></div>


