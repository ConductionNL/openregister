<?php

/**
 * Version1Date20261112000000: the configuration binding table.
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
 * @spec openspec/specs/configuration-deployment/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\TableBlueprint;
use OCA\OpenRegister\Migration\Version1Date20261112000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The binding table gets exactly its columns, its primary key and its three
 * indexes, and an existing table is left alone.
 */
#[CoversClass(Version1Date20261112000000::class)]
#[UsesClass(TableBlueprint::class)]
class Version1Date20261112000000Test extends TestCase {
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

	public function testOnAnEmptySchemaTheBindingTableIsCreatedWithItsColumnsAndIndexes(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with('openregister_config_bindings')
			->willReturnCallback(fn () => $this->recordingTable());

		$result = (new Version1Date20261112000000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame(
			[
				['id', Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
				['uuid', Types::STRING, ['notnull' => false, 'length' => 36]],
				['bundle', Types::STRING, ['notnull' => true, 'length' => 128]],
				['subject', Types::STRING, ['notnull' => true, 'length' => 128]],
				['subject_type', Types::STRING, ['notnull' => true, 'length' => 32, 'default' => 'schema']],
				['created_by', Types::STRING, ['notnull' => false, 'length' => 64]],
				['created', Types::DATETIME, ['notnull' => false]],
				['updated', Types::DATETIME, ['notnull' => false]],
			],
			$this->columns
		);
		$this->assertSame([['id']], $this->primary);
		$this->assertSame(
			[
				['addUniqueIndex', ['uuid'], 'idx_or_cfgbind_uuid'],
				['addUniqueIndex', ['subject'], 'idx_or_cfgbind_subject'],
				['addIndex', ['bundle'], 'idx_or_cfgbind_bundle'],
			],
			$this->indexes
		);
	}

	public function testAnExistingBindingTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_config_bindings')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$result = (new Version1Date20261112000000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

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
