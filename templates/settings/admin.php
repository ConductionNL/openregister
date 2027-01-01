<?php
use OCA\OpenRegister\Service\ScriptManifestLoader;
use OCP\Util;

$appId = OCA\OpenRegister\AppInfo\Application::APP_ID;
(new ScriptManifestLoader())->addEntryScripts($appId, 'adminSettings', $appId.'-settings');
// nextcloud-vue's stylesheet, as on the app page (templates/index.php): the admin
// page is a CnAdminSettingsShell, and without it the tab strip draws as plain
// buttons with no open tab (admin-settings-tabs 3.1, OrAdminSettings board).
Util::addStyle($appId, 'nextcloud-vue');
Util::addStyle($appId, 'main');

?>

<div id="settings"></div>