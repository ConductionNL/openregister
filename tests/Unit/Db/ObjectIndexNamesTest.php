<?php

/**
 * Unit tests for ObjectIndexNames, the table name, config keys and magic table ids of the object index.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Db\ObjectIndexNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The names stay what the stored table and config keys are called, and the mapper keeps the same values.
 */
#[CoversClass(ObjectIndexNames::class)]
class ObjectIndexNamesTest extends TestCase {

	/**
	 * Table names and the register and schema ids read from them.
	 *
	 * @return array<string, array{0: string, 1: array{0: int, 1: int}|null}>
	 */
	public static function tableNames(): array {
		return [
			'a magic table'           => ['openregister_table_12_345', [12, 345]],
			'prefixed, so not bare'   => ['oc_openregister_table_1_2', null],
			'the index table itself'  => ['openregister_object_index', null],
			'a suffix after the ids'  => ['openregister_table_1_2_backup', null],
			'a non-numeric schema id' => ['openregister_table_1_x', null],
		];
	}//end tableNames()

	/**
	 * A bare magic table name gives its register and schema ids; any other name gives null.
	 *
	 * @param string                      $tableName The table name.
	 * @param array{0: int, 1: int}|null $expected  The ids, or null.
	 *
	 * @return void
	 */
	#[DataProvider('tableNames')]
	public function testTableIdsReadsTheIdsOfABareMagicTableName(string $tableName, ?array $expected): void {
		$this->assertSame(expected: $expected, actual: ObjectIndexNames::tableIds(tableName: $tableName));
	}//end testTableIdsReadsTheIdsOfABareMagicTableName()

	/**
	 * The stored names do not change, and the mapper's constants and tableIds() answer the same.
	 *
	 * @return void
	 */
	public function testTheMapperKeepsTheSameNames(): void {
		$this->assertSame(expected: 'openregister_object_index', actual: ObjectIndexNames::TABLE);
		$this->assertSame(expected: 'object_index_complete', actual: ObjectIndexNames::COMPLETE_KEY);
		$this->assertSame(expected: 'object_index_reads', actual: ObjectIndexNames::READS_KEY);
		$this->assertSame(expected: 'object_index_backfill_cursor', actual: ObjectIndexNames::CURSOR_KEY);
		$this->assertSame(expected: ObjectIndexNames::TABLE, actual: ObjectIndexMapper::TABLE);
		$this->assertSame(expected: ObjectIndexNames::COMPLETE_KEY, actual: ObjectIndexMapper::COMPLETE_KEY);
		$this->assertSame(expected: ObjectIndexNames::READS_KEY, actual: ObjectIndexMapper::READS_KEY);
		$this->assertSame(expected: ObjectIndexNames::CURSOR_KEY, actual: ObjectIndexMapper::CURSOR_KEY);
		$this->assertSame(expected: [3, 4], actual: ObjectIndexMapper::tableIds(tableName: 'openregister_table_3_4'));
	}//end testTheMapperKeepsTheSameNames()
}//end class
