<?php

/**
 * The subject export table: its columns, its keys, and a present table left alone.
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
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260916111500;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Version1Date20260916111500::class)]
class Version1Date20260916111500Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheTableIsCreatedWithItsColumnsAndKeys(): void {
		$columns = [];
		$indexes = [];
		$table   = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(
			function (string $name, string $type, array $options) use (&$columns) {
				$columns[$name] = [$type, $options];
				return $this->createColumnMock();
			}
		);
		$table->method('addIndex')->willReturnCallback(
			function (array $cols, string $name) use (&$indexes, $table) {
				$indexes[$name] = $cols;
				return $table;
			}
		);
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
		$table->expects($this->once())->method('addUniqueIndex')->with(['uuid'], 'idx_or_subjexp_uuid');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_subject_exports')->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with('openregister_subject_exports')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20260916111500())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
		$this->assertSame(
			[
				'id', 'uuid', 'subject', 'subject_type', 'status', 'requested_by', 'request_id', 'object_count',
				'content_hash', 'error', 'ready_at', 'expires_at', 'delivered_at', 'created', 'updated',
			],
			array_keys($columns)
		);
		$this->assertSame([Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'pending']], $columns['status']);
		$this->assertSame([Types::INTEGER, ['notnull' => true, 'default' => 0, 'unsigned' => true]], $columns['object_count']);
		$this->assertSame([Types::DATETIME, ['notnull' => false]], $columns['expires_at']);
		$this->assertSame(
			[
				'idx_or_subjexp_subject' => ['subject'],
				'idx_or_subjexp_actor'   => ['requested_by', 'status'],
				'idx_or_subjexp_expiry'  => ['status', 'expires_at'],
			],
			$indexes
		);
	}

	public function testAPresentTableIsLeftAlone(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_subject_exports')->willReturn(true);
		$schema->expects($this->never())->method('createTable');

		$this->assertSame($schema, (new Version1Date20260916111500())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
