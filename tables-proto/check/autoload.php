<?php
require_once '/home/user/tables/vendor/autoload.php';
require_once '/opt/nextcloud-35/3rdparty/autoload.php';
require_once '/opt/nextcloud-35/lib/composer/autoload.php';
spl_autoload_register(function ($c) {
	if (str_starts_with($c, 'OCP\\')) {
		$f = '/opt/nextcloud-35/lib/public/' . str_replace('\\', '/', substr($c, 4)) . '.php';
		if (is_file($f)) { require_once $f; }
	}
});
spl_autoload_register(function ($c) {
	foreach (['OCA\\Tables\\Tests\\' => '/tests/', 'OCA\\Tables\\' => '/lib/'] as $p => $d) {
		if (str_starts_with($c, $p)) {
			$f = dirname(__DIR__) . '/apps/tables' . $d . str_replace('\\', '/', substr($c, strlen($p))) . '.php';
			if (is_file($f)) { require_once $f; }
			return;
		}
	}
}, true, true);
