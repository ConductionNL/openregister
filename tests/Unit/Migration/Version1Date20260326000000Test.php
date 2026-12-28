<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260326000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The seven tables of actions, action logs, mail/contact/deck links and selection/destruction lists.
 *
 * Pins which tables are created, that each gets an `id` primary key and its unique indexes, and that
 * a table already present is left alone.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260326000000::class)]
class Version1Date20260326000000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_actions',
		'openregister_action_logs',
		'openregister_email_links',
		'openregister_contact_links',
		'openregister_deck_links',
		'openregister_selection_lists',
		'openregister_destruction_lists',
	];

	/**
	 * What each created table received: columns, primary key, unique indexes, indexes.
	 *
	 * @var array<string, array<string, array>>
	 */
	private array $created = [];

	/**
	 * Info lines written.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	public function testAnEmptySchemaGetsAllSevenTablesWithAnIdPrimaryKey(): void {
		$schema = $this->runCreate(existing: []);

		$this->assertSame(self::TABLES, array_keys($this->created));
		foreach ($this->created as $name => $table) {
			$this->assertSame([['id']], $table['primary'], $name);
			$this->assertSame('id', $table['columns'][0], $name);
		}

		$this->assertSame(array_map(static fn (string $t): string => 'Created ' . $t . ' table', self::TABLES), $this->messages);
		$this->assertInstanceOf(ISchemaWrapper::class, $schema);
	}

	public function testEachTableCarriesItsUniqueIndexes(): void {
		$this->runCreate(existing: []);

		$this->assertSame(
			[
				'openregister_actions'           => ['or_actions_uuid_idx' => ['uuid'], 'or_actions_slug_idx' => ['slug']],
				'openregister_action_logs'       => [],
				'openregister_email_links'       => ['email_links_unique_idx' => ['mail_account_id', 'mail_message_id', 'object_uuid']],
				'openregister_contact_links'     => [],
				'openregister_deck_links'        => ['idx_deck_object_card' => ['object_uuid', 'card_id']],
				'openregister_selection_lists'   => ['sl_uuid_idx' => ['uuid']],
				'openregister_destruction_lists' => ['dl_uuid_idx' => ['uuid']],
			],
			array_map(static fn (array $table): array => $table['unique'], $this->created)
		);
	}

	public function testEveryIndexNamesColumnsTheTableHas(): void {
		$this->runCreate(existing: []);

		foreach ($this->created as $name => $table) {
			foreach (array_merge($table['unique'], $table['index']) as $index => $columns) {
				foreach ($columns as $column) {
					$this->assertContains($column, $table['columns'], $name . ' ' . $index);
				}
			}
		}
	}

	public function testTablesAlreadyPresentAreLeftAlone(): void {
		$existing = ['openregister_actions', 'openregister_email_links', 'openregister_destruction_lists'];

		$schema = $this->runCreate(existing: $existing);

		$this->assertSame(array_values(array_diff(self::TABLES, $existing)), array_keys($this->created));
		$this->assertInstanceOf(ISchemaWrapper::class, $schema);
	}

	public function testAFullyMigratedSchemaIsHandedBackUnchanged(): void {
		$schema = $this->runCreate(existing: self::TABLES);

		$this->assertSame([], $this->created);
		$this->assertSame([], $this->messages);
		$this->assertInstanceOf(ISchemaWrapper::class, $schema);
	}

	/**
	 * Run changeSchema on a schema holding the given tables.
	 *
	 * @param array<int, string> $existing Tables already present.
	 *
	 * @return ISchemaWrapper|null The schema handed back.
	 */
	private function runCreate(array $existing): ?ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable($name));

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->messages[] = $message;
		});

		$handedBack = (new Version1Date20260326000000())->changeSchema($output, static fn () => $schema, []);
		$this->assertSame($schema, $handedBack);
		return $handedBack;
	}

	/**
	 * A table double that records what is added to it.
	 *
	 * @param string $name The table name.
	 *
	 * @return mixed The double.
	 */
	private function recordingTable(string $name): mixed {
		$this->created[$name] = ['columns' => [], 'primary' => [], 'unique' => [], 'index' => []];
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column) use ($name) {
			$this->created[$name]['columns'][] = $column;
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($name, $table) {
			$this->created[$name]['primary'][] = $columns;
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->created[$name]['unique'][$index] = $columns;
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, string $index) use ($name, $table) {
			$this->created[$name]['index'][$index] = $columns;
			return $table;
		});
		return $table;
	}
}
