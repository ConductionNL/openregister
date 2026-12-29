<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251202000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The schemas and registers tables gain published and depublished timestamps, each only
 * when missing; existing columns and missing tables are reported.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251202000000::class)]
class Version1Date20251202000000Test extends TestCase {
	use SchemaTableMockTrait;

	private const CLOSING = [
		'✅ Publication fields added successfully',
		'🎯 Features enabled:',
		'   • Publication timestamps for schemas and registers',
		'   • Depublication timestamps for schemas and registers',
		'   • Publication-based multi-tenancy bypass support',
		'   • Consistent publication handling across objects, schemas, and registers',
	];

	/**
	 * Columns added: table => column => [type, options].
	 *
	 * @var array<string, array<string, array{0: string, 1: array<string, mixed>}>>
	 */
	private array $columns = [];

	public function testBareTablesGetBothTimestamps(): void {
		$messages = [];
		$schema   = $this->schema(['openregister_schemas' => [], 'openregister_registers' => []]);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		foreach (['schema' => 'openregister_schemas', 'register' => 'openregister_registers'] as $noun => $table) {
			$this->assertSame(
				[
					'published'   => [
						Types::DATETIME,
						[
							'notnull' => false,
							'default' => null,
							'comment' => 'Publication timestamp. When set, '.$noun.' becomes publicly accessible regardless of organisation restrictions.',
						],
					],
					'depublished' => [
						Types::DATETIME,
						[
							'notnull' => false,
							'default' => null,
							'comment' => 'Depublication timestamp. When set, '.$noun.' becomes inaccessible after this date/time.',
						],
					],
				],
				$this->columns[$table]
			);
		}

		$this->assertSame(
			array_merge(
				[
					'🔧 Adding publication fields to schemas and registers tables...',
					'   ✓ Added published column to schemas table',
					'   ✓ Added depublished column to schemas table',
					'   ✓ Added published column to registers table',
					'   ✓ Added depublished column to registers table',
				],
				self::CLOSING
			),
			$messages
		);
	}

	public function testExistingColumnsAreReportedNotAdded(): void {
		$messages = [];
		$schema   = $this->schema(['openregister_schemas' => ['published', 'depublished'], 'openregister_registers' => ['depublished']]);

		$this->runStep($schema, $messages);

		$this->assertSame(['openregister_registers'], array_keys($this->columns));
		$this->assertSame(['published'], array_keys($this->columns['openregister_registers']));
		$this->assertSame(
			[
				'🔧 Adding publication fields to schemas and registers tables...',
				'   ⚠️  published column already exists in schemas table',
				'   ⚠️  depublished column already exists in schemas table',
				'   ✓ Added published column to registers table',
				'   ⚠️  depublished column already exists in registers table',
			],
			array_slice($messages, 0, 5)
		);
	}

	public function testMissingTablesAreReported(): void {
		$messages = [];
		$schema   = $this->schema([]);

		$this->assertSame($schema, $this->runStep($schema, $messages));
		$this->assertSame([], $this->columns);
		$this->assertSame(
			array_merge(
				[
					'🔧 Adding publication fields to schemas and registers tables...',
					'⚠️  Schemas table does not exist!',
					'⚠️  Registers table does not exist!',
				],
				self::CLOSING
			),
			$messages
		);
	}

	/**
	 * A schema double holding the given tables, each with the columns it already has.
	 *
	 * @param array<string, array<int, string>> $tables Table name => existing columns.
	 *
	 * @return ISchemaWrapper The schema double.
	 */
	private function schema(array $tables): ISchemaWrapper {
		$doubles = [];
		foreach ($tables as $name => $columns) {
			$table = $this->createTableMock();
			$table->method('hasColumn')->willReturnCallback(static fn (string $col): bool => in_array($col, $columns, true));
			$added = $this->createColumnMock();
			$table->method('addColumn')->willReturnCallback(function (string $col, string $type, array $options) use ($name, $added) {
				$this->columns[$name][$col] = [$type, $options];
				return $added;
			});
			$doubles[$name] = $table;
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => isset($doubles[$name]));
		$schema->method('getTable')->willReturnCallback(static fn (string $name) => $doubles[$name]);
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

		return (new Version1Date20251202000000())->changeSchema($output, static fn () => $schema, []);
	}
}
