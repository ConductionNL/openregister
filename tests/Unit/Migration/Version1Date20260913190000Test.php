<?php

/**
 * The watchers table: one subscription per user and object, indexed for the dispatcher and the watching lens.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260913190000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Version1Date20260913190000::class)]
class Version1Date20260913190000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheTableIsCreatedWithItsColumnsAndIndexes(): void {
		$columns = [];
		$indexes = [];
		$column  = $this->createColumnMock();
		$table   = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$columns, $column) {
				$columns[$name] = [($options['length'] ?? null), $options['notnull']];
				return $column;
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, string $name) use (&$indexes, $table) {
				$indexes[$name] = $cols;
				return $table;
			}
		);
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
		$table->expects($this->once())->method('addUniqueIndex')->with(['user_id', 'object_uuid'], 'or_watcher_user_object');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_watchers')->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with('openregister_watchers')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20260913190000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
		$this->assertSame(['id', 'user_id', 'object_uuid', 'register', 'schema', 'created'], array_keys($columns));
		$this->assertSame([36, true], $columns['object_uuid']);
		$this->assertSame([64, false], $columns['register']);
		$this->assertSame([null, true], $columns['created']);
		$this->assertSame(['or_watcher_object' => ['object_uuid'], 'or_watcher_user_scope' => ['user_id', 'register', 'schema']], $indexes);
	}

	public function testAPresentTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_watchers')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new Version1Date20260913190000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
