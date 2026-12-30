<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use OCA\OpenRegister\Migration\MigrationData;
use OCP\DB\Types;
use PHPUnit\Framework\TestCase;

/**
 * Migrations keep their tables, column lists, renames and summary lines in JSON files beside them. Each file holds
 * them in the shape and order the migration used as constants before: tables in creation order, columns as
 * [type, options] or [name, type, options], indexes as [columns, unique] or name => column.
 *
 * @spec exclude Refactoring test without behaviour of its own (#19399).
 */
#[CoversClass(\OCA\OpenRegister\Migration\MigrationData::class)]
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
			'import preview'  => ['import-preview-tables.json', ['openregister_import_previews', 'openregister_import_preview_rows']],
			'bulk job'        => ['bulk-job-tables.json', ['openregister_bulk_jobs', 'openregister_bulk_job_members']],
		];
	}

	/**
	 * @param string       $name   The data file's name in lib/Migration.
	 * @param list<string> $tables The tables it holds, in creation order.
	 *
	 * @return void
	 */
	#[DataProvider('tableFiles')]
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

	public function testTheProcessingActivityRenamesMapEveryDutchColumnAndLegalBasis(): void {
		$data = self::read('processing-activity-renames.json');

		$this->assertSame(['column_map', 'legal_basis_value_map'], array_keys($data));
		$this->assertCount(13, $data['column_map']);
		$this->assertSame('legal_basis', $data['column_map']['rechtsgrond']);
		$this->assertSame('dpo_contact_details', $data['column_map']['contactgegevens_fg']);
		$this->assertSame(
			['consent', 'contract', 'legal_obligation', 'vital_interests', 'public_task', 'legitimate_interest'],
			array_values($data['legal_basis_value_map'])
		);
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: string}>
	 */
	public static function columnFiles(): array {
		return [
			'organisation lifecycle' => ['organisation-lifecycle-columns.json', 'organisation_columns', 'status'],
			'configuration source'   => ['configuration-source-columns.json', 'columns', 'source_type'],
		];
	}

	/**
	 * @param string $name  The data file's name in lib/Migration.
	 * @param string $key   The key that holds the columns.
	 * @param string $first The first column added.
	 *
	 * @return void
	 */
	#[DataProvider('columnFiles')]
	public function testEachColumnFileHoldsTypeAndOptionsPerColumn(string $name, string $key, string $first): void {
		$columns = self::read($name)[$key];

		$this->assertSame($first, array_key_first($columns));
		foreach ($columns as $column => [$type, $options]) {
			$this->assertIsString($type, $column);
			$this->assertIsArray($options, $column);
		}
	}

	public function testTheConfigurationSourceIndexesNameColumnsItAdds(): void {
		$data = self::read('configuration-source-columns.json');

		$this->assertSame(['openregister_config_source_type_idx' => 'source_type', 'openregister_config_app_idx' => 'app'], $data['indexes']);
		$this->assertSame([Types::STRING, ['notnull' => false, 'length' => 255, 'default' => 'main']], $data['columns']['github_branch']);
		$this->assertSame([Types::INTEGER, ['notnull' => false, 'default' => null]], $data['columns']['organisation']);
	}

	public function testTheSourceSyncColumnsAreListedPerTableAsNameTypeOptions(): void {
		$columns = self::read('source-sync-columns.json')['columns'];

		$this->assertSame(['openregister_sources', 'openregister_sync_records'], array_keys($columns));
		$this->assertSame(['max_items_per_run', Types::INTEGER, ['notnull' => false, 'unsigned' => true]], $columns['openregister_sources'][9]);
		$this->assertSame(['tombstoned', Types::BOOLEAN, ['notnull' => false, 'default' => false]], $columns['openregister_sync_records'][1]);
	}

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function summaryFiles(): array {
		return [
			'embedding model'        => ['embedding-model-summary.json', '🎉 Embedding model tracking added successfully!'],
			'organisation hierarchy' => ['organisation-hierarchy-summary.json', '🎉 Organisation hierarchy support added successfully!'],
		];
	}

	/**
	 * @param string $name     The data file's name in lib/Migration.
	 * @param string $headline The summary's headline.
	 *
	 * @return void
	 */
	#[DataProvider('summaryFiles')]
	public function testEachSummaryIsAListOfLinesFramedByBlanks(string $name, string $headline): void {
		$summary = self::read($name)['summary'];

		$this->assertTrue(array_is_list($summary));
		$this->assertCount(18, $summary);
		$this->assertSame(['', $headline], array_slice($summary, 0, 2));
		$this->assertSame('', end($summary));
	}

	public function testTheGroupsColumnsAreListedPerTable(): void {
		$tables = self::read('groups-columns.json')['missing_columns'];

		$this->assertSame(['openregister_objects', 'openregister_schemas', 'openregister_registers'], array_keys($tables));
		$this->assertSame(['groups', 'immutable', 'configuration'], array_keys($tables['openregister_schemas']));
		$this->assertSame([Types::JSON, ['notnull' => false]], $tables['openregister_objects']['groups']);
	}

	public function testThePublicationFieldsKeepTheirNounsAndCommentTemplates(): void {
		$data = self::read('publication-fields.json');

		$this->assertSame(['tables', 'comments', 'closing'], array_keys($data));
		$this->assertSame(['openregister_schemas' => 'schema', 'openregister_registers' => 'register'], $data['tables']);
		$this->assertSame(['published', 'depublished'], array_keys($data['comments']));
		$this->assertStringContainsString('%s', $data['comments']['published']);
		$this->assertSame('✅ Publication fields added successfully', $data['closing'][0]);
	}

	public function testTheOrganisationUuidColumnsKeepTheirLengths(): void {
		$data = self::read('organisation-uuid-columns.json');

		$this->assertSame(['configurations' => 36, 'agents' => 255, 'applications' => 255], $data['integer_tables']);
		$this->assertTrue(array_is_list($data['summary']));
		$this->assertCount(7, $data['summary']);
	}

	/**
	 * @return array<string, array{0: string, 1: string, 2: list<string>}>
	 */
	public static function nameLists(): array {
		return [
			'old processing activity columns' => ['old-processing-activity-columns.json', 'old_dutch_columns', ['naam', 'beschrijving']],
			'linked entity columns'           => ['linked-entity-columns.json', 'linked_columns', ['_mail', '_contacts']],
			'linked entity tables'            => ['linked-entity-columns.json', 'entity_tables', ['openregister_registers', 'openregister_schemas']],
			'objects published indexes'       => [
				'objects-published-indexes.json',
				'objects_published_indexes',
				['objects_published_idx', 'objects_depublished_idx'],
			],
		];
	}

	/**
	 * @param string       $name  The data file's name in lib/Migration.
	 * @param string       $key   The key that holds the list.
	 * @param list<string> $first Its first entries.
	 *
	 * @return void
	 */
	#[DataProvider('nameLists')]
	public function testEachNameListKeepsItsOrder(string $name, string $key, array $first): void {
		$list = self::read($name)[$key];

		$this->assertTrue(array_is_list($list));
		$this->assertSame($first, array_slice($list, 0, count($first)));
		$this->assertSame($list, array_values(array_unique($list)));
	}

	public function testTheColumnFilesOfTheLaterMigrationsKeepTheirShapes(): void {
		$added = self::read('size-and-publication-columns.json')['added_columns'];
		$this->assertSame(['openregister_schemas', 'openregister_objects', 'openregister_audit_trails'], array_keys($added));
		$this->assertSame(['size', 'published', 'depublished'], array_keys($added['openregister_objects']));

		$fileActions = self::read('file-action-columns.json')['file_action_columns'];
		$this->assertSame(['description', 'category', 'locked_by', 'locked_at'], array_slice(array_keys($fileActions), 0, 4));

		$views = self::read('view-columns.json')['view_columns'];
		$this->assertSame(['query', 'favored_by'], array_keys($views));
	}

	public function testTheRemainingColumnFilesKeepTheirTablesAndKeys(): void {
		$timers = self::read('flow-timer-event-columns.json')['columns_by_table'];
		$this->assertSame(['openregister_flow_timers', 'openregister_flow_timer_events'], array_keys($timers));

		$mandate = self::read('task-mandate-columns.json')['added_columns'];
		$this->assertSame(['openregister_tasks', 'openregister_task_audit'], array_keys($mandate));
		$this->assertSame([Types::STRING, ['notnull' => false, 'length' => 128]], $mandate['openregister_tasks']['required_mandate']);

		$organisation = self::read('organisation-ownership-columns.json');
		$this->assertSame(['organisation_columns', 'unique_indexes'], array_keys($organisation));
		$this->assertSame(['users', 'owner', 'slug'], array_slice(array_keys($organisation['organisation_columns']), 0, 3));

		$objects = self::read('object-register-columns.json');
		$this->assertSame(['folder'], array_keys($objects['register_columns']));
		$this->assertSame(['locked', 'owner', 'authorization'], array_slice(array_keys($objects['object_columns']), 0, 3));
	}
}
