<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260828100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The organisation consolidation columns: tenancy quotas, public identity and merge lifecycle.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260828100000::class)]
class Version1Date20260828100000Test extends TestCase {
	use SchemaTableMockTrait;

	private const COLUMNS = [
		'groups',
		'storage_quota',
		'bandwidth_quota',
		'request_quota',
		'type',
		'summary',
		'oin',
		'tooi',
		'rsin',
		'kvk',
		'pki',
		'image',
		'registration_status',
		'merged_into',
		'merged_at',
	];

	/**
	 * Columns added: name => [type, options].
	 *
	 * @var array<string, array{0: string, 1: array}>
	 */
	private array $columns = [];

	/**
	 * Indexes added: name => columns.
	 *
	 * @var array<string, array<int, string>>
	 */
	private array $indexes = [];

	/**
	 * Lines written, prefixed with their level.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testABareTableGetsEveryColumnAndBothIndexes(): void {
		$this->runAdd(columns: [], indexes: []);

		$this->assertSame(self::COLUMNS, array_keys($this->columns));
		$this->assertSame(['openregister_org_oin_idx' => ['oin'], 'openregister_org_merged_idx' => ['merged_into']], $this->indexes);
		$this->assertSame(
			['info: Organisation consolidation added: ' . implode(', ', self::COLUMNS) . ', index:oin, index:merged_into'],
			$this->messages
		);
	}

	public function testTheColumnTypesFollowWhatTheyHold(): void {
		$this->runAdd(columns: [], indexes: []);

		$this->assertSame(Types::JSON, $this->columns['groups'][0]);
		$this->assertSame(Types::BIGINT, $this->columns['storage_quota'][0]);
		$this->assertSame(Types::INTEGER, $this->columns['request_quota'][0]);
		$this->assertSame('organisation', $this->columns['type'][1]['default']);
		$this->assertSame(16, $this->columns['rsin'][1]['length']);
		$this->assertSame(16, $this->columns['kvk'][1]['length']);
		$this->assertSame(64, $this->columns['oin'][1]['length']);
		$this->assertSame(Types::DATETIME, $this->columns['merged_at'][0]);
		foreach ($this->columns as $name => [, $options]) {
			$this->assertFalse($options['notnull'], $name . ' must be nullable for existing rows');
		}
	}

	public function testOnlyWhatIsMissingIsAdded(): void {
		$this->runAdd(columns: array_diff(self::COLUMNS, ['kvk', 'merged_at']), indexes: ['openregister_org_oin_idx']);

		$this->assertSame(['kvk', 'merged_at'], array_keys($this->columns));
		$this->assertSame(['openregister_org_merged_idx' => ['merged_into']], $this->indexes);
		$this->assertSame(['info: Organisation consolidation added: kvk, merged_at, index:merged_into'], $this->messages);
	}

	public function testAFullyMigratedTableWritesNothing(): void {
		$this->runAdd(columns: self::COLUMNS, indexes: ['openregister_org_oin_idx', 'openregister_org_merged_idx']);

		$this->assertSame([], $this->columns);
		$this->assertSame([], $this->indexes);
		$this->assertSame([], $this->messages);
	}

	public function testAMissingTableIsWarned(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_organisations')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260828100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(['warning: openregister_organisations is absent; skipping organisation consolidation columns'], $this->messages);
	}

	/**
	 * Run changeSchema on an organisations table holding the given columns and indexes.
	 *
	 * @param array<int, string> $columns Columns present.
	 * @param array<int, string> $indexes Indexes present.
	 *
	 * @return void
	 */
	private function runAdd(array $columns, array $indexes): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) {
			$this->columns[$name] = [$type, $options];
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, string $name) use ($table) {
			$this->indexes[$name] = $columns;
			return $table;
		});
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_organisations')->willReturn(true);
		$schema->method('getTable')->with('openregister_organisations')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20260828100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
	}

	/**
	 * An output double that records its lines.
	 *
	 * @return IOutput The double.
	 */
	private function recordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = 'info: ' . $message;
		});
		$output->method('warning')->willReturnCallback(function (string $message): void {
			$this->messages[] = 'warning: ' . $message;
		});
		return $output;
	}
}
