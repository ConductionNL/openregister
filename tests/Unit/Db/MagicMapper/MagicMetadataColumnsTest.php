<?php

/**
 * MagicMetadataColumnsTest: the metadata columns are read from their JSON file.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMetadataColumns;
use PHPUnit\Framework\TestCase;

/**
 * The column table that every magic table carries.
 */
class MagicMetadataColumnsTest extends TestCase {

	/**
	 * Every definition is keyed by its own column name, which starts with an underscore.
	 *
	 * @return void
	 */
	public function testEveryColumnIsKeyedByItsOwnName(): void {
		$columns = MagicMetadataColumns::all();

		$this->assertGreaterThan(expected: 20, actual: count(value: $columns));
		foreach ($columns as $key => $definition) {
			$this->assertSame(expected: $key, actual: $definition['name']);
			$this->assertStringStartsWith(prefix: '_', string: $key);
			$this->assertIsString(actual: $definition['type']);
			$this->assertIsBool(actual: $definition['nullable']);
		}
	}//end testEveryColumnIsKeyedByItsOwnName()

	/**
	 * The identity columns keep their exact definitions.
	 *
	 * @return void
	 */
	public function testTheIdentityColumnsKeepTheirDefinitions(): void {
		$columns = MagicMetadataColumns::all();

		$id = ['name' => '_id', 'type' => 'bigint', 'nullable' => false, 'autoincrement' => true, 'primary' => true];
		$this->assertSame(expected: $id, actual: $columns['_id']);
		$uuid = ['name' => '_uuid', 'type' => 'string', 'length' => 40, 'nullable' => false, 'unique' => true, 'index' => true];
		$this->assertSame(expected: $uuid, actual: $columns['_uuid']);
		$this->assertSame(expected: '_id', actual: array_key_first(array: $columns));
	}//end testTheIdentityColumnsKeepTheirDefinitions()

	/**
	 * A second read returns the same table.
	 *
	 * @return void
	 */
	public function testASecondReadReturnsTheSameTable(): void {
		$this->assertSame(expected: MagicMetadataColumns::all(), actual: MagicMetadataColumns::all());
	}//end testASecondReadReturnsTheSameTable()
}//end class
