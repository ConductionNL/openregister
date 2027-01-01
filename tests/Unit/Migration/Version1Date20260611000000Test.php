<?php

/**
 * Version1Date20260611000000: the anonymisation log table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/office-document-sanitization/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\TableBlueprint;
use OCA\OpenRegister\Migration\Version1Date20260611000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The anonymisation log table gets exactly its columns, its primary key and
 * its five indexes, and an existing table is left alone.
 */
#[CoversClass(Version1Date20260611000000::class)]
#[UsesClass(TableBlueprint::class)]
class Version1Date20260611000000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Every addColumn call: [name, type, options].
	 *
	 * @var list<array{0: string, 1: string, 2: array<string, mixed>}>
	 */
	private array $columns = [];

	/**
	 * Every index call: [method, columns, name].
	 *
	 * @var list<array{0: string, 1: list<string>, 2: string}>
	 */
	private array $indexes = [];

	/**
	 * The primary key columns.
	 *
	 * @var list<list<string>>
	 */
	private array $primary = [];

	public function testOnAnEmptySchemaTheLogTableIsCreatedWithItsColumnsAndIndexes(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with('openregister_anonymisation_log')
			->willReturnCallback(fn () => $this->recordingTable());

		$result = (new Version1Date20260611000000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame(
			[
				['id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				['file_id', Types::BIGINT, ['notnull' => true]],
				['object_uuid', Types::STRING, ['notnull' => false, 'length' => 36, 'default' => null]],
				['register_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
				['schema_id', Types::BIGINT, ['notnull' => false, 'unsigned' => true, 'default' => null]],
				['mime_type', Types::STRING, ['notnull' => true, 'length' => 191, 'default' => '']],
				['engine', Types::STRING, ['notnull' => true, 'length' => 64, 'default' => '']],
				['status', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'success']],
				['reason', Types::STRING, ['notnull' => false, 'length' => 64, 'default' => null]],
				['sanitization', Types::TEXT, ['notnull' => false, 'default' => null]],
				['replacements', Types::INTEGER, ['notnull' => true, 'default' => 0]],
				['duration_ms', Types::INTEGER, ['notnull' => false, 'default' => null]],
				['created', Types::DATETIME, ['notnull' => true]],
			],
			$this->columns
		);
		$this->assertSame([['id']], $this->primary);
		$this->assertSame(
			[
				['addIndex', ['file_id'], 'idx_anonlog_file'],
				['addIndex', ['object_uuid'], 'idx_anonlog_object'],
				['addIndex', ['register_id'], 'idx_anonlog_register'],
				['addIndex', ['schema_id'], 'idx_anonlog_schema'],
				['addIndex', ['created'], 'idx_anonlog_created'],
			],
			$this->indexes
		);
	}

	public function testAnExistingLogTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_anonymisation_log')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$result = (new Version1Date20260611000000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame($schema, $result);
	}

	/**
	 * A table double that records its columns, primary key and indexes.
	 *
	 * @return mixed The double.
	 */
	private function recordingTable(): mixed {
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) {
			$this->columns[] = [$name, $type, $options];
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($table) {
			$this->primary[] = $columns;
			return $table;
		});
		foreach (['addIndex', 'addUniqueIndex'] as $method) {
			$table->method($method)->willReturnCallback(function (array $columns, string $name) use ($method, $table) {
				$this->indexes[] = [$method, $columns, $name];
				return $table;
			});
		}

		return $table;
	}
}
