<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261205150000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Creates the object index table (uuid, slug, uri and the register and schema it lives in) with its lookups, only when it is missing.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261205150000
 */
final class Version1Date20261205150000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Changes made, in order.
	 *
	 * @var array<int, string>
	 */
	private array $changes = [];

	/** @var array<int, string> Lines the migration reported. */
	private array $lines = [];

	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->lines[] = $message;
		});

		return (new Version1Date20261205150000())->changeSchema($output, static fn () => $schema, []);
	}

	private function schema(bool $hasTable): ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options=[]) {
			$this->changes[] = 'add ' . $name . ' ' . $type . ' ' . json_encode($options);
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($table) {
			$this->changes[] = 'primary ' . implode(',', $columns);
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $name=null) use ($table) {
			$this->changes[] = 'index ' . $name . ' ' . implode(',', $columns);
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, ?string $name=null) use ($table) {
			$this->changes[] = 'unique ' . $name . ' ' . implode(',', $columns);
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => $hasTable && $t === 'openregister_object_index');
		if ($hasTable === true) {
			$schema->expects($this->never())->method('createTable');
		} else {
			$schema->expects($this->once())->method('createTable')->with('openregister_object_index')->willReturn($table);
		}
		return $schema;
	}

	public function testAnExistingTableIsLeftAlone(): void {
		$schema = $this->schema(hasTable: true);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame([], $this->changes);
		$this->assertSame([], $this->lines);
	}

	public function testTheTableIsCreatedWithItsColumnsKeyAndIndexes(): void {
		$schema = $this->schema(hasTable: false);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame(
			[
				'add id ' . Types::BIGINT . ' {"autoincrement":true,"notnull":true,"unsigned":true}',
				'add uuid ' . Types::STRING . ' {"notnull":true,"length":40}',
				'add slug ' . Types::STRING . ' {"notnull":false,"length":255}',
				'add uri ' . Types::TEXT . ' {"notnull":false}',
				'add register_id ' . Types::BIGINT . ' {"notnull":true}',
				'add schema_id ' . Types::BIGINT . ' {"notnull":true}',
				'add deleted_at ' . Types::DATETIME . ' {"notnull":false}',
				'primary id',
				'index or_objidx_uuid uuid',
				'index or_objidx_slug slug',
				'index or_objidx_table register_id,schema_id',
			],
			$this->changes
		);
		$this->assertSame(['Created openregister_object_index table'], $this->lines);
	}
}
