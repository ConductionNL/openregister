<?php

/**
 * The fourteen link-table migrations of 25 May 2026 (Deck, Mail, Talk, Flow, Polls, Bookmarks,
 * Photos, Analytics, Maps, Collectives, Cospend, Time Tracker, XWiki and OpenProject links).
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

use OCA\OpenRegister\Migration\Version1Date20260525000000;
use OCA\OpenRegister\Migration\Version1Date20260525100000;
use OCA\OpenRegister\Migration\Version1Date20260525110000;
use OCA\OpenRegister\Migration\Version1Date20260525120000;
use OCA\OpenRegister\Migration\Version1Date20260525130000;
use OCA\OpenRegister\Migration\Version1Date20260525140000;
use OCA\OpenRegister\Migration\Version1Date20260525170000;
use OCA\OpenRegister\Migration\Version1Date20260525180000;
use OCA\OpenRegister\Migration\Version1Date20260525190000;
use OCA\OpenRegister\Migration\Version1Date20260525200000;
use OCA\OpenRegister\Migration\Version1Date20260525210000;
use OCA\OpenRegister\Migration\Version1Date20260525220000;
use OCA\OpenRegister\Migration\Version1Date20260525230000;
use OCA\OpenRegister\Migration\Version1Date20260525240000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each step creates its link table on a fresh install, adds only the missing columns and
 * indexes to a table from an older release, and leaves a current table alone.
 *
 * The schema is a small stateful fake: a column or index the step adds is there for the
 * step's own later checks, as on a real schema, and adding one twice is recorded so a
 * test can fail on it (Nextcloud would refuse the duplicate).
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525110000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525120000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525130000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525170000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525180000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525190000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525200000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525210000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525220000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525230000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260525240000
 *
 * @spec openspec/specs/nextcloud-entity-relations/spec.md
 */
class IntegrationLinkTableMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Tables of the fake schema: name => [columns => list, indexes => list, unique => list, primary => list].
	 *
	 * @var array<string, array{columns: list<string>, indexes: list<string>, unique: list<string>, primary: list<string>}>
	 */
	private array $tables = [];

	/**
	 * Tables the step created.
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
	 * Per step: class, table, columns on create (in order), indexes on create, the unique index,
	 * columns an older table may lack (in order), indexes an older table may lack.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: string, 2: list<string>, 3: list<string>, 4: string, 5: list<string>, 6: list<string>}>
	 */
	public static function steps(): array {
		return [
			'Version1Date20260525000000' => [
				Version1Date20260525000000::class,
				'openregister_deck_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'board_id', 'stack_id', 'card_id', 'card_title', 'due_date', 'labels', 'assignees', 'linked_by', 'linked_at'],
				['idx_deck_object_card', 'idx_deck_object', 'idx_deck_board', 'idx_deck_schema'],
				'idx_deck_object_card',
				['schema_id', 'due_date', 'labels', 'assignees'],
				['idx_deck_schema'],
			],
			'Version1Date20260525100000' => [
				Version1Date20260525100000::class,
				'openregister_email_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'mail_account_id', 'mail_message_id', 'mail_message_uid', 'subject', 'sender', 'mail_date', 'metadata', 'linked_by', 'linked_at'],
				['idx_email_object_message', 'idx_email_object', 'idx_email_account_message', 'idx_email_sender', 'idx_email_schema'],
				'idx_email_object_message',
				['schema_id', 'register_id', 'mail_date', 'metadata'],
				['idx_email_schema', 'idx_email_object_message'],
			],
			'Version1Date20260525110000' => [
				Version1Date20260525110000::class,
				'openregister_talk_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'room_token', 'room_id', 'room_name', 'room_type', 'subtitle', 'participant_count', 'last_message_data', 'last_activity', 'linked_by', 'linked_at'],
				['idx_talk_object_room', 'idx_talk_object', 'idx_talk_room_token', 'idx_talk_schema'],
				'idx_talk_object_room',
				['schema_id', 'subtitle', 'participant_count', 'last_message_data', 'last_activity'],
				['idx_talk_schema'],
			],
			'Version1Date20260525120000' => [
				Version1Date20260525120000::class,
				'openregister_flow_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'operation_id', 'operation_class', 'operation_name', 'entity_type', 'enabled', 'linked_by', 'linked_at'],
				['idx_flow_object_op', 'idx_flow_object', 'idx_flow_op', 'idx_flow_schema'],
				'idx_flow_object_op',
				['schema_id', 'operation_class', 'operation_name', 'entity_type', 'enabled'],
				['idx_flow_schema'],
			],
			'Version1Date20260525130000' => [
				Version1Date20260525130000::class,
				'openregister_poll_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'poll_id', 'poll_title', 'poll_type', 'deadline', 'voter_count', 'option_count', 'closed', 'linked_by', 'linked_at'],
				['idx_poll_object_poll', 'idx_poll_object', 'idx_poll_poll', 'idx_poll_schema'],
				'idx_poll_object_poll',
				['schema_id', 'poll_title', 'poll_type', 'deadline', 'voter_count', 'option_count', 'closed'],
				['idx_poll_schema'],
			],
			'Version1Date20260525140000' => [
				Version1Date20260525140000::class,
				'openregister_bookmark_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'bookmark_id', 'title', 'url', 'description', 'tags', 'added_at', 'linked_by', 'linked_at'],
				['idx_bm_object_bm', 'idx_bm_object', 'idx_bm_register', 'idx_bm_schema', 'idx_bm_bookmark'],
				'idx_bm_object_bm',
				['schema_id', 'title', 'url', 'description', 'tags', 'added_at'],
				['idx_bm_schema'],
			],
			'Version1Date20260525170000' => [
				Version1Date20260525170000::class,
				'openregister_photo_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'album_id', 'album_name', 'cover_photo_url', 'photo_count', 'last_edited', 'linked_by', 'linked_at'],
				['idx_photo_object_album', 'idx_photo_object', 'idx_photo_register', 'idx_photo_schema'],
				'idx_photo_object_album',
				['schema_id', 'cover_photo_url', 'photo_count', 'last_edited'],
				['idx_photo_schema'],
			],
			'Version1Date20260525180000' => [
				Version1Date20260525180000::class,
				'openregister_analytics_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'report_id', 'report_title', 'report_type', 'subheader', 'created_at', 'modified_at', 'linked_by', 'linked_at'],
				['idx_analytics_object_report', 'idx_analytics_object', 'idx_analytics_register', 'idx_analytics_schema'],
				'idx_analytics_object_report',
				['schema_id', 'report_type', 'subheader', 'created_at', 'modified_at'],
				['idx_analytics_schema'],
			],
			'Version1Date20260525190000' => [
				Version1Date20260525190000::class,
				'openregister_map_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'favorite_id', 'name', 'category', 'lat', 'lng', 'comment', 'linked_by', 'linked_at'],
				['idx_map_object_fav', 'idx_map_object', 'idx_map_register', 'idx_map_schema'],
				'idx_map_object_fav',
				['schema_id', 'category', 'comment'],
				['idx_map_schema'],
			],
			'Version1Date20260525200000' => [
				Version1Date20260525200000::class,
				'openregister_collective_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'page_id', 'collective_id', 'collective_name', 'page_title', 'slug', 'emoji', 'last_modified', 'url', 'linked_by', 'linked_at'],
				['idx_coll_object_page', 'idx_coll_object', 'idx_coll_register', 'idx_coll_schema'],
				'idx_coll_object_page',
				['schema_id', 'slug', 'emoji', 'last_modified', 'url'],
				['idx_coll_schema'],
			],
			'Version1Date20260525210000' => [
				Version1Date20260525210000::class,
				'openregister_cospend_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'entry_type', 'project_id', 'bill_id', 'name', 'amount', 'currency', 'linked_by', 'linked_at'],
				['idx_cospend_unique', 'idx_cospend_object', 'idx_cospend_register', 'idx_cospend_schema'],
				'idx_cospend_unique',
				['schema_id', 'bill_id', 'amount', 'currency'],
				['idx_cospend_schema'],
			],
			'Version1Date20260525220000' => [
				Version1Date20260525220000::class,
				'openregister_timetracker_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'entry_type', 'client_id', 'task_id', 'time_id', 'name', 'duration', 'billable', 'started_at', 'linked_by', 'linked_at'],
				['idx_tt_object_entry', 'idx_tt_object', 'idx_tt_register', 'idx_tt_schema'],
				'idx_tt_object_entry',
				['schema_id', 'duration', 'billable', 'started_at'],
				['idx_tt_schema'],
			],
			'Version1Date20260525230000' => [
				Version1Date20260525230000::class,
				'openregister_xwiki_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'page_reference', 'space', 'title', 'url', 'cached_at', 'linked_by', 'linked_at'],
				['idx_xwiki_object_page', 'idx_xwiki_object', 'idx_xwiki_register', 'idx_xwiki_schema'],
				'idx_xwiki_object_page',
				['schema_id', 'space', 'url', 'cached_at'],
				['idx_xwiki_schema'],
			],
			'Version1Date20260525240000' => [
				Version1Date20260525240000::class,
				'openregister_openproject_links',
				['id', 'object_uuid', 'register_id', 'schema_id', 'work_package_id', 'subject', 'type', 'status', 'priority', 'assignee', 'project', 'url', 'cached_at', 'linked_by', 'linked_at'],
				['idx_op_object_wp', 'idx_op_object', 'idx_op_register', 'idx_op_schema'],
				'idx_op_object_wp',
				['schema_id', 'type', 'status', 'priority', 'assignee', 'project', 'url', 'cached_at'],
				['idx_op_schema'],
			],
		];
	}//end steps()

	/**
	 * On a fresh install the step creates the table with every column and index, keyed on id,
	 * and its upgrade pass adds nothing a second time.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param string $table Its table.
	 * @param list<string> $columns Columns on create, in order.
	 * @param list<string> $indexes Indexes on create.
	 * @param string $unique The unique index.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-entity-relations/spec.md
	 */
	#[DataProvider('steps')]
	public function testAFreshInstallCreatesTheWholeTable(string $class, string $table, array $columns, array $indexes, string $unique): void {
		$schema = $this->runStep($class);

		$this->assertSame([$table], $this->created);
		$this->assertSame($columns, $this->tables[$table]['columns']);
		$this->assertEqualsCanonicalizing($indexes, $this->tables[$table]['indexes']);
		$this->assertSame([$unique], $this->tables[$table]['unique']);
		$this->assertSame(['id'], $this->tables[$table]['primary']);
		$this->assertSame([], $this->duplicates);
		$this->assertInstanceOf(ISchemaWrapper::class, $schema);
	}//end testAFreshInstallCreatesTheWholeTable()

	/**
	 * A table from an older release gets exactly the columns and indexes it lacks, in order,
	 * and is not created again.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param string $table Its table.
	 * @param list<string> $columns Columns on create, in order.
	 * @param list<string> $indexes Indexes on create.
	 * @param string $unique The unique index.
	 * @param list<string> $newColumns Columns an older table lacks, in order.
	 * @param list<string> $newIndexes Indexes an older table lacks.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-entity-relations/spec.md
	 */
	#[DataProvider('steps')]
	public function testAnOlderTableGetsOnlyWhatItLacks(
		string $class,
		string $table,
		array $columns,
		array $indexes,
		string $unique,
		array $newColumns,
		array $newIndexes,
	): void {
		$oldColumns = array_values(array_diff($columns, $newColumns));
		$oldIndexes = array_values(array_diff($indexes, $newIndexes));
		$this->tables[$table] = ['columns' => $oldColumns, 'indexes' => $oldIndexes, 'unique' => [], 'primary' => ['id']];

		$this->runStep($class);

		$this->assertSame([], $this->created);
		$this->assertSame(array_merge($oldColumns, $newColumns), $this->tables[$table]['columns']);
		$this->assertEqualsCanonicalizing($indexes, $this->tables[$table]['indexes']);
		$this->assertSame([], $this->duplicates);
		$this->assertNotSame([], $newColumns, 'every step upgrades an older table');
	}//end testAnOlderTableGetsOnlyWhatItLacks()

	/**
	 * A table that already has every column and index is left as it is.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param string $table Its table.
	 * @param list<string> $columns Columns on create, in order.
	 * @param list<string> $indexes Indexes on create.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/nextcloud-entity-relations/spec.md
	 */
	#[DataProvider('steps')]
	public function testACurrentTableIsLeftAlone(string $class, string $table, array $columns, array $indexes): void {
		$this->tables[$table] = ['columns' => $columns, 'indexes' => $indexes, 'unique' => [], 'primary' => ['id']];

		$this->runStep($class);

		$this->assertSame([], $this->created);
		$this->assertSame($columns, $this->tables[$table]['columns']);
		$this->assertSame($indexes, $this->tables[$table]['indexes']);
		$this->assertSame([], $this->duplicates);
	}//end testACurrentTableIsLeftAlone()

	/**
	 * Runs the step against the fake schema.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 *
	 * @return ISchemaWrapper|null What the step returns.
	 */
	private function runStep(string $class): ?ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => isset($this->tables[$name]));
		$schema->method('createTable')->willReturnCallback(
			function (string $name) {
				$this->created[] = $name;
				$this->tables[$name] = ['columns' => [], 'indexes' => [], 'unique' => [], 'primary' => []];
				return $this->fakeTable($name);
			}
		);
		$schema->method('getTable')->willReturnCallback(fn (string $name) => $this->fakeTable($name));

		/** @var SimpleMigrationStep $step */
		$step = new $class();

		return $step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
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
		$addIndex = function (array $columns, string $index, bool $unique) use ($name, $table) {
			if (in_array($index, $this->tables[$name]['indexes'], true) === true) {
				$this->duplicates[] = $name . '.' . $index;
			}

			$this->tables[$name]['indexes'][] = $index;
			if ($unique === true) {
				$this->tables[$name]['unique'][] = $index;
			}

			return $table;
		};
		$table->method('addIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($columns, (string)$index, false));
		$table->method('addUniqueIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($columns, (string)$index, true));
		$table->method('setPrimaryKey')->willReturnCallback(
			function (array $columns) use ($name, $table) {
				$this->tables[$name]['primary'] = $columns;
				return $table;
			}
		);

		return $table;
	}//end fakeTable()
}//end class
