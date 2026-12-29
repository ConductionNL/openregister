<?php

/**
 * Test support: scan columns for a caller who may read every property.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\ScanColumns;
use OCA\OpenRegister\Db\Schema;

/**
 * Builds the ScanColumns and Schema a scan test needs when column access is not what it tests.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ReadableScanColumns {

	/**
	 * Scan columns over a fixed column list, every property readable.
	 *
	 * @param array<int, string> $columns The table's columns.
	 *
	 * @return ScanColumns
	 */
	public static function of(array $columns): ScanColumns {
		return new ScanColumns(
			tableColumns: static fn (string $table): array => $columns,
			mayRead: static fn (Schema $schema, string $property): bool => true
		);
	}

	/**
	 * A schema with these string properties.
	 *
	 * @param string ...$properties The property names.
	 *
	 * @return Schema
	 */
	public static function schema(string ...$properties): Schema {
		$schema = new Schema();
		$schema->setProperties(array_fill_keys($properties, ['type' => 'string']));

		return $schema;
	}
}
