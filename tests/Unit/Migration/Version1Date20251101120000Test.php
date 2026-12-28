<?php

/**
 * Unit tests for Version1Date20251101120000: the applications table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251101120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The applications table is created once, with its lookup indexes and quota columns.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20251101120000
 */
class Version1Date20251101120000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_applications';

	/**
	 * Columns added, name => options with the type under `type`.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $columns = [];

	/**
	 * Plain indexes added, name => columns.
	 *
	 * @var array<string, list<string>>
	 */
	private array $indexes = [];

	/**
	 * The info lines written.
	 *
	 * @var list<string>
	 */
	private array $lines = [];

	/**
	 * Run the step on a schema with or without the table.
	 *
	 * @param bool   $exists Whether the table exists.
	 * @param object $table  The table the schema creates.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null}
	 */
	private function migrate(bool $exists, object $table): array {
		$creates = $this->once();
		if ($exists === true) {
			$creates = $this->never();
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with(self::TABLE)->willReturn($exists);
		$schema->expects($creates)->method('createTable')->with(self::TABLE)->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $line): void {
			$this->lines[] = $line;
		});

		return [$schema, (new Version1Date20251101120000())->changeSchema($output, static fn () => $schema, [])];
	}

	private function recordingTable(): object {
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options = []) {
			$this->columns[$name] = ['type' => $type] + $options;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $index) use ($table) {
			$this->indexes[$index] = $cols;
			return $table;
		});
		$table->expects($this->never())->method('addUniqueIndex');

		return $table;
	}

	public function testTheApplicationsTableIsCreatedWithItsLookupIndexes(): void {
		$table = $this->recordingTable();
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);

		[$schema, $result] = $this->migrate(exists: false, table: $table);

		$this->assertSame($schema, $result);
		$this->assertCount(16, $this->columns);
		$this->assertTrue($this->columns['active']['default']);
		$this->assertFalse($this->columns['storage_quota']['notnull']);
		$this->assertFalse($this->columns['bandwidth_quota']['notnull']);
		$this->assertFalse($this->columns['request_quota']['notnull']);
		$this->assertTrue($this->columns['uuid']['notnull']);
		$this->assertSame(
			[
				'applications_uuid_index'         => ['uuid'],
				'applications_name_index'         => ['name'],
				'applications_organisation_index' => ['organisation'],
				'applications_owner_index'        => ['owner'],
				'applications_active_index'       => ['active'],
			],
			$this->indexes
		);
		$this->assertContains('✅ Created openregister_applications table', $this->lines);
		$this->assertNotContains('ℹ️  Applications table already exists, skipping...', $this->lines);
	}

	public function testAPresentTableIsLeftAloneAndSaysSo(): void {
		[$schema, $result] = $this->migrate(exists: true, table: $this->createTableMock());

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->columns);
		$this->assertSame(['🔧 Creating applications table...', 'ℹ️  Applications table already exists, skipping...'], $this->lines);
	}
}
