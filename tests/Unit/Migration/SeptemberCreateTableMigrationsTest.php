<?php

/**
 * Eighteen create-table migrations of September 2026 (timeline, configuration sets, favourites,
 * object relations, rule runs, bulk jobs, content reports, API calls, state history, presence,
 * job runs, registry subscriptions, erasure previews, access links, note versions, calendar
 * feeds, subject exports and watchers).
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

use OCA\OpenRegister\Migration\Version1Date20260911170000;
use OCA\OpenRegister\Migration\Version1Date20260913190000;
use OCA\OpenRegister\Migration\Version1Date20260914160000;
use OCA\OpenRegister\Migration\Version1Date20260914210000;
use OCA\OpenRegister\Migration\Version1Date20260915020000;
use OCA\OpenRegister\Migration\Version1Date20260915030000;
use OCA\OpenRegister\Migration\Version1Date20260915061500;
use OCA\OpenRegister\Migration\Version1Date20260915114700;
use OCA\OpenRegister\Migration\Version1Date20260915120000;
use OCA\OpenRegister\Migration\Version1Date20260915204500;
use OCA\OpenRegister\Migration\Version1Date20260915224500;
use OCA\OpenRegister\Migration\Version1Date20260916070000;
use OCA\OpenRegister\Migration\Version1Date20260916111500;
use OCA\OpenRegister\Migration\Version1Date20260916141000;
use OCA\OpenRegister\Migration\Version1Date20260916230800;
use OCA\OpenRegister\Migration\Version1Date20260918154500;
use OCA\OpenRegister\Migration\Version1Date20260918210000;
use OCA\OpenRegister\Migration\Version1Date20260918210700;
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
 * @covers \OCA\OpenRegister\Migration\Version1Date20260911170000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260913190000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260914160000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260914210000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915020000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915030000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915061500
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915114700
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915204500
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915224500
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916070000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916111500
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916141000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916230800
 * @covers \OCA\OpenRegister\Migration\Version1Date20260918154500
 * @covers \OCA\OpenRegister\Migration\Version1Date20260918210000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260918210700
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class SeptemberCreateTableMigrationsTest extends TestCase {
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
			'Version1Date20260915120000' => [
				Version1Date20260915120000::class,
				[
					'openregister_timeline_entries' => [
						['id', 'uuid', 'object_uuid', 'register', 'schema', 'comment_id', 'kind', 'author', 'visibility', 'message', 'fields', 'follow_up', 'closed_by', 'closed_at', 'pinned', 'pinned_by', 'pinned_at', 'language', 'raw_source', 'raw_headers', 'siblings', 'created', 'updated'],
						['idx_or_tlentry_uuid', 'idx_or_tlentry_comment', 'idx_or_tlentry_object', 'idx_or_tlentry_vis', 'idx_or_tlentry_followup', 'idx_or_tlentry_author'],
					],
					'openregister_timeline_kinds' => [
						['id', 'uuid', 'slug', 'title', 'description', 'properties', 'required', 'follow_up', 'register', 'schema', 'created', 'updated'],
						['idx_or_tlkind_slug', 'idx_or_tlkind_scope'],
					],
					'openregister_reference_patterns' => [
						['id', 'uuid', 'slug', 'title', 'pattern', 'register', 'schema', 'target_property', 'url_template', 'enabled', 'created', 'updated'],
						['idx_or_refpat_slug', 'idx_or_refpat_enabled'],
					],
					'openregister_entry_references' => [
						['id', 'entry_uuid', 'source_uuid', 'target_uuid', 'code', 'pattern_slug', 'url', 'created'],
						['idx_or_entryref_entry', 'idx_or_entryref_source', 'idx_or_entryref_target'],
					],
					'openregister_text_blocks' => [
						['id', 'uuid', 'slug', 'title', 'body', 'register', 'schema', 'group_id', 'created', 'updated'],
						['idx_or_textblock_slug', 'idx_or_textblock_scope', 'idx_or_textblock_group'],
					],
				],
			],
			'Version1Date20260915224500' => [
				Version1Date20260915224500::class,
				[
					'openregister_config_sets' => [
						['id', 'uuid', 'name', 'description', 'state', 'created_by', 'approved_by', 'approved_at', 'deployment_uuid', 'created', 'updated'],
						['idx_or_cfgset_uuid', 'idx_or_cfgset_state', 'idx_or_cfgset_author'],
					],
					'openregister_config_drafts' => [
						['id', 'uuid', 'set_uuid', 'layer', 'layer_ref', 'config_key', 'base_value', 'base_present', 'draft_value', 'removes', 'created_by', 'created', 'updated'],
						['idx_or_cfgdraft_uuid', 'idx_or_cfgdraft_set', 'idx_or_cfgdraft_addr'],
					],
					'openregister_config_deployments' => [
						['id', 'uuid', 'name', 'set_uuid', 'author', 'approver', 'deployed_by', 'deployed_at', 'restores_uuid', 'changes', 'change_count', 'state', 'created'],
						['idx_or_cfgdep_uuid', 'idx_or_cfgdep_set', 'idx_or_cfgdep_restores', 'idx_or_cfgdep_when'],
					],
					'openregister_config_values' => [
						['id', 'uuid', 'layer', 'layer_ref', 'config_key', 'config_value', 'deployment_uuid', 'bundle_uuid', 'updated_by', 'created', 'updated'],
						['idx_or_cfgval_uuid', 'idx_or_cfgval_addr', 'idx_or_cfgval_key', 'idx_or_cfgval_dep'],
					],
				],
			],
			'Version1Date20260915061500' => [
				Version1Date20260915061500::class,
				[
					'openregister_favourites' => [
						['id', 'user_id', 'object_uuid', 'register', 'schema', 'created'],
						['or_fav_user_object', 'or_fav_object', 'or_fav_user_scope'],
					],
					'openregister_object_views' => [
						['id', 'user_id', 'object_uuid', 'register', 'schema', 'viewed_at', 'created'],
						['or_objview_user_object', 'or_objview_object', 'or_objview_user_time'],
					],
				],
			],
			'Version1Date20260915030000' => [
				Version1Date20260915030000::class,
				[
					'openregister_object_relations' => [
						['id', 'uuid', 'source_uuid', 'source_register', 'source_schema', 'target_uuid', 'target_register', 'target_schema', 'target_url', 'target_title', 'kind', 'relation_type', 'label', 'inverse_label', 'symmetric', 'origin', 'source_entry', 'inherited', 'anchor', 'created_by', 'created', 'updated'],
						['idx_or_objrel_uuid', 'idx_or_objrel_source', 'idx_or_objrel_target', 'idx_or_objrel_kind', 'idx_or_objrel_anchor'],
					],
				],
			],
			'Version1Date20260915020000' => [
				Version1Date20260915020000::class,
				[
					'openregister_rule_runs' => [
						['id', 'rule_id', 'schema_slug', 'register_slug', 'object_uuid', 'verdict', 'operand', 'operand_value', 'message', 'actor', 'created'],
						['or_rulerun_rule_idx', 'or_rulerun_verdict_idx', 'or_rulerun_created_idx', 'or_rulerun_object_idx'],
					],
					'openregister_rule_summaries' => [
						['id', 'rule_id', 'schema_slug', 'last_run', 'last_verdict', 'last_error', 'last_error_at'],
						['or_rulesum_rule_idx', 'or_rulesum_schema_idx'],
					],
				],
			],
			'Version1Date20260914210000' => [
				Version1Date20260914210000::class,
				[
					'openregister_bulk_jobs' => [
						['id', 'uuid', 'action', 'parameters', 'selection_type', 'selection', 'register_id', 'schema_id', 'justification', 'state', 'total', 'processed', 'applied', 'skipped', 'refused', 'failed', 'cursor', 'report', 'started_by', 'created', 'updated'],
						['idx_or_bulkjob_uuid', 'idx_or_bulkjob_actor', 'idx_or_bulkjob_state'],
					],
					'openregister_bulk_job_members' => [
						['id', 'job_id', 'object_uuid', 'outcome', 'reason', 'schema_version', 'added_at_commit', 'applied_at', 'created', 'updated'],
						['idx_or_bulkmem_job', 'idx_or_bulkmem_outcome', 'idx_or_bulkmem_applied', 'idx_or_bulkmem_unique'],
					],
				],
			],
			'Version1Date20260916230800' => [
				Version1Date20260916230800::class,
				[
					'openregister_content_reports' => [
						['id', 'uuid', 'object_uuid', 'register', 'schema', 'reason', 'reported_by', 'status', 'copy', 'copy_hash', 'reviewer_group', 'retention_period', 'expires', 'removed_at', 'removal_audit', 'organisation_id', 'created', 'updated'],
						['or_creport_uuid_uniq', 'or_creport_object_idx', 'or_creport_status_idx', 'or_creport_expires_idx'],
					],
				],
			],
			'Version1Date20260916070000' => [
				Version1Date20260916070000::class,
				[
					'openregister_api_calls' => [
						['id', 'principal', 'route', 'method', 'api_version', 'call_count', 'first_seen', 'last_seen'],
						['idx_or_apicall_unique', 'idx_or_apicall_seen', 'idx_or_apicall_version', 'idx_or_apicall_principal'],
					],
				],
			],
			'Version1Date20260918210000' => [
				Version1Date20260918210000::class,
				[
					'openregister_state_history' => [
						['id', 'object_uuid', 'register', 'schema', 'property', 'value', 'entered_at', 'left_at'],
						['idx_or_sthist_obj', 'idx_or_sthist_value', 'idx_or_sthist_entered'],
					],
				],
			],
			'Version1Date20260918154500' => [
				Version1Date20260918154500::class,
				[
					'openregister_presence' => [
						['id', 'user_id', 'object_uuid', 'arrived_at', 'last_seen'],
						['idx_or_presence_one', 'idx_or_presence_live', 'idx_or_presence_stale'],
					],
				],
			],
			'Version1Date20260918210700' => [
				Version1Date20260918210700::class,
				[
					'openregister_job_runs' => [
						['id', 'job_class', 'argument_digest', 'started', 'ended', 'duration_ms', 'outcome', 'message', 'details', 'cause', 'actor'],
						['or_jobrun_started_idx', 'or_jobrun_job_idx', 'or_jobrun_outcome_idx'],
					],
				],
			],
			'Version1Date20260911170000' => [
				Version1Date20260911170000::class,
				[
					'openregister_registry_subs' => [
						['id', 'object_uuid', 'register', 'schema', 'registry', 'identity_value', 'state', 'last_update_at', 'last_update_source', 'refusal_reason', 'created_at', 'updated_at'],
						['or_registry_sub_object', 'or_registry_sub_lookup', 'or_registry_sub_state_updated'],
					],
				],
			],
			'Version1Date20260915114700' => [
				Version1Date20260915114700::class,
				[
					'openregister_erasure_previews' => [
						['id', 'uuid', 'subject', 'subject_type', 'erase_mode', 'request_id', 'digest', 'report', 'outcome', 'status', 'created_by', 'approved_by', 'approved_at', 'consumed_at', 'created', 'updated'],
						['idx_or_erasprev_uuid', 'idx_or_erasprev_subject', 'idx_or_erasprev_status', 'idx_or_erasprev_actor', 'idx_or_erasprev_request'],
					],
				],
			],
			'Version1Date20260915204500' => [
				Version1Date20260915204500::class,
				[
					'openregister_access_links' => [
						['id', 'uuid', 'anchor', 'subject_type', 'subject_id', 'capabilities', 'label', 'password_hash', 'created_by', 'created', 'expires_at', 'revoked_at', 'disabled', 'last_used_at', 'use_count'],
						['or_alink_anchor', 'or_alink_uuid', 'or_alink_creator', 'or_alink_subject'],
					],
				],
			],
			'Version1Date20260916141000' => [
				Version1Date20260916141000::class,
				[
					'openregister_note_versions' => [
						['id', 'uuid', 'comment_id', 'message', 'author', 'author_type', 'edited_by', 'edited_at', 'created'],
						['idx_or_notever_uuid', 'idx_or_notever_comment', 'idx_or_notever_when'],
					],
				],
			],
			'Version1Date20260914160000' => [
				Version1Date20260914160000::class,
				[
					'openregister_calendar_feeds' => [
						['id', 'token', 'user_id', 'scope_type', 'scope_id', 'label', 'created_at', 'expires_at', 'revoked_at', 'last_read_at'],
						['idx_or_calfeed_token', 'idx_or_calfeed_user'],
					],
				],
			],
			'Version1Date20260916111500' => [
				Version1Date20260916111500::class,
				[
					'openregister_subject_exports' => [
						['id', 'uuid', 'subject', 'subject_type', 'status', 'requested_by', 'request_id', 'object_count', 'content_hash', 'error', 'ready_at', 'expires_at', 'delivered_at', 'created', 'updated'],
						['idx_or_subjexp_uuid', 'idx_or_subjexp_subject', 'idx_or_subjexp_actor', 'idx_or_subjexp_expiry'],
					],
				],
			],
			'Version1Date20260913190000' => [
				Version1Date20260913190000::class,
				[
					'openregister_watchers' => [
						['id', 'user_id', 'object_uuid', 'register', 'schema', 'created'],
						['or_watcher_user_object', 'or_watcher_object', 'or_watcher_user_scope'],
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
