<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260322100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The audit trail hash chain columns and their indexes.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260322100000::class)]
class Version1Date20260322100000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Lines written.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testAFreshTableGetsBothColumnsAndBothIndexes(): void {
		$added   = [];
		$indexes = [];
		$table   = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $name === 'processing_activity_id');
		$table->method('hasIndex')->willReturn(false);
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$added) {
			$added[$name] = [$type, $spec['length'], $spec['notnull'], $spec['comment']];
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$indexes, $table) {
			$indexes[$name] = $cols;
			return $table;
		});

		$schema = $this->schema(true, $table);
		$this->assertSame($schema, (new Version1Date20260322100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));

		$this->assertSame(
			[
				'hash' => [Types::STRING, 64, false, 'SHA-256 hash of this entry chained to previous entry'],
				'previous_hash' => [Types::STRING, 64, false, 'SHA-256 hash of the previous audit trail entry'],
			],
			$added
		);
		$this->assertSame(['idx_audit_hash' => ['hash'], 'idx_audit_proc_act' => ['processing_activity_id']], $indexes);
		$this->assertSame(
			[
				"Added 'hash' column to openregister_audit_trails",
				"Added 'previous_hash' column to openregister_audit_trails",
				"Added index 'idx_audit_hash' on openregister_audit_trails",
				"Added index 'idx_audit_proc_act' on openregister_audit_trails",
			],
			$this->messages
		);
	}

	public function testTheProcessingIndexNeedsItsColumn(): void {
		$indexes = [];
		$table   = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->method('hasIndex')->willReturn(false);
		$table->method('addColumn')->willReturnCallback(fn () => $this->createColumnMock());
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$indexes, $table) {
			$indexes[] = $name;
			return $table;
		});

		$schema = $this->schema(true, $table);
		(new Version1Date20260322100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['idx_audit_hash'], $indexes);
	}

	public function testAChainedTableIsSkipped(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(true);
		$table->method('hasIndex')->willReturn(true);
		$table->expects($this->never())->method('addColumn');
		$table->expects($this->never())->method('addIndex');

		$schema = $this->schema(true, $table);
		(new Version1Date20260322100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['All columns and indexes already exist on openregister_audit_trails, skipping'], $this->messages);
	}

	public function testAMissingTableIsSkipped(): void {
		$schema = $this->schema(false, null);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260322100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(['Table openregister_audit_trails does not exist, skipping migration'], $this->messages);
	}

	/**
	 * A schema that may hold the audit trail table.
	 *
	 * @param boolean $hasTable Whether the table exists.
	 * @param mixed   $table    The table double.
	 *
	 * @return ISchemaWrapper&\PHPUnit\Framework\MockObject\MockObject The double.
	 */
	private function schema(bool $hasTable, mixed $table): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_audit_trails')->willReturn($hasTable);
		if ($table !== null) {
			$schema->method('getTable')->with('openregister_audit_trails')->willReturn($table);
		}

		return $schema;
	}

	/**
	 * An output double that records its lines.
	 *
	 * @return IOutput The double.
	 */
	private function recordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = $message;
		});
		return $output;
	}
}
