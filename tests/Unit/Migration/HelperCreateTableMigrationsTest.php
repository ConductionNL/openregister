<?php

/**
 * Five migrations whose step creates tables through helper methods: text extraction (object
 * texts, chunks, entities and entity relations), webhook logs, form links, case items and
 * their audit, and flow timers with their fires and events.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251116000000;
use OCA\OpenRegister\Migration\Version1Date20251216100000;
use OCA\OpenRegister\Migration\Version1Date20260524130000;
use OCA\OpenRegister\Migration\Version1Date20260901150000;
use OCA\OpenRegister\Migration\Version1Date20260901170000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each step creates its tables with every column and index on a fresh install, creates only
 * the tables that are missing when some already exist, and changes nothing when run again.
 *
 * The schema is a small stateful fake: what the step adds is there for its later checks, as
 * on a real schema, and a column or index added twice is recorded so a test fails on it.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20251116000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251216100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260524130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260901150000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260901170000
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class HelperCreateTableMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Tables of the fake schema: name => [columns, indexes, primary].
	 *
	 * @var array<string, array{columns: list<string>, indexes: list<string>, primary: list<string>}>
	 */
	private array $tables = [];

	/**
	 * Tables the step created, in order.
	 *
	 * @var list<string>
	 */
	private array $created = [];

	/**
	 * Columns and indexes added to a table that already had them.
	 *
	 * @var list<string>
	 */
	private array $duplicates = [];

	/**
	 * Per step: the class and its tables, each with its columns (in order) and indexes.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: array<string, array{0: list<string>, 1: list<string>}>}>
	 */
	public static function steps(): array {
		return [
			'Version1Date20251116000000' => [
				Version1Date20251116000000::class,
				[
					'openregister_object_texts' => [
						['id', 'uuid', 'object_id', 'register', 'schema', 'text_blob', 'text_length', 'property_map', 'extraction_status', 'chunked', 'chunk_count', 'owner', 'organisation', 'created_at', 'updated_at'],
						['object_texts_uuid_idx', 'object_texts_object_idx', 'object_texts_register_idx', 'object_texts_schema_idx', 'object_texts_owner_idx', 'object_texts_org_idx'],
					],
					'openregister_chunks' => [
						['id', 'uuid', 'source_type', 'source_id', 'text_content', 'start_offset', 'end_offset', 'chunk_index', 'position_reference', 'language', 'language_level', 'language_confidence', 'detection_method', 'indexed', 'embedding_provider', 'overlap_size', 'vectorized', 'owner', 'organisation', 'created_at', 'updated_at'],
						['chunks_uuid_idx', 'chunks_source_idx', 'chunks_language_idx', 'chunks_level_idx', 'chunks_indexed_idx', 'chunks_vector_idx', 'chunks_owner_idx', 'chunks_org_idx'],
					],
					'openregister_entities' => [
						['id', 'uuid', 'type', 'value', 'category', 'belongs_to_entity_id', 'metadata', 'owner', 'organisation', 'detected_at', 'updated_at'],
						['entities_uuid_idx', 'entities_type_idx', 'entities_category_idx', 'entities_parent_idx', 'entities_owner_idx', 'entities_org_idx'],
					],
					'openregister_entity_relations' => [
						['id', 'entity_id', 'chunk_id', 'role', 'file_id', 'object_id', 'email_id', 'position_start', 'position_end', 'confidence', 'detection_method', 'context', 'anonymized', 'anonymized_value', 'created_at'],
						['entity_relations_entity_idx', 'entity_relations_chunk_idx', 'entity_relations_role_idx', 'entity_relations_file_idx', 'entity_relations_object_idx', 'entity_relations_email_idx', 'entity_relations_anon_idx'],
					],
				],
			],
			'Version1Date20251216100000' => [
				Version1Date20251216100000::class,
				[
					'openregister_webhook_logs' => [
						['id', 'webhook_id', 'event_class', 'payload', 'url', 'method', 'success', 'status_code', 'request_body', 'response_body', 'error_message', 'attempt', 'next_retry_at', 'created'],
						['openregister_webhook_logs_webhook_id', 'openregister_webhook_logs_success', 'openregister_webhook_logs_next_retry', 'openregister_webhook_logs_created'],
					],
				],
			],
			'Version1Date20260524130000' => [
				Version1Date20260524130000::class,
				[
					'openregister_form_links' => [
						['id', 'object_uuid', 'register_id', 'schema_id', 'form_id', 'form_hash', 'submission_id', 'title', 'status', 'expires_at', 'linked_by', 'linked_at'],
						['or_form_links_object_idx', 'or_form_links_form_idx', 'or_form_links_register_idx', 'or_form_links_unique_idx'],
					],
				],
			],
			'Version1Date20260901150000' => [
				Version1Date20260901150000::class,
				[
					'openregister_case_items' => [
						['id', 'uuid', 'item_key', 'name', 'description', 'object_uuid', 'register_id', 'schema_id', 'flow_uuid', 'flow_version', 'definition_item_key', 'origin', 'parent_item_id', 'plan_item_type', 'position', 'state', 'is_terminal', 'entered_at', 'terminated_reason', 'entry_criteria', 'exit_criteria', 'required', 'discretionary', 'repetition', 'realisation_kind', 'realisation_uuid', 'realisation_count', 'authorization_rules', 'candidate_users', 'candidate_groups', 'candidate_role', 'due_at', 'expires_at', 'doorlooptijd', 'servicenorm', 'plan_settings', 'created', 'updated', 'created_by'],
						['or_caseitem_uuid', 'or_caseitem_obj_term', 'or_caseitem_obj_parent', 'or_caseitem_type_state', 'or_caseitem_realisation', 'or_caseitem_obj_key_rep'],
					],
					'openregister_case_item_audit' => [
						['id', 'case_item_id', 'from_state', 'to_state', 'cause', 'cause_ref', 'actor', 'reason', 'authorized', 'created'],
						['or_caseaudit_item'],
					],
				],
			],
			'Version1Date20260901170000' => [
				Version1Date20260901170000::class,
				[
					'openregister_flow_timers' => [
						['id', 'uuid', 'title', 'metadata', 'subject_type', 'subject_uuid', 'organisation', 'run_uuid', 'node_id', 'app_id', 'purpose', 'legal_effect', 'on_expiry', 'anchor_event', 'anchor_offset', 'anchor_offset_unit', 'anchor_at', 'budget_value', 'budget_unit', 'consumed_value', 'running_since', 'fire_at', 'next_rung_at', 'calendar_slug', 'ladder_slug', 'escalation_rules', 'suspended_since', 'suspend_reason', 'suspended_total_seconds', 'extension_count', 'extension_max', 'state', 'supersedes_uuid', 'fired_at', 'breached', 'cancelled_at', 'cancel_reason', 'created', 'updated', 'created_by'],
						['or_flowtimer_uuid_idx', 'or_flowtimer_due_idx', 'or_flowtimer_rung_idx', 'or_flowtimer_subj_idx', 'or_flowtimer_run_idx'],
					],
					'openregister_flow_timer_fires' => [
						['id', 'timer_uuid', 'rung_key', 'fired_at', 'transition_action', 'recipient_roles', 'priority', 'inherited', 'created'],
						['or_flowtimfire_uq'],
					],
					'openregister_flow_timer_events' => [
						['id', 'timer_uuid', 'type', 'actor', 'reason', 'prior_fire_at', 'new_fire_at', 'days_impact', 'basis', 'created'],
						['or_flowtimev_timer_idx'],
					],
				],
			],
		];
	}//end steps()

	/**
	 * On a fresh install the step creates every table, in order, with every column in order,
	 * every index, and `id` as the primary key.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables Its tables.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testAFreshInstallCreatesEveryTable(string $class, array $tables): void {
		$this->runStep($class);

		$this->assertSame(array_keys($tables), $this->created);
		foreach ($tables as $name => [$columns, $indexes]) {
			$this->assertSame($columns, $this->tables[$name]['columns'], $name);
			$this->assertEqualsCanonicalizing($indexes, $this->tables[$name]['indexes'], $name);
			$this->assertSame(['id'], $this->tables[$name]['primary'], $name);
		}

		$this->assertSame([], $this->duplicates);
	}//end testAFreshInstallCreatesEveryTable()

	/**
	 * Run a second time, on the schema it produced, the step creates and adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables Its tables.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testASecondRunChangesNothing(string $class, array $tables): void {
		$this->runStep($class);
		$after = $this->tables;
		$this->created = [];

		$this->runStep($class);

		$this->assertSame([], $this->created);
		$this->assertSame($after, $this->tables);
		$this->assertSame([], $this->duplicates);
		$this->assertNotSame([], $tables);
	}//end testASecondRunChangesNothing()

	/**
	 * When one of its tables already exists, the step leaves that table as it is and still
	 * creates the others.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables Its tables.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testAnExistingTableIsLeftAlone(string $class, array $tables): void {
		$existing = array_key_last($tables);
		$this->tables[$existing] = ['columns' => ['id'], 'indexes' => [], 'primary' => ['id']];

		$this->runStep($class);

		$this->assertSame(array_values(array_diff(array_keys($tables), [$existing])), $this->created);
		$this->assertSame(['columns' => ['id'], 'indexes' => [], 'primary' => ['id']], $this->tables[$existing]);
		$this->assertSame([], $this->duplicates);
	}//end testAnExistingTableIsLeftAlone()

	/**
	 * Runs the step against the fake schema.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 *
	 * @return void
	 */
	private function runStep(string $class): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => isset($this->tables[$name]));
		$schema->method('createTable')->willReturnCallback(
			function (string $name) {
				$this->created[] = $name;
				$this->tables[$name] = ['columns' => [], 'indexes' => [], 'primary' => []];
				return $this->fakeTable($name);
			}
		);
		$schema->method('getTable')->willReturnCallback(fn (string $name) => $this->fakeTable($name));

		/** @var SimpleMigrationStep $step */
		$step = new $class();
		$step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}//end runStep()

	/**
	 * A table mock that reads and writes the fake schema's state for one table.
	 *
	 * @param string $name The table.
	 *
	 * @return \PHPUnit\Framework\MockObject\MockObject
	 */
	private function fakeTable(string $name) {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(fn (string $column): bool => in_array($column, $this->tables[$name]['columns'], true));
		$table->method('hasIndex')->willReturnCallback(fn (string $index): bool => in_array($index, $this->tables[$name]['indexes'], true));
		$table->method('addColumn')->willReturnCallback(
			function (string $column) use ($name) {
				if (in_array($column, $this->tables[$name]['columns'], true) === true) {
					$this->duplicates[] = $name . '.' . $column;
				}

				$this->tables[$name]['columns'][] = $column;
				return $this->createColumnMock();
			}
		);
		$addIndex = function (?string $index) use ($name, $table) {
			if (in_array((string)$index, $this->tables[$name]['indexes'], true) === true) {
				$this->duplicates[] = $name . '.' . $index;
			}

			$this->tables[$name]['indexes'][] = (string)$index;
			return $table;
		};
		$table->method('addIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));
		$table->method('addUniqueIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $columns) use ($name, $table) {
				$this->tables[$name]['primary'] = $columns;
				return $table;
			}
		);

		return $table;
	}//end fakeTable()
}//end class
