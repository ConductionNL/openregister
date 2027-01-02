<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: CalculationWalk (fail, dependOn
 * per current name), LifecycleColumns::lacks (strict), FlowSelection::columnValues
 * (null and empty dropped), RawObjectFieldFilter (quote, quoteList) and
 * OrganisationBoundary::scopeTable.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Flow\FlowColumns;
use OCA\OpenRegister\Db\Flow\FlowSelection;
use OCA\OpenRegister\Db\MagicMapper\LifecycleColumns;
use OCA\OpenRegister\Db\MagicMapper\OrganisationBoundary;
use OCA\OpenRegister\Db\MagicMapper\ObjectFieldColumn;
use OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter;
use OCA\OpenRegister\Service\Calculation\CalculationWalk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\CalculationWalk::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\LifecycleColumns::class)]
#[CoversClass(\OCA\OpenRegister\Db\Flow\FlowSelection::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\RawObjectFieldFilter::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationBoundary::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\OrganisationScopeTable::class)]
final class WalkColumnsAndSelectionObjectsTest extends TestCase {

	public function testCalculationWalkCollectsErrorsAndDepsPerName(): void {
		$walk = new CalculationWalk(propKeys: ['a'], referenceKeys: [], aggregateRefKeys: []);

		$walk->name = 'total';
		$walk->dependOn('price');
		$walk->dependOn('amount');
		$walk->name = 'vat';
		$walk->dependOn('total');
		$walk->fail('cycle', 'total depends on itself');

		$this->assertSame(['total' => ['price', 'amount'], 'vat' => ['total']], $walk->deps);
		$this->assertSame([['code' => 'cycle', 'message' => 'total depends on itself']], $walk->errors);
	}//end testCalculationWalkCollectsErrorsAndDepsPerName()

	public function testLifecycleColumnsLacksIsStrict(): void {
		$columns = new LifecycleColumns(prefix: '_', missing: ['_deleted', '1']);

		$this->assertTrue($columns->lacks('_deleted'));
		$this->assertFalse($columns->lacks('_published'));
		$this->assertFalse((new LifecycleColumns(prefix: '_', missing: [1]))->lacks('1'));
		$this->assertFalse((new LifecycleColumns(prefix: '_'))->lacks('_deleted'));
	}//end testLifecycleColumnsLacksIsStrict()

	public function testFlowSelectionColumnValuesDropsNullAndEmpty(): void {
		$this->assertSame(
			['app' => 'dossiq', 'organisation' => 'org-1'],
			(new FlowSelection(columns: new FlowColumns(app: 'dossiq', applicationSlug: '', organisation: 'org-1'), enabled: true))->columnValues()
		);
		$this->assertSame(['application_slug' => '0'], (new FlowSelection(columns: new FlowColumns(applicationSlug: '0')))->columnValues());
		$this->assertSame([], (new FlowSelection())->columnValues());
	}//end testFlowSelectionColumnValuesDropsNullAndEmpty()

	public function testRawObjectFieldFilterQuotesThroughTheConnection(): void {
		$connection = new class {
			public function quote(string $value): string {
				return "'" . str_replace("'", "''", $value) . "'";
			}
		};
		$filter = new RawObjectFieldFilter(column: new ObjectFieldColumn(name: '"status"', propertyType: 'string'), connection: $connection, isPostgres: true);

		$this->assertSame("'O''Brien'", $filter->quote("O'Brien"));
		$this->assertSame("'4'", $filter->quote(4));
		$this->assertSame("'a', 'b', '3'", $filter->quoteList(['a', 'b', 3]));
		$this->assertSame('', $filter->quoteList([]));
	}//end testRawObjectFieldFilterQuotesThroughTheConnection()

	public function testOrganisationBoundaryScopeTable(): void {
		$table = (new OrganisationBoundary(registerId: 3, schemaId: 9, withOrgless: true))->scopeTable();

		$this->assertSame(3, $table->registerId);
		$this->assertSame(9, $table->schemaId);

		$open = (new OrganisationBoundary(registerId: null, schemaId: null))->scopeTable();
		$this->assertNull($open->registerId);
		$this->assertNull($open->schemaId);
	}//end testOrganisationBoundaryScopeTable()
}//end class
