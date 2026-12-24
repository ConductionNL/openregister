<?php
define('PHPUNIT_RUN', 1);
$app = '/opt/nextcloud-35/apps/tables';
require_once $app . '/vendor/autoload.php';
spl_autoload_register(static function (string $class) use ($app): void {
	foreach (['OCA\\Tables\\Tests\\' => '/tests/', 'OCA\\Tables\\' => '/lib/'] as $prefix => $dir) {
		if (str_starts_with($class, $prefix)) {
			$file = $app . $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
			if (is_file($file)) { require_once $file; }
			return;
		}
	}
});
// Nextcloud classes the app tests mock (OCP/OC, Doctrine) from the release tree
require_once '/opt/nextcloud-35/3rdparty/autoload.php';
require_once '/opt/nextcloud-35/lib/composer/autoload.php';
require_once $app . '/tests/unit/Database/DatabaseTestCase.php';
require_once $app . '/tests/unit/Database/DbErrorStub.php';
