<?php

/**
 * HierarchyParentScopeTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\HierarchyParentScope;
use OCA\OpenRegister\Db\MagicMapper\TableSearch;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\TestCase;

/**
 * The parent column of a root read, and the table it reads.
 */
class HierarchyParentScopeTest extends TestCase {

	public function testItKeepsTheColumnAndTheTableRead(): void {
		$search = self::search();
		$scope  = new HierarchyParentScope(column: 't."parent"', tableSearch: $search);

		$this->assertSame('t."parent"', $scope->column);
		$this->assertSame($search, $scope->tableSearch);
	}

	public function testTheReadTableNamesTheSchemaTheRegisterAndTheTable(): void {
		$search = self::search();
		$table  = (new HierarchyParentScope(column: 't."parent"', tableSearch: $search))->readTable();

		$this->assertSame($search->table->schema, $table->schema);
		$this->assertSame(2, $table->registerId);
		$this->assertSame('or_r2_s5', $table->tableName);
	}

	private static function search(): TableSearch {
		$register = new Register();
		$register->setId(2);
		$schema = new Schema();
		$schema->setId(5);
		return new TableSearch(table: new RegisterSchema(register: $register, schema: $schema), tableName: 'or_r2_s5');
	}
}
