<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251106000000;
use OCA\OpenRegister\Tests\Support\RecordingColumnTrait;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every `organisation` column becomes a nullable VARCHAR(36) UUID.
 *
 * Agents and applications are always rewritten; views and sources only when the length is not
 * already 36; configurations gain the column when it is missing and are then rewritten.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251106000000::class)]
class Version1Date20251106000000Test extends TestCase {
	use RecordingColumnTrait;
	use SchemaTableMockTrait;

	private const UUID_COLUMN = [
		'type'    => 'string',
		'length'  => 36,
		'notnull' => false,
		'default' => null,
		'comment' => 'Organisation UUID for multi-tenancy',
	];

	/**
	 * What the step wrote to each table's column.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $changes = [];

	/**
	 * Columns added, by table.
	 *
	 * @var array<string, array<int, array<mixed>>>
	 */
	private array $added = [];

	public function testEveryOrganisationColumnIsRewritten(): void {
		$messages = [];
		$schema   = $this->schema(
			[
				'openregister_agents'         => 255,
				'openregister_applications'   => 36,
				'openregister_views'          => 64,
				'openregister_sources'        => 255,
				'openregister_configurations' => 255,
			]
		);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame(
			['openregister_agents', 'openregister_applications', 'openregister_views', 'openregister_sources', 'openregister_configurations'],
			array_keys($this->changes)
		);
		foreach ($this->changes as $table => $written) {
			$this->assertSame(self::UUID_COLUMN, $written, $table);
		}

		$this->assertSame(
			[
				'✅ Updated openregister_agents.organisation to VARCHAR(36)',
				'✅ Updated openregister_applications.organisation to VARCHAR(36)',
				'✅ Updated openregister_views.organisation to VARCHAR(36)',
				'✅ Updated openregister_sources.organisation to VARCHAR(36)',
				'✅ Updated openregister_configurations.organisation to VARCHAR(36)',
			],
			$messages
		);
		$this->assertSame([], $this->added);
	}

	public function testViewsAndSourcesAlreadyAt36AreLeft(): void {
		$messages = [];
		$schema   = $this->schema(['openregister_views' => 36, 'openregister_sources' => 36]);

		$this->runStep($schema, $messages);
		$this->assertSame([], $this->changes);
		$this->assertSame([], $messages);
	}

	public function testAgentsAndApplicationsAt36AreStillRewritten(): void {
		$messages = [];
		$schema   = $this->schema(['openregister_agents' => 36, 'openregister_applications' => 36]);

		$this->runStep($schema, $messages);
		$this->assertSame(['openregister_agents', 'openregister_applications'], array_keys($this->changes));
	}

	public function testConfigurationsWithoutTheColumnGainItThenRewriteIt(): void {
		$messages = [];
		$schema   = $this->schema(['openregister_configurations' => null]);

		$this->runStep($schema, $messages);
		$this->assertSame(
			[
				[
					'organisation',
					Types::STRING,
					['notnull' => false, 'length' => 36, 'default' => null, 'comment' => 'Organisation UUID for multi-tenancy'],
				],
			],
			$this->added['openregister_configurations']
		);
		$this->assertSame(self::UUID_COLUMN, $this->changes['openregister_configurations']);
		$this->assertSame(
			[
				'✅ Added openregister_configurations.organisation column (VARCHAR(36))',
				'✅ Updated openregister_configurations.organisation to VARCHAR(36)',
			],
			$messages
		);
	}

	public function testTablesWithoutTheColumnOrAbsentAreLeft(): void {
		$messages = [];
		$schema   = $this->schema(
			['openregister_agents' => null, 'openregister_applications' => null, 'openregister_views' => null, 'openregister_sources' => null]
		);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame([], $this->changes);
		$this->assertSame([], $this->added);
		$this->assertSame([], $messages);
	}

	/**
	 * A schema double: per table the organisation column's length, or null when it is absent.
	 *
	 * @param array<string, int|null> $tables The tables present.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schema(array $tables): ISchemaWrapper {
		$doubles = [];
		foreach ($tables as $name => $length) {
			$doubles[$name] = $this->table($name, $length);
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($doubles[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name) => $doubles[$name]);
		return $schema;
	}

	/**
	 * A table double whose organisation column records every write; addColumn makes it exist.
	 *
	 * @param string   $name   The table name.
	 * @param int|null $length The column's length, null when it is absent.
	 *
	 * @return object The table double.
	 */
	private function table(string $name, ?int $length): object {
		$exists = $length !== null;
		$column = $this->recordingColumn(
			Types::STRING,
			$length,
			function (string $key, mixed $value) use ($name): void {
				$this->changes[$name][$key] = $value;
			}
		);
		$table  = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static function (string $col) use (&$exists): bool {
			return $col === 'organisation' && $exists;
		});
		$table->method('getColumn')->with('organisation')->willReturn($column);
		$table->method('addColumn')->willReturnCallback(function (string $col, string $type, array $options) use ($name, &$exists, $column) {
			$this->added[$name][] = [$col, $type, $options];
			$exists = true;
			return $column;
		});
		return $table;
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

		return (new Version1Date20251106000000())->changeSchema($output, static fn () => $schema, []);
	}
}
