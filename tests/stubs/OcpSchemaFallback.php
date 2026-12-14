<?php

/**
 * Nextcloud 35's OCP\DB\Schema interfaces for a test run on Nextcloud 32-34.
 *
 * Migrations accept both a Nextcloud 35 ITable and an older Doctrine Table, and
 * their tests double the Nextcloud 35 interfaces. A booted Nextcloud 34 does not
 * ship them, so those tests errored with "Class or interface does not exist".
 * This loader is appended after Nextcloud's own: on Nextcloud 35 the server's
 * interfaces win, below it the copies in the nextcloud/ocp dev package are used.
 * lib/ only names these types in docblocks and imports, so nothing branches on it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

spl_autoload_register(
	static function (string $class): void {
		if (str_starts_with($class, 'OCP\\DB\\Schema\\') === false) {
			return;
		}

		$file = dirname(__DIR__, 2) . '/vendor/nextcloud/ocp/' . str_replace('\\', '/', $class) . '.php';
		if (is_file($file) === true) {
			require_once $file;
		}
	}
);
