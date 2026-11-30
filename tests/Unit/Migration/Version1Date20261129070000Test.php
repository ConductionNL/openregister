<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261129070000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;

/**
 * The audit trail gets a covering index for its totals per register and schema.
 *
 * The dashboard and the registers list group COUNT(id) and SUM(size) by
 * register and schema; (register, schema, size) answers that from the index
 * alone (31 ms -> 5 ms on 27,000 rows, MariaDB).
 *
 * @spec openspec/changes/archive/2026-11-30-audit-totals-read-from-a-covering-index/tasks.md#task-1
 */
class Version1Date20261129070000Test extends TestCase {
	use SchemaTableMockTrait;


	/**
	 * A table without the index gets it, on (register, schema, size) in that order.
	 *
	 * @return void
	 */
	public function testItAddsTheCoveringIndex(): void {
		$added = [];

		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->method('hasIndex')->willReturn(false);
		$table->method('addIndex')->willReturnCallback(
			function (array $columns, string $name) use (&$added, $table) {
				$added[$name] = $columns;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_audit_trails')->willReturn(true);
		$schema->method('getTable')->with('openregister_audit_trails')->willReturn($table);

		$step   = new Version1Date20261129070000();
		$result = $step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame(['or_audit_reg_schema_size' => ['register', 'schema', 'size']], $added);
		// Nextcloud refuses index names over 30 characters on Oracle.
		$this->assertLessThanOrEqual(30, strlen((string)array_key_first($added)));
	}//end testItAddsTheCoveringIndex()

	/**
	 * Run twice: the second run finds the index and adds nothing.
	 *
	 * @return void
	 */
	public function testASecondRunChangesNothing(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->method('hasIndex')->willReturnCallback(
			static fn (string $name): bool => $name === 'or_audit_reg_schema_size'
		);
		$table->expects($this->never())->method('addIndex');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		$step = new Version1Date20261129070000();
		$this->assertSame($schema, $step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}//end testASecondRunChangesNothing()

	/**
	 * A table that lacks one of the three columns is left alone rather than failing the upgrade.
	 *
	 * @return void
	 */
	public function testATableWithoutTheColumnsIsSkipped(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $name === 'register');
		$table->method('hasIndex')->willReturn(false);
		$table->expects($this->never())->method('addIndex');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		$step = new Version1Date20261129070000();
		$this->assertSame($schema, $step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}//end testATableWithoutTheColumnsIsSkipped()

	/**
	 * No audit table (a fresh install creates it in an earlier step): nothing to do.
	 *
	 * @return void
	 */
	public function testAMissingTableIsSkipped(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$step = new Version1Date20261129070000();
		$this->assertSame($schema, $step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}//end testAMissingTableIsSkipped()
}//end class
