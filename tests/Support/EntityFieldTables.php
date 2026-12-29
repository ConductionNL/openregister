<?php

/**
 * Every field table under lib/Db, with the entity it types.
 *
 * A support class rather than a static method on a test class: a data provider
 * that calls into another test class autoloads that class before PHPUnit loads
 * its file, and where two checkouts of the app are on the include path (the CI
 * Nextcloud mount and the suite's own copy) PHPUnit then declares it twice.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support;

/**
 * The field tables of lib/Db.
 */
final class EntityFieldTables {

	/**
	 * Every field table under lib/Db, keyed by entity name.
	 *
	 * @return array<string, array{0: class-string, 1: class-string}>
	 */
	public static function all(): array {
		$tables = [];
		foreach (glob(__DIR__.'/../../lib/Db/*/*FieldTypes.php') as $file) {
			$entity = basename(dirname($file));
			$table  = basename($file, '.php');

			$tables[$entity] = [
				'OCA\\OpenRegister\\Db\\'.$entity,
				'OCA\\OpenRegister\\Db\\'.$entity.'\\'.$table,
			];
		}

		return $tables;
	}//end all()
}//end class
