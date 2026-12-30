<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251105150000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Version1Date20251105150000 creates the conversations and messages tables when they are
 * missing and adds the agent columns the agents table lacks, in a fixed order.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(Version1Date20251105150000::class)]
class Version1Date20251105150000Test extends TestCase {
	use SchemaTableMockTrait;

	private const AGENT_COLUMNS = ['views', 'search_files', 'search_objects', 'is_private', 'invited_users'];

	/**
	 * Tables created, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $created = [];

	/**
	 * Columns added, per table, as name => [type, options].
	 *
	 * @var array<string, array<string, array{0: string, 1: array<string, mixed>}>>
	 */
	private array $columns = [];

	/**
	 * Output lines, in call order.
	 *
	 * @var array<int, string>
	 */
	private array $messages = [];

	/**
	 * A table double that records the columns added to it.
	 *
	 * @param string             $name     The table name.
	 * @param array<int, string> $existing Columns it already has.
	 *
	 * @return MockObject The table double.
	 */
	private function table(string $name, array $existing = []): MockObject {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(
			fn (string $column): bool => in_array($column, $existing, true) || isset($this->columns[$name][$column])
		);
		$table->method('addColumn')->willReturnCallback(
			function (string $column, string $type, array $options = []) use ($name) {
				$this->columns[$name][$column] = [$type, $options];
				return $this->createColumnMock();
			}
		);

		return $table;
	}

	/**
	 * Run the step on a schema with the given tables already present.
	 *
	 * @param array<string, MockObject> $present Existing tables by name.
	 *
	 * @return ISchemaWrapper|null What the step returned.
	 */
	private function runStep(array $present): ?ISchemaWrapper {
		$tables = $present;
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(
			static function (string $name) use (&$tables): bool {
				return isset($tables[$name]);
			}
		);
		$schema->method('getTable')->willReturnCallback(
			static function (string $name) use (&$tables) {
				return $tables[$name];
			}
		);
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use (&$tables) {
				$this->created[] = $name;
				$tables[$name] = $this->table($name);
				return $tables[$name];
			}
		);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message): void {
				$this->messages[] = $message;
			}
		);

		return (new Version1Date20251105150000())->changeSchema($output, static fn () => $schema, []);
	}

	public function testAnUpToDateSchemaOnlyReportsTheAgentsCheck(): void {
		$result = $this->runStep(
			[
				'openregister_conversations' => $this->table('openregister_conversations'),
				'openregister_messages'      => $this->table('openregister_messages'),
				'openregister_agents'        => $this->table('openregister_agents', self::AGENT_COLUMNS),
			]
		);

		$this->assertInstanceOf(ISchemaWrapper::class, $result);
		$this->assertSame([], $this->created);
		$this->assertSame([], $this->columns);
		$this->assertSame(['🤖 Updating agents table with new columns...', '✅ Agents table updated'], $this->messages);
	}

	public function testMissingAgentColumnsAreAddedInOrderWithTheirOptions(): void {
		$this->runStep(
			[
				'openregister_conversations' => $this->table('openregister_conversations'),
				'openregister_messages'      => $this->table('openregister_messages'),
				'openregister_agents'        => $this->table('openregister_agents', ['search_files']),
			]
		);

		$added = $this->columns['openregister_agents'];
		$this->assertSame(['views', 'search_objects', 'is_private', 'invited_users'], array_keys($added));
		$this->assertSame(
			[Types::BOOLEAN, ['notnull' => false, 'default' => true, 'comment' => 'Whether agent is private (not shared with org)']],
			$added['is_private']
		);
		$this->assertSame(
			[Types::TEXT, ['notnull' => false, 'default' => null, 'comment' => 'JSON array of view UUIDs for data scope']],
			$added['views']
		);
		$this->assertSame(
			[
				'🤖 Updating agents table with new columns...',
				'  ✅ Added views column',
				'  ✅ Added search_objects column',
				'  ✅ Added is_private column',
				'  ✅ Added invited_users column',
				'✅ Agents table updated',
			],
			$this->messages
		);
	}

	public function testAnEmptySchemaGetsBothTablesAndNoAgentColumns(): void {
		$this->runStep([]);

		$this->assertSame(['openregister_conversations', 'openregister_messages'], $this->created);
		$this->assertSame(
			['id', 'uuid', 'title', 'user_id', 'organisation', 'agent_id', 'metadata', 'deleted_at', 'created', 'updated'],
			array_keys($this->columns['openregister_conversations'])
		);
		$this->assertSame(
			['id', 'uuid', 'conversation_id', 'role', 'content', 'sources', 'created'],
			array_keys($this->columns['openregister_messages'])
		);
		$this->assertArrayNotHasKey('openregister_agents', $this->columns);
		$this->assertSame(
			[
				'💬 Creating conversations table...',
				'✅ Conversations table created',
				'💬 Creating messages table...',
				'✅ Messages table created',
			],
			$this->messages
		);
	}

	public function testOnlyTheMissingMessagesTableIsCreated(): void {
		$this->runStep(['openregister_conversations' => $this->table('openregister_conversations')]);

		$this->assertSame(['openregister_messages'], $this->created);
		$this->assertArrayNotHasKey('openregister_conversations', $this->columns);
	}
}//end class
