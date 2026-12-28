<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\MigrationData;
use OCP\DB\Types;
use PHPUnit\Framework\TestCase;

/**
 * The text-extraction, approval, conversation and contact-link migrations keep their tables in JSON files beside
 * them. Each file holds the tables in creation order, every column as [type, options] and every index as
 * [columns, unique], with the values the migrations held as constants before.
 *
 * @covers \OCA\OpenRegister\Migration\MigrationData
 *
 * @spec exclude Refactoring test without behaviour of its own (#19399).
 */
class MigrationTableFilesTest extends TestCase {

	private static function read(string $name): array {
		return (new MigrationData())->read(file: dirname(__DIR__, 3) . '/lib/Migration/' . $name);
	}

	/**
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function tableFiles(): array {
		return [
			'text extraction' => [
				'text-extraction-tables.json',
				['openregister_object_texts', 'openregister_chunks', 'openregister_entities', 'openregister_entity_relations'],
			],
			'approval'        => ['approval-tables.json', ['openregister_approval_chains', 'openregister_approval_steps']],
			'conversation'    => ['conversation-tables.json', ['openregister_conversations', 'openregister_messages']],
		];
	}

	/**
	 * @param string       $name   The data file's name in lib/Migration.
	 * @param list<string> $tables The tables it holds, in creation order.
	 *
	 * @return void
	 *
	 * @dataProvider tableFiles
	 */
	public function testEachFileHoldsItsTablesInCreationOrder(string $name, array $tables): void {
		$data = self::read($name)['tables'];

		$this->assertSame($tables, array_keys($data));
		foreach ($data as $table => $definition) {
			$this->assertSame(['columns', 'indexes'], array_keys($definition), $table);
			$this->assertSame('id', array_key_first($definition['columns']), $table);
			foreach ($definition['columns'] as $column => [$type, $options]) {
				$this->assertIsString($type, $table . '.' . $column);
				$this->assertIsArray($options, $table . '.' . $column);
			}

			foreach ($definition['indexes'] as $index => [$columns, $unique]) {
				$this->assertTrue(array_is_list($columns), $index);
				$this->assertIsBool($unique, $index);
				foreach ($columns as $column) {
					$this->assertArrayHasKey($column, $definition['columns'], $index);
				}
			}
		}
	}

	public function testTheTextExtractionTablesKeepTheirKeyValues(): void {
		$tables = self::read('text-extraction-tables.json')['tables'];

		$this->assertSame(
			[Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]],
			$tables['openregister_chunks']['columns']['id']
		);
		$this->assertSame(
			[Types::DECIMAL, ['precision' => 3, 'scale' => 2, 'default' => 0, 'notnull' => true]],
			$tables['openregister_entity_relations']['columns']['confidence']
		);
		$this->assertSame([['source_type', 'source_id'], false], $tables['openregister_chunks']['indexes']['chunks_source_idx']);
		$this->assertSame([['uuid'], true], $tables['openregister_object_texts']['indexes']['object_texts_uuid_idx']);
		$this->assertCount(21, $tables['openregister_chunks']['columns']);
	}

	public function testTheApprovalChainsTableHasNoIndexesOfItsOwn(): void {
		$tables = self::read('approval-tables.json')['tables'];

		$this->assertSame([], $tables['openregister_approval_chains']['indexes']);
		$this->assertSame(
			[Types::STRING, ['notnull' => true, 'length' => 20, 'default' => 'pending']],
			$tables['openregister_approval_steps']['columns']['status']
		);
	}

	public function testTheConversationFileHoldsTheAgentColumnsItAdds(): void {
		$data = self::read('conversation-tables.json');

		$this->assertSame(['tables', 'agent_columns'], array_keys($data));
		$this->assertSame(['views', 'search_files', 'search_objects', 'is_private', 'invited_users'], array_keys($data['agent_columns']));
		$this->assertSame(
			[Types::BOOLEAN, ['notnull' => false, 'default' => true, 'comment' => 'Whether agent searches in files']],
			$data['agent_columns']['search_files']
		);
	}

	public function testTheContactLinkColumnsKeepTheirAppendOrderAndShape(): void {
		$columns = self::read('contact-link-columns.json')['columns'];

		$this->assertSame(['schema_id', 'phone', 'org', 'avatar_url', 'metadata'], array_keys($columns));
		foreach ($columns as $name => $spec) {
			$this->assertSame(['type', 'options'], array_keys($spec), $name);
		}

		$this->assertSame(['type' => Types::STRING, 'options' => ['notnull' => false, 'length' => 512, 'default' => null]], $columns['avatar_url']);
	}
}
