<?php

/**
 * Unit tests for Version1Date20260430180000.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260430180000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The register, schema and object columns and their indexes on the entity relations table.
 */
class Version1Date20260430180000Test extends TestCase {
	use SchemaTableMockTrait;

	/** @var list<array<int, mixed>> what was added, in order */
	private array $added = [];

	/**
	 * A schema whose entity relations table has the given columns and indexes.
	 *
	 * @param list<string> $columns The columns present.
	 * @param list<string> $indexes The indexes present.
	 */
	private function schemaWith(array $columns, array $indexes): ISchemaWrapper&MockObject {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) {
			$this->added[] = ['column', $name, $type, $options];
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $name) use ($table) {
			$this->added[] = ['index', $name, $cols];
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_entity_relations')->willReturn(true);
		$schema->method('getTable')->with('openregister_entity_relations')->willReturn($table);
		return $schema;
	}

	public function testAnOldTableGetsTheColumnsThenTheIndexes(): void {
		$schema = $this->schemaWith([], []);

		$this->assertSame($schema, (new Version1Date20260430180000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
		$string = ['notnull' => false, 'length' => 64];
		$this->assertSame(
			[
				['column', 'register_id', Types::STRING, $string],
				['column', 'schema_id', Types::STRING, $string],
				['column', 'object_uuid', Types::STRING, $string],
				['index', 'idx_relations_register_schema', ['register_id', 'schema_id']],
				['index', 'idx_relations_object_uuid', ['object_uuid']],
			],
			$this->added
		);
	}

	public function testOnlyWhatIsMissingIsAdded(): void {
		$schema = $this->schemaWith(['register_id', 'object_uuid'], ['idx_relations_register_schema']);

		(new Version1Date20260430180000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame(
			[
				['column', 'schema_id', Types::STRING, ['notnull' => false, 'length' => 64]],
				['index', 'idx_relations_object_uuid', ['object_uuid']],
			],
			$this->added
		);
	}

	public function testWithoutTheTableNothingHappens(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260430180000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
