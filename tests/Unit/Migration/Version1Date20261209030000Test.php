<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261209030000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Creates the import provenance table, one row per imported source record and unique per register, schema, provider and source id, only when it is missing.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261209030000
 */
final class Version1Date20261209030000Test extends TestCase {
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

		return (new Version1Date20261209030000())->changeSchema($output, static fn () => $schema, []);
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
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => $hasTable && $t === 'openregister_import_provenance');
		if ($hasTable === true) {
			$schema->expects($this->never())->method('createTable');
		} else {
			$schema->expects($this->once())->method('createTable')->with('openregister_import_provenance')->willReturn($table);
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
				'add register_id ' . Types::BIGINT . ' {"notnull":true,"unsigned":true}',
				'add schema_id ' . Types::BIGINT . ' {"notnull":true,"unsigned":true}',
				'add provider ' . Types::STRING . ' {"notnull":true,"length":64}',
				'add source_identifier ' . Types::STRING . ' {"notnull":true,"length":255}',
				'add object_uuid ' . Types::STRING . ' {"notnull":true,"length":36}',
				'add created ' . Types::DATETIME . ' {"notnull":true}',
				'primary id',
				'unique or_impprov_src_uniq register_id,schema_id,provider,source_identifier',
				'index or_impprov_obj_idx object_uuid',
			],
			$this->changes
		);
		$this->assertSame(['Created openregister_import_provenance'], $this->lines);
	}
}
