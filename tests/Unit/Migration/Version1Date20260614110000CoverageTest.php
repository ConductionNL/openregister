<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260614110000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Creates the sync records table, one row per external record a sync run saw, indexed by run, source status and external id, only when it is missing.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260614110000
 */
final class Version1Date20260614110000CoverageTest extends TestCase {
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

		return (new Version1Date20260614110000())->changeSchema($output, static fn () => $schema, []);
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
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => $hasTable && $t === 'openregister_sync_records');
		if ($hasTable === true) {
			$schema->expects($this->never())->method('createTable');
		} else {
			$schema->expects($this->once())->method('createTable')->with('openregister_sync_records')->willReturn($table);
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
				'add uuid ' . Types::STRING . ' {"notnull":true,"length":36}',
				'add source_id ' . Types::BIGINT . ' {"notnull":true,"unsigned":true}',
				'add execution_id ' . Types::STRING . ' {"notnull":true,"length":36}',
				'add external_id ' . Types::STRING . ' {"notnull":false,"length":255}',
				'add status ' . Types::STRING . ' {"notnull":true,"length":32,"default":"pending"}',
				'add object_uuid ' . Types::STRING . ' {"notnull":false,"length":36}',
				'add content_hash ' . Types::STRING . ' {"notnull":false,"length":64}',
				'add raw_data ' . Types::TEXT . ' {"notnull":false}',
				'add error_message ' . Types::TEXT . ' {"notnull":false}',
				'add attempts ' . Types::INTEGER . ' {"notnull":true,"default":0,"unsigned":true}',
				'add organisation ' . Types::STRING . ' {"notnull":false,"length":36}',
				'add created ' . Types::DATETIME . ' {"notnull":true}',
				'add updated ' . Types::DATETIME . ' {"notnull":true}',
				'primary id',
				'unique idx_syncrec_uuid uuid',
				'index idx_syncrec_exec execution_id',
				'index idx_syncrec_src_status source_id,status',
				'index idx_syncrec_src_ext source_id,external_id',
			],
			$this->changes
		);
		$this->assertSame(['Created openregister_sync_records table'], $this->lines);
	}
}
