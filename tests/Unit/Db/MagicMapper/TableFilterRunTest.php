<?php

/**
 * TableFilterRunTest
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

use OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun;
use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A table filter run and a condition SQL run filter the schema of the table they read, and a read table scopes its
 * organisations by its register and its schema's id.
 */
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\TableFilterRun::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\ConditionSqlRun::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicReadTable::class)]
class TableFilterRunTest extends TestCase {

	public function testBothRunsReadTheSchemaOfTheirTable(): void {
		$schema = new Schema();
		$table  = new MagicReadTable(schema: $schema, registerId: 3, tableName: 'openregister_table_3_12');

		$this->assertSame($schema, (new TableFilterRun(qb: $this->createMock(IQueryBuilder::class), query: ['status' => 'open'], table: $table))->schema());
		$this->assertSame($schema, (new ConditionSqlRun(query: [], table: $table, connection: new \stdClass(), isPostgres: false))->schema());
	}//end testBothRunsReadTheSchemaOfTheirTable()

	public function testTheReadTableScopesByItsRegisterAndSchemaId(): void {
		$schema = new Schema();
		$schema->setId(12);

		$scope = (new MagicReadTable(schema: $schema, registerId: 3))->organisationScopeTable();

		$this->assertSame(3, $scope->registerId);
		$this->assertSame(12, $scope->schemaId);
	}//end testTheReadTableScopesByItsRegisterAndSchemaId()
}//end class
