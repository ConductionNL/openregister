<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use Doctrine\DBAL\Types\Types;
use OCA\OpenRegister\Migration\Version1Date20260914140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The object read-state table and the widened notification history.
 *
 *
 * @spec openspec/specs/object-read-state/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260914140000::class)]
class Version1Date20260914140000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheHistoryGetsEveryMissingColumnAndTheSubjectIndex(): void {
		$added   = [];
		$indexes = [];
		$history = $this->createTableMock();
		$history->method('hasColumn')->willReturnCallback(static fn (string $name): bool => $name === 'subject_id');
		$history->method('hasIndex')->willReturn(false);
		$history->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$added) {
			$added[$name] = [$type, $spec['length'] ?? null, $spec['notnull']];
			return $this->createColumnMock();
		});
		$history->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$indexes, $history) {
			$indexes[$name] = $cols;
			return $history;
		});

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$this->runChange(schema: $this->schema(readState: true, history: $history), output: $output);

		$this->assertSame(
			[
				'read_at' => [Types::DATETIME_MUTABLE, null, false],
				'subject_type' => [Types::STRING, 64, false],
				'snoozed_until' => [Types::DATETIME_MUTABLE, null, false],
				'archived_at' => [Types::DATETIME_MUTABLE, null, false],
			],
			$added
		);
		$this->assertSame(['or_notif_recipient_subject' => ['recipient', 'subject_type']], $indexes);
	}

	public function testAWidenedHistoryGetsNoIndexAndNothingIsReported(): void {
		$history = $this->createTableMock();
		$history->method('hasColumn')->willReturn(true);
		$history->expects($this->never())->method('addColumn');
		$history->expects($this->never())->method('hasIndex');
		$history->expects($this->never())->method('addIndex');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')
			->with('object read state: table and notification columns already present, nothing to do');
		$this->runChange(schema: $this->schema(readState: true, history: $history), output: $output);
	}

	public function testAMissingHistoryIsLeftAlone(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info');
		$this->runChange(schema: $this->schema(readState: true, history: null), output: $output);
	}

	public function testAMissingReadStateTableIsCreatedWithItsColumnsKeyAndIndexes(): void {
		$columns = [];
		$indexes = [];
		$table   = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $spec) use (&$columns) {
			$columns[$name] = [$type, $spec];
			return $this->createColumnMock();
		});
		$table->expects($this->once())->method('setPrimaryKey')->with(['id']);
		$table->method('addUniqueIndex')->willReturnCallback(static function (array $cols, string $name) use (&$indexes, $table) {
			$indexes[$name] = ['unique', $cols];
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(static function (array $cols, string $name) use (&$indexes, $table) {
			$indexes[$name] = ['index', $cols];
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->once())->method('createTable')->with('openregister_object_read_state')->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$this->runChange(schema: $schema, output: $output);

		$this->assertSame(
			[
				'id' => [Types::BIGINT, ['autoincrement' => true, 'notnull' => true]],
				'user_id' => [Types::STRING, ['notnull' => true, 'length' => 64]],
				'object_uuid' => [Types::STRING, ['notnull' => true, 'length' => 36]],
				'register' => [Types::STRING, ['notnull' => false, 'length' => 64]],
				'schema' => [Types::STRING, ['notnull' => false, 'length' => 64]],
				'last_seen_at' => [Types::DATETIME_MUTABLE, ['notnull' => true]],
				'sub_seen' => [Types::JSON, ['notnull' => false]],
				'created' => [Types::DATETIME_MUTABLE, ['notnull' => true]],
			],
			$columns
		);
		$this->assertSame(
			[
				'or_readstate_user_object' => ['unique', ['user_id', 'object_uuid']],
				'or_readstate_object' => ['index', ['object_uuid']],
				'or_readstate_user_scope' => ['index', ['user_id', 'register', 'schema']],
			],
			$indexes
		);
	}

	/**
	 * Run the protected targeted change.
	 *
	 * @param ISchemaWrapper $schema The schema double.
	 * @param IOutput        $output The output double.
	 *
	 * @return void
	 */
	private function runChange(ISchemaWrapper $schema, IOutput $output): void {
		$method = new ReflectionMethod(Version1Date20260914140000::class, 'changeTargetedSchema');
		$this->assertSame($schema, $method->invoke(new Version1Date20260914140000(), $output, static fn () => $schema, []));
	}

	/**
	 * A schema whose read-state table exists or not, and whose history table is this double or absent.
	 *
	 * @param boolean $readState Whether the read-state table exists.
	 * @param mixed   $history   The history table double, or null when absent.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function schema(bool $readState, mixed $history): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => match ($name) {
			'openregister_object_read_state' => $readState,
			'openregister_notification_history' => $history !== null,
			default => false,
		});
		$schema->expects($this->never())->method('createTable');
		if ($history !== null) {
			$schema->method('getTable')->with('openregister_notification_history')->willReturn($history);
		}

		return $schema;
	}
}
