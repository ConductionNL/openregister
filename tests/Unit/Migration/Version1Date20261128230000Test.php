<?php

/**
 * Version1Date20261128230000Test: a source without a database URL can be saved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261128230000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Schema\IColumn;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20261128230000: database_url on openregister_sources becomes nullable.
 *
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md#requirement-the-system-must-support-configurable-sync-source-definitions-with-connection-details-authentication-and-scheduling
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20261128230000::class)]
class Version1Date20261128230000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testANotNullDatabaseUrlBecomesNullable(): void {
		$column = $this->createMock(IColumn::class);
		$column->method('getNotnull')->willReturn(true);
		$column->expects($this->once())->method('setNotnull')->with(false);

		$schema = $this->schema(hasTable: true, table: $this->tableWith(column: $column));

		$this->assertSame($schema, $this->change(schema: $schema));
	}

	public function testANullableDatabaseUrlIsLeftAlone(): void {
		$column = $this->createMock(IColumn::class);
		$column->method('getNotnull')->willReturn(false);
		$column->expects($this->never())->method('setNotnull');

		$schema = $this->schema(hasTable: true, table: $this->tableWith(column: $column));

		$this->assertSame($schema, $this->change(schema: $schema));
	}

	public function testAnInstallWithoutTheTableIsLeftAlone(): void {
		$table = $this->createTableMock();
		$table->expects($this->never())->method('getColumn');
		$schema = $this->schema(hasTable: false, table: $table);

		$this->assertSame($schema, $this->change(schema: $schema));
	}

	private function tableWith(IColumn $column): object {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('database_url')->willReturn(true);
		$table->method('getColumn')->with('database_url')->willReturn($column);
		return $table;
	}

	private function change(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version1Date20261128230000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	private function schema(bool $hasTable, object $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_sources')->willReturn($hasTable);
		$expected = $this->never();
		if ($hasTable === true) {
			$expected = $this->atLeastOnce();
		}

		$schema->expects($expected)->method('getTable')->with('openregister_sources')->willReturn($table);
		return $schema;
	}
}
