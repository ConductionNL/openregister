<?php

/**
 * Tests for the config readers of the database object source.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/dbal-virtual-registers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectSource\DbalSourceConfig;
use PHPUnit\Framework\TestCase;

/**
 * Each reader answers from its config block alone.
 */
final class DbalSourceConfigTest extends TestCase {

	/**
	 * A single id column wins over a composite list; an empty config is list-only.
	 *
	 * @return void
	 */
	public function testSingleIdColumnWinsOverCompositeList(): void {
		$config = new DbalSourceConfig();
		$this->assertSame(['id'], $config->idColumns(config: ['idColumn' => 'id', 'idColumns' => ['a', 'b']]));
		$this->assertSame(['a', '2'], $config->idColumns(config: ['idColumns' => ['x' => 'a', 'y' => 2]]));
		$this->assertSame([], $config->idColumns(config: ['idColumn' => '']));
	}//end testSingleIdColumnWinsOverCompositeList()

	/**
	 * A composite id splits over its columns; a missing part is empty.
	 *
	 * @return void
	 */
	public function testIdPairsAndRowId(): void {
		$config = new DbalSourceConfig();
		$this->assertSame([['id', 'a::b']], $config->idPairs(idColumns: ['id'], id: 'a::b'));

		$composite = $config->rowId(row: ['a' => 1, 'b' => 'x'], config: ['idColumns' => ['a', 'b']]);
		$this->assertNotNull($composite);
		$pairs = $config->idPairs(idColumns: ['a', 'b'], id: $composite);
		$this->assertSame([['a', '1'], ['b', 'x']], $pairs);
		$this->assertSame([['a', '1'], ['b', '']], $config->idPairs(idColumns: ['a', 'b'], id: '1'));
		$this->assertNull($config->rowId(row: ['a' => 1], config: []));
	}//end testIdPairsAndRowId()

	/**
	 * Table, query backing and the filterable allowlist come from the config.
	 *
	 * @return void
	 */
	public function testTableQueryAndFilterable(): void {
		$config = new DbalSourceConfig();
		$this->assertSame('people', $config->table(config: ['table' => 'people']));
		$this->assertSame('', $config->table(config: []));
		$this->assertTrue($config->isQueryBacked(config: ['query' => 'SELECT 1']));
		$this->assertFalse($config->isQueryBacked(config: ['query' => '  ']));
		$this->assertSame(['a', 'c'], $config->filterableColumns(columns: ['a', 'b', 'c'], config: ['nonFilterable' => ['b']]));
		$this->assertSame(['a'], $config->filterableColumns(columns: ['a'], config: ['nonFilterable' => 'b']));
	}//end testTableQueryAndFilterable()

	/**
	 * Relation and array properties are not columns.
	 *
	 * @return void
	 */
	public function testScalarColumns(): void {
		$schema = $this->createMock(Schema::class);
		$schema->method('getProperties')->willReturn([
			'name'  => ['type' => 'string'],
			'tags'  => ['type' => 'array'],
			'owner' => ['type' => 'object', 'items' => []],
			'bad'   => 'string',
			'age'   => [],
		]);
		$this->assertSame(['name', 'age'], (new DbalSourceConfig())->scalarColumns(schema: $schema));
	}//end testScalarColumns()
}//end class
