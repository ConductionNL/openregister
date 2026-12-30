<?php

/**
 * Version1Date20250410070338 creates the configurations table and gives schemas and registers their authorization column.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/upgrade-performance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCP\DB\Schema\IColumn;
use OCP\DB\Schema\ITable;
use OCA\OpenRegister\Migration\Version1Date20250410070338;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

final class Version1Date20250410070338Test extends TestCase {
	/**
	 * Run the migration on a schema that already has the configurations table.
	 *
	 * @param bool                                      $hasAuthorization Whether schemas and registers already have the column.
	 * @param array<int, array{0: string, 1: string, 2: string, 3: array<string, mixed>}> $calls Receives each addColumn call.
	 *
	 * @return void
	 */
	private function migrate(bool $hasAuthorization, array &$calls): void {
		$tables = [];
		foreach (['openregister_schemas', 'openregister_registers'] as $name) {
			$table = $this->createMock(ITable::class);
			$table->method('hasColumn')->willReturn($hasAuthorization);
			$table->method('addColumn')->willReturnCallback(
				function (string $column, string $type, array $options = []) use (&$calls, $name) {
					$calls[] = [$name, $column, $type, $options];
					return $this->createMock(IColumn::class);
				}
			);
			$tables[$name] = $table;
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->expects($this->never())->method('createTable');
		$schema->method('getTable')->willReturnCallback(static fn (string $name) => $tables[$name]);

		(new Version1Date20250410070338())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}

	public function testSchemasAndRegistersGainTheirMissingColumns(): void {
		$calls = [];
		$this->migrate(hasAuthorization: false, calls: $calls);

		$this->assertSame(
			[
				['openregister_schemas', 'authorization', Types::JSON, ['notnull' => false]],
				['openregister_schemas', 'icon', 'string', ['notnull' => false, 'length' => 255]],
				['openregister_registers', 'authorization', Types::JSON, ['notnull' => false]],
			],
			$calls
		);
	}

	public function testTablesThatHaveTheColumnAreLeftAlone(): void {
		$calls = [];
		$this->migrate(hasAuthorization: true, calls: $calls);

		$this->assertSame([], $calls);
	}
}
