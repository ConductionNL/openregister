<?php

/**
 * Unit tests for Version002003000Date20251013000000: the vectors table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version002003000Date20251013000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The vectors table is created once, with its entity, chunk, model and age indexes.
 *
 * @covers \OCA\OpenRegister\Migration\Version002003000Date20251013000000
 */
class Version002003000Date20251013000000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_vectors';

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

		return [$schema, (new Version002003000Date20251013000000())->changeSchema($output, static fn () => $schema, [])];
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

	public function testTheVectorsTableIsCreatedWithItsLookupIndexes(): void {
		$table = $this->recordingTable();
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);

		[$schema, $result] = $this->migrate(exists: false, table: $table);

		$this->assertSame($schema, $result);
		$this->assertCount(12, $this->columns);
		$this->assertSame('blob', $this->columns['embedding']['type']);
		$this->assertTrue($this->columns['embedding']['notnull']);
		$this->assertSame(0, $this->columns['chunk_index']['default']);
		$this->assertSame(1, $this->columns['total_chunks']['default']);
		$this->assertSame(50, $this->columns['entity_type']['length']);
		$this->assertSame(
			[
				'openreg_vec_entity_idx'  => ['entity_type', 'entity_id'],
				'openreg_vec_chunk_idx'   => ['entity_id', 'chunk_index'],
				'openreg_vec_model_idx'   => ['embedding_model'],
				'openreg_vec_created_idx' => ['created_at'],
			],
			$this->indexes
		);
		$this->assertSame(['Created table openregister_vectors for vector embeddings'], $this->lines);
	}

	public function testAPresentTableIsLeftAloneAndSaysSo(): void {
		[$schema, $result] = $this->migrate(exists: true, table: $this->createTableMock());

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->columns);
		$this->assertSame(['Table openregister_vectors already exists'], $this->lines);
	}
}
