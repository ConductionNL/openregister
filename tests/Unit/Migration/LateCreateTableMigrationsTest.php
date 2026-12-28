<?php

/**
 * Twelve create-table migrations of November and December 2026 (configuration bindings, file
 * digests, scheduled messages, mail headers, redaction review marks, custody, quality audits,
 * search and object indexes, event snapshots, audit tombstones and import provenance).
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

use OCA\OpenRegister\Migration\Version1Date20261112000000;
use OCA\OpenRegister\Migration\Version1Date20261113100000;
use OCA\OpenRegister\Migration\Version1Date20261113190000;
use OCA\OpenRegister\Migration\Version1Date20261113200100;
use OCA\OpenRegister\Migration\Version1Date20261114100200;
use OCA\OpenRegister\Migration\Version1Date20261114100300;
use OCA\OpenRegister\Migration\Version1Date20261114130000;
use OCA\OpenRegister\Migration\Version1Date20261205140000;
use OCA\OpenRegister\Migration\Version1Date20261205150000;
use OCA\OpenRegister\Migration\Version1Date20261205170000;
use OCA\OpenRegister\Migration\Version1Date20261208230000;
use OCA\OpenRegister\Migration\Version1Date20261209030000;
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
 * @covers \OCA\OpenRegister\Migration\Version1Date20261112000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261113100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261113190000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261113200100
 * @covers \OCA\OpenRegister\Migration\Version1Date20261114100200
 * @covers \OCA\OpenRegister\Migration\Version1Date20261114100300
 * @covers \OCA\OpenRegister\Migration\Version1Date20261114130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261205140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261205150000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261205170000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261208230000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261209030000
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class LateCreateTableMigrationsTest extends TestCase {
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
			'Version1Date20261112000000' => [
				Version1Date20261112000000::class,
				[
					'openregister_config_bindings' => [
						['id', 'uuid', 'bundle', 'subject', 'subject_type', 'created_by', 'created', 'updated'],
						['idx_or_cfgbind_uuid', 'idx_or_cfgbind_subject', 'idx_or_cfgbind_bundle'],
					],
				],
			],
			'Version1Date20261113100000' => [
				Version1Date20261113100000::class,
				[
					'openregister_file_digests' => [
						['id', 'uuid', 'file_id', 'object_uuid', 'sha256', 'size', 'etag', 'published_at', 'unpublished_at', 'audit_trail_uuid'],
						['idx_or_fdigest_uuid', 'idx_or_fdigest_file_open', 'idx_or_fdigest_object'],
					],
				],
			],
			'Version1Date20261113190000' => [
				Version1Date20261113190000::class,
				[
					'openregister_scheduled_messages' => [
						['id', 'channel', 'source', 'path', 'body', 'headers', 'object_uuid', 'author', 'send_at', 'state', 'attempts', 'claimed_by', 'claimed_at', 'last_error', 'response', 'message_id', 'created', 'updated'],
						['or_sched_msg_state', 'or_sched_msg_object'],
					],
				],
			],
			'Version1Date20261113200100' => [
				Version1Date20261113200100::class,
				[
					'openregister_mail_headers' => [
						['id', 'file_id', 'message_id', 'in_reply_to', 'reference_ids', 'sent_at'],
						['or_mail_headers_file', 'or_mail_headers_msgid', 'or_mail_headers_reply'],
					],
				],
			],
			'Version1Date20261114100200' => [
				Version1Date20261114100200::class,
				[
					'openregister_redaction_review_marks' => [
						['id', 'file_id', 'run_fingerprint', 'checked_by', 'checked_at'],
						['idx_or_review_mark_file'],
					],
				],
			],
			'Version1Date20261114100300' => [
				Version1Date20261114100300::class,
				[
					'openregister_custody' => [
						['id', 'original_file_id', 'copy_file_id', 'object_uuid', 'retention', 'published_at', 'delete_after', 'status', 'outcome_at', 'outcome_reason'],
						['idx_or_custody_original', 'idx_or_custody_copy', 'idx_or_custody_due'],
					],
				],
			],
			'Version1Date20261114130000' => [
				Version1Date20261114130000::class,
				[
					'openregister_quality_audits' => [
						['id', 'uuid', 'name', 'register_ref', 'schema_ref', 'filters', 'rules', 'tolerance', 'schedule', 'last_run_at', 'created_by', 'created', 'updated'],
						['idx_or_qaudit_uuid', 'idx_or_qaudit_schedule'],
					],
					'openregister_quality_audit_runs' => [
						['id', 'uuid', 'audit_id', 'started_at', 'started_by', 'evaluated', 'score', 'tolerance', 'verdict', 'failed'],
						['idx_or_qarun_uuid', 'idx_or_qarun_audit'],
					],
					'openregister_quality_audit_failures' => [
						['id', 'run_id', 'record', 'rules'],
						['idx_or_qafail_run'],
					],
				],
			],
			'Version1Date20261205140000' => [
				Version1Date20261205140000::class,
				[
					'openregister_search_index' => [
						['id', 'object_uuid', 'register_id', 'schema_id', 'search_text', 'indexed_at'],
						['uniq_or_search_index_uuid', 'idx_or_search_index_table'],
					],
				],
			],
			'Version1Date20261205150000' => [
				Version1Date20261205150000::class,
				[
					'openregister_object_index' => [
						['id', 'uuid', 'slug', 'uri', 'register_id', 'schema_id', 'deleted_at'],
						['or_objidx_uuid', 'or_objidx_slug', 'or_objidx_table'],
					],
				],
			],
			'Version1Date20261205170000' => [
				Version1Date20261205170000::class,
				[
					'openregister_event_snapshots' => [
						['id', 'object_uuid', 'payload', 'created'],
						['or_evsnap_created_idx'],
					],
				],
			],
			'Version1Date20261208230000' => [
				Version1Date20261208230000::class,
				[
					'openregister_audit_tombstones' => [
						['id', 'audit_id', 'audit_hash', 'reason', 'purged_at', 'keyed', 'previous_hash', 'hash'],
						['or_audtomb_audit_uniq'],
					],
				],
			],
			'Version1Date20261209030000' => [
				Version1Date20261209030000::class,
				[
					'openregister_import_provenance' => [
						['id', 'register_id', 'schema_id', 'provider', 'source_identifier', 'object_uuid', 'created'],
						['or_impprov_src_uniq', 'or_impprov_obj_idx'],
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
