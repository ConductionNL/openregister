<?php

/**
 * Unit tests for Version1Date20251102140000: the views table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251102140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The views table is created once, with its owner and default indexes.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20251102140000
 */
class Version1Date20251102140000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_views';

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

		return [$schema, (new Version1Date20251102140000())->changeSchema($output, static fn () => $schema, [])];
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

	public function testTheViewsTableIsCreatedWithItsOwnerIndexes(): void {
		$table = $this->recordingTable();
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);

		[$schema, $result] = $this->migrate(exists: false, table: $table);

		$this->assertSame($schema, $result);
		$this->assertSame(
			['id', 'uuid', 'name', 'description', 'owner', 'is_public', 'is_default', 'query', 'favored_by', 'created', 'updated'],
			array_keys($this->columns)
		);
		$this->assertFalse($this->columns['is_public']['default']);
		$this->assertFalse($this->columns['is_default']['default']);
		$this->assertTrue($this->columns['query']['notnull']);
		$this->assertSame(64, $this->columns['owner']['length']);
		$this->assertSame(
			[
				'views_uuid_index'          => ['uuid'],
				'views_owner_index'         => ['owner'],
				'views_public_index'        => ['is_public'],
				'views_default_index'       => ['is_default'],
				'views_owner_default_index' => ['owner', 'is_default'],
			],
			$this->indexes
		);
		$this->assertContains('✅ Created openregister_views table', $this->lines);
		$this->assertNotContains('ℹ️  Views table already exists, skipping...', $this->lines);
	}

	public function testAPresentTableIsLeftAloneAndSaysSo(): void {
		[$schema, $result] = $this->migrate(exists: true, table: $this->createTableMock());

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->columns);
		$this->assertSame(['🔧 Creating views table...', 'ℹ️  Views table already exists, skipping...'], $this->lines);
	}
}
