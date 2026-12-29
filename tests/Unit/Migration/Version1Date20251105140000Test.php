<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251105140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The configurations table gains its configuration-management columns and two indexes,
 * each only when it is missing, with one info line per addition.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251105140000::class)]
class Version1Date20251105140000Test extends TestCase {
	use SchemaTableMockTrait;

	private const ALL_COLUMNS = [
		'source_type', 'source_url', 'local_version', 'remote_version', 'last_checked', 'auto_update',
		'notification_groups', 'github_repo', 'github_branch', 'github_path', 'schemas', 'objects',
		'uuid', 'app', 'organisation',
	];

	/**
	 * Columns added, by name, with their type and options.
	 *
	 * @var array<string, array{0: string, 1: array<string, mixed>}>
	 */
	private array $columns = [];

	/**
	 * Indexes added: index name => columns.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $indexes = [];

	public function testABareTableGetsEveryColumnAndIndexInOrder(): void {
		$messages = [];
		$schema   = $this->schema([], []);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame(self::ALL_COLUMNS, array_keys($this->columns));
		$this->assertSame([Types::STRING, ['notnull' => false, 'length' => 64, 'default' => 'manual']], $this->columns['source_type']);
		$this->assertSame([Types::TEXT, ['notnull' => false, 'default' => null]], $this->columns['source_url']);
		$this->assertSame([Types::DATETIME, ['notnull' => false, 'default' => null]], $this->columns['last_checked']);
		$this->assertSame([Types::BOOLEAN, ['notnull' => false, 'default' => false]], $this->columns['auto_update']);
		$this->assertSame([Types::STRING, ['notnull' => false, 'length' => 255, 'default' => 'main']], $this->columns['github_branch']);
		$this->assertSame([Types::STRING, ['notnull' => false, 'length' => 500, 'default' => null]], $this->columns['github_path']);
		$this->assertSame([Types::STRING, ['notnull' => false, 'length' => 36, 'default' => null]], $this->columns['uuid']);
		$this->assertSame([Types::INTEGER, ['notnull' => false, 'default' => null]], $this->columns['organisation']);
		$this->assertSame(
			[
				'openregister_config_source_type_idx' => ['source_type'],
				'openregister_config_app_idx'         => ['app'],
			],
			$this->indexes
		);
		$this->assertCount(17, $messages);
		$this->assertSame('Added source_type column to openregister_configurations', $messages[0]);
		$this->assertSame('Added organisation column to openregister_configurations', $messages[14]);
		$this->assertSame(['Added index for source_type', 'Added index for app'], array_slice($messages, 15));
	}

	public function testOnlyMissingColumnsAndIndexesAreAdded(): void {
		$messages = [];
		$schema   = $this->schema(['source_type', 'github_repo', 'organisation'], ['openregister_config_app_idx']);

		$this->runStep($schema, $messages);

		$this->assertSame(array_values(array_diff(self::ALL_COLUMNS, ['source_type', 'github_repo', 'organisation'])), array_keys($this->columns));
		$this->assertSame(['openregister_config_source_type_idx' => ['source_type']], $this->indexes);
		$this->assertNotContains('Added github_repo column to openregister_configurations', $messages);
		$this->assertNotContains('Added index for app', $messages);
	}

	public function testACompleteTableIsLeftAlone(): void {
		$messages = [];
		$schema   = $this->schema(self::ALL_COLUMNS, ['openregister_config_source_type_idx', 'openregister_config_app_idx']);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame([], $this->columns);
		$this->assertSame([], $this->indexes);
		$this->assertSame([], $messages);
	}

	public function testWithoutTheTableNothingHappens(): void {
		$messages = [];
		$schema   = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_configurations')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame([], $messages);
	}

	/**
	 * A schema double holding a configurations table with the given columns and indexes.
	 *
	 * @param array<int, string> $columns Columns the table already has.
	 * @param array<int, string> $indexes Indexes the table already has.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schema(array $columns, array $indexes): ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $col): bool => in_array($col, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $index): bool => in_array($index, $indexes, true));
		$added = $this->createColumnMock();
		$table->method('addColumn')->willReturnCallback(function (string $col, string $type, array $options) use ($added) {
			$this->columns[$col] = [$type, $options];
			return $added;
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $index) use ($table) {
			$this->indexes[$index] = $cols;
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_configurations')->willReturn(true);
		$schema->method('getTable')->with('openregister_configurations')->willReturn($table);
		return $schema;
	}

	/**
	 * Run changeSchema, collecting info messages.
	 *
	 * @param ISchemaWrapper     $schema   The schema double.
	 * @param array<int, string> $messages Collected messages.
	 *
	 * @return ISchemaWrapper|null The schema handed back.
	 */
	private function runStep(ISchemaWrapper $schema, array &$messages): ?ISchemaWrapper {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		return (new Version1Date20251105140000())->changeSchema($output, static fn () => $schema, []);
	}
}
