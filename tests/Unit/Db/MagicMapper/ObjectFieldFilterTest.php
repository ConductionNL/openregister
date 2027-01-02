<?php

/**
 * ObjectFieldFilterTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\ObjectFieldColumn;
use OCA\OpenRegister\Db\MagicMapper\ObjectFieldFilter;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An object-field filter refers to its column under the `t.` alias, and is not translatable unless told so.
 */
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\ObjectFieldFilter::class)]
class ObjectFieldFilterTest extends TestCase {

	public function testTheColumnIsReferencedUnderTheTableAlias(): void {
		$filter = new ObjectFieldFilter(
			qb: $this->createMock(IQueryBuilder::class),
			column: new ObjectFieldColumn(name: 'status', propertyType: 'string'),
			isPostgres: true
		);

		$this->assertSame('t.status', $filter->columnRef());
		$this->assertFalse($filter->translatable);
	}//end testTheColumnIsReferencedUnderTheTableAlias()

	public function testATranslatableFilterSaysSo(): void {
		$filter = new ObjectFieldFilter(
			qb: $this->createMock(IQueryBuilder::class),
			column: new ObjectFieldColumn(name: 'title', propertyType: 'string', translatable: true),
			isPostgres: false
		);

		$this->assertTrue($filter->translatable);
		$this->assertSame('t.title', $filter->columnRef());
	}//end testATranslatableFilterSaysSo()
}//end class
