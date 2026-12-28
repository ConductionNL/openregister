<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251106120000;
use OCA\OpenRegister\Tests\Support\RecordingColumnTrait;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Integer `organisation` columns become string UUIDs; missing ones are added with an index.
 *
 * Configurations (36), agents and applications (255) are rewritten only when the column is
 * still an integer; schemas whenever it is not a string; the view, sources and registers
 * tables gain the column and its index when it is missing.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251106120000::class)]
class Version1Date20251106120000Test extends TestCase {
	use RecordingColumnTrait;
	use SchemaTableMockTrait;

	private const ADDED = [
		'organisation',
		Types::STRING,
		['notnull' => false, 'length' => 255, 'default' => null, 'comment' => 'Organisation UUID for multi-tenancy'],
	];

	/**
	 * What the step wrote to each table's column.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $changes = [];

	/**
	 * Columns and indexes added, by table.
	 *
	 * @var array<string, array<int, array<mixed>>>
	 */
	private array $added = [];

	public function testAnIntegerEraSchemaIsConverted(): void {
		$messages = [];
		$schema   = $this->schema(
			[
				'openregister_configurations' => Types::INTEGER,
				'openregister_agents'         => Types::INTEGER,
				'openregister_applications'   => Types::INTEGER,
				'openregister_view'           => null,
				'openregister_sources'        => null,
				'openregister_registers'      => null,
				'openregister_schemas'        => Types::INTEGER,
			]
		);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$expected = static fn (int $length): array => [
			'type'    => 'string',
			'length'  => $length,
			'notnull' => false,
			'default' => null,
			'comment' => 'Organisation UUID for multi-tenancy',
		];
		$this->assertSame(
			[
				'openregister_configurations' => $expected(36),
				'openregister_agents'         => $expected(255),
				'openregister_applications'   => $expected(255),
				'openregister_schemas'        => $expected(255),
			],
			$this->changes
		);
		$this->assertSame(
			[
				'openregister_view'      => [self::ADDED, [['organisation'], 'view_organisation_idx']],
				'openregister_sources'   => [self::ADDED, [['organisation'], 'sources_organisation_idx']],
				'openregister_registers' => [self::ADDED, [['organisation'], 'registers_organisation_idx']],
			],
			$this->added
		);
		$this->assertSame('🏢 Updating organisation columns for multi-tenancy support...', $messages[0]);
		$this->assertContains('  📝 Updating configurations.organisation: int → string UUID', $messages);
		$this->assertContains('  📝 Adding registers.organisation column', $messages);
		$this->assertContains('  📝 Updating schemas.organisation to string UUID', $messages);
		$this->assertContains('🎉 Multi-tenancy organisation columns updated successfully!', $messages);
		$this->assertSame('✅ All entities now support multi-tenancy with organisation UUIDs', end($messages));
	}

	public function testAStringEraSchemaIsLeft(): void {
		$messages = [];
		$schema   = $this->schema(
			[
				'openregister_configurations' => Types::STRING,
				'openregister_agents'         => Types::STRING,
				'openregister_applications'   => Types::STRING,
				'openregister_view'           => Types::STRING,
				'openregister_sources'        => Types::STRING,
				'openregister_registers'      => Types::STRING,
				'openregister_schemas'        => Types::STRING,
			]
		);

		$this->runStep($schema, $messages);
		$this->assertSame([], $this->changes);
		$this->assertSame([], $this->added);
		$this->assertSame(
			[
				'🏢 Updating organisation columns for multi-tenancy support...',
				'  ✅ schemas.organisation already string UUID (no change needed)',
				'',
				'ℹ️  No changes needed - all organisation columns already configured correctly',
			],
			$messages
		);
	}

	public function testOnlyIntegerColumnsAreRewrittenOnTheFirstThreeTables(): void {
		$messages = [];
		$schema   = $this->schema(
			['openregister_configurations' => Types::TEXT, 'openregister_agents' => Types::INTEGER, 'openregister_applications' => Types::BIGINT]
		);

		$this->runStep($schema, $messages);
		$this->assertSame(['openregister_agents'], array_keys($this->changes));
	}

	public function testAnyNonStringSchemaColumnIsRewritten(): void {
		$messages = [];
		$schema   = $this->schema(['openregister_schemas' => Types::TEXT]);

		$this->runStep($schema, $messages);
		$this->assertSame(['openregister_schemas'], array_keys($this->changes));
		$this->assertNotContains('  ✅ schemas.organisation already string UUID (no change needed)', $messages);
	}

	public function testAnEmptySchemaSaysNoChanges(): void {
		$messages = [];
		$schema   = $this->schema([]);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame('ℹ️  No changes needed - all organisation columns already configured correctly', end($messages));
	}

	/**
	 * A schema double: per table the organisation column's type, or null when it is absent.
	 *
	 * @param array<string, string|null> $tables The tables present.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schema(array $tables): ISchemaWrapper {
		$doubles = [];
		foreach ($tables as $name => $type) {
			$doubles[$name] = $this->table($name, $type);
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($doubles[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name) => $doubles[$name]);
		return $schema;
	}

	/**
	 * A table double whose organisation column records every write.
	 *
	 * @param string      $name The table name.
	 * @param string|null $type The column's type, null when it is absent.
	 *
	 * @return object The table double.
	 */
	private function table(string $name, ?string $type): object {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $col): bool => $col === 'organisation' && $type !== null);
		if ($type !== null) {
			$column = $this->recordingColumn(
				$type,
				null,
				function (string $key, mixed $value) use ($name): void {
					$this->changes[$name][$key] = $value;
				}
			);
			$table->method('getColumn')->with('organisation')->willReturn($column);
		}

		$added = $this->createColumnMock();
		$table->method('addColumn')->willReturnCallback(function (string $col, string $colType, array $options) use ($name, $added) {
			$this->added[$name][] = [$col, $colType, $options];
			return $added;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->added[$name][] = [$columns, $index];
			return $table;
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

		return (new Version1Date20251106120000())->changeSchema($output, static fn () => $schema, []);
	}
}
