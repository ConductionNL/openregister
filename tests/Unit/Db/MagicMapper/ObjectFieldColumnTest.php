<?php

/**
 * Tests for ObjectFieldColumn and how ObjectFieldFilter reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\ObjectFieldColumn;
use OCA\OpenRegister\Db\MagicMapper\ObjectFieldFilter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ObjectFieldColumn::class)]
final class ObjectFieldColumnTest extends TestCase {

	/**
	 * A column is not translatable unless it says so.
	 *
	 * @return void
	 */
	public function testAColumnIsNotTranslatableByDefault(): void {
		$column = new ObjectFieldColumn(name: 'amount', propertyType: 'number');

		$this->assertSame('amount', $column->name);
		$this->assertSame('number', $column->propertyType);
		$this->assertFalse($column->translatable);
	}//end testAColumnIsNotTranslatableByDefault()

	/**
	 * The field filter reads the column's name, type and translatable flag, and keeps the platform flag apart.
	 *
	 * @return void
	 */
	public function testTheFilterReadsItsColumn(): void {
		$filter = new ObjectFieldFilter(
			qb: $this->createMock(IQueryBuilder::class),
			column: new ObjectFieldColumn(name: 'title', propertyType: 'string', translatable: true),
			isPostgres: false
		);

		$this->assertSame('title', $filter->columnName);
		$this->assertSame('string', $filter->propertyType);
		$this->assertTrue($filter->translatable);
		$this->assertFalse($filter->isPostgres);
	}//end testTheFilterReadsItsColumn()
}//end class
