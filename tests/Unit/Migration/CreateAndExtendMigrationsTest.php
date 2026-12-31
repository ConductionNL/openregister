<?php

/**
 * Ten migrations whose step creates tables and adds columns to others (or to its own table
 * from an older release): contact links; configurations with register and schema
 * authorization; processing purposes with the audit-trail purpose; text disclosures with the
 * anonymisation-log steps; conversations and messages with the agent columns; flow
 * definitions and versions with the flow and run version columns; notification broadcasts
 * and receipts with the history event id; object read state with the notification-history
 * subject columns; export profiles with the scheduled-report profile link; and tenant usage
 * with the organisation lifecycle columns.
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

use OCA\OpenRegister\Migration\Version1Date20250410070338;
use OCA\OpenRegister\Migration\Version1Date20251105150000;
use OCA\OpenRegister\Migration\Version1Date20260322000000;
use OCA\OpenRegister\Migration\Version1Date20260524100000;
use OCA\OpenRegister\Migration\Version1Date20260829090000;
use OCA\OpenRegister\Migration\Version1Date20260914140000;
use OCA\OpenRegister\Migration\Version1Date20260915200000;
use OCA\OpenRegister\Migration\Version1Date20260915203000;
use OCA\OpenRegister\Migration\Version1Date20260916223000;
use OCA\OpenRegister\Migration\Version1Date20261113140000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Run on the schema of the release before it, each step creates its new table with every
 * column and index and adds its columns to the tables it extends; run again, it changes nothing.
 *
 * The schema is a small stateful fake. A table the step reads without it existing, or a column
 * or index added twice, is recorded so a test fails on it.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20250410070338
 * @covers \OCA\OpenRegister\Migration\Version1Date20251105150000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260322000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260524100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260829090000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260914140000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915200000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915203000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916223000
 * @covers \OCA\OpenRegister\Migration\Version1Date20261113140000
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class CreateAndExtendMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Tables of the fake schema: name => [columns, indexes].
	 *
	 * @var array<string, array{columns: list<string>, indexes: list<string>}>
	 */
	private array $tables = [];

	/**
	 * Tables the step created, in order.
	 *
	 * @var list<string>
	 */
	private array $created = [];

	/**
	 * Mistakes the step made: a missing table read, a column or index added twice.
	 *
	 * @var list<string>
	 */
	private array $mistakes = [];

	/**
	 * Per step: the class, the tables that exist before it (with only an id column), the tables
	 * it creates, and every table's columns (in order) and indexes afterwards.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: list<string>, 2: list<string>, 3: array<string, array{0: list<string>, 1: list<string>}>}>
	 */
	public static function steps(): array {
		return [
			'Version1Date20250410070338' => [
				Version1Date20250410070338::class,
				['openregister_registers', 'openregister_schemas'],
				['openregister_configurations'],
				[
					'openregister_registers' => [
						['id', 'authorization'],
						[],
					],
					'openregister_schemas' => [
						['id', 'authorization', 'icon'],
						[],
					],
					'openregister_configurations' => [
						['id', 'title', 'description', 'type', 'registers', 'version', 'owner', 'created', 'updated'],
						['openregister_config_type_idx', 'openregister_config_owner_idx', 'openregister_config_created_idx', 'openregister_config_updated_idx'],
					],
				],
			],
			'Version1Date20260524100000' => [
				Version1Date20260524100000::class,
				[],
				['openregister_contact_links'],
				[
					'openregister_contact_links' => [
						['id', 'object_uuid', 'register_id', 'schema_id', 'contact_uid', 'addressbook_id', 'contact_uri', 'display_name', 'email', 'phone', 'org', 'avatar_url', 'role', 'metadata', 'linked_by', 'linked_at'],
						['idx_contact_object', 'idx_contact_uid', 'idx_contact_role', 'idx_contact_object_uid_uniq'],
					],
				],
			],
			'Version1Date20260916223000' => [
				Version1Date20260916223000::class,
				['openregister_audit_trails'],
				['openregister_processing_purposes'],
				[
					'openregister_audit_trails' => [
						['id', 'purpose'],
						['or_audit_purpose_idx'],
					],
					'openregister_processing_purposes' => [
						['id', 'uuid', 'code', 'name', 'description', 'activity', 'activity_uuid', 'organisation_id', 'status', 'created', 'updated'],
						['or_purpose_code_uniq', 'or_purpose_uuid_idx', 'or_purpose_activity_idx', 'or_purpose_status_idx'],
					],
				],
			],
			'Version1Date20261113140000' => [
				Version1Date20261113140000::class,
				['openregister_anonymisation_log'],
				['openregister_text_disclosures'],
				[
					'openregister_anonymisation_log' => [
						['id', 'steps'],
						[],
					],
					'openregister_text_disclosures' => [
						['id', 'file_id', 'source_type', 'source_id', 'service', 'host', 'disclosed_at', 'bytes'],
						['idx_or_txtdisc_file', 'idx_or_txtdisc_source'],
					],
				],
			],
			'Version1Date20251105150000' => [
				Version1Date20251105150000::class,
				['openregister_agents'],
				['openregister_conversations', 'openregister_messages'],
				[
					'openregister_agents' => [
						['id', 'views', 'search_files', 'search_objects', 'is_private', 'invited_users'],
						[],
					],
					'openregister_conversations' => [
						['id', 'uuid', 'title', 'user_id', 'organisation', 'agent_id', 'metadata', 'deleted_at', 'created', 'updated'],
						['conversations_uuid_index', 'conversations_user_id_index', 'conversations_organisation_index', 'conversations_agent_id_index', 'conversations_deleted_at_index', 'conversations_created_index', 'conversations_user_org_deleted_index'],
					],
					'openregister_messages' => [
						['id', 'uuid', 'conversation_id', 'role', 'content', 'sources', 'created'],
						['messages_uuid_index', 'messages_conversation_id_index', 'messages_conversation_created_index', 'messages_role_index'],
					],
				],
			],
			'Version1Date20260829090000' => [
				Version1Date20260829090000::class,
				['openregister_flows', 'openregister_flow_runs'],
				['openregister_flow_defs', 'openregister_flow_versions'],
				[
					'openregister_flows' => [
						['id', 'version', 'lifecycle_status'],
						[],
					],
					'openregister_flow_runs' => [
						['id', 'flow_version'],
						[],
					],
					'openregister_flow_defs' => [
						['id', 'hash', 'flow_uuid', 'definition', 'created'],
						['idx_flow_defs_hash', 'idx_flow_defs_flow'],
					],
					'openregister_flow_versions' => [
						['id', 'flow_uuid', 'version', 'status', 'definition_hash', 'owner', 'organisation', 'published_at', 'published_by', 'deprecated_at', 'created'],
						['or_flowver_uniq', 'or_flowver_status'],
					],
				],
			],
			'Version1Date20260914140000' => [
				Version1Date20260914140000::class,
				['openregister_notification_history'],
				['openregister_object_read_state'],
				[
					'openregister_notification_history' => [
						['id', 'read_at', 'subject_type', 'subject_id', 'snoozed_until', 'archived_at'],
						['or_notif_recipient_subject'],
					],
					'openregister_object_read_state' => [
						['id', 'user_id', 'object_uuid', 'register', 'schema', 'last_seen_at', 'sub_seen', 'created'],
						['or_readstate_user_object', 'or_readstate_object', 'or_readstate_user_scope'],
					],
				],
			],
			'Version1Date20260915200000' => [
				Version1Date20260915200000::class,
				['openregister_notification_history'],
				['openregister_notif_broadcast', 'openregister_notif_bc_receipt'],
				[
					'openregister_notification_history' => [
						['id', 'event_id'],
						['or_notif_event'],
					],
					'openregister_notif_broadcast' => [
						['id', 'uuid', 'subject', 'body', 'sender', 'starts_at', 'ends_at', 'created'],
						['or_notif_bc_uuid', 'or_notif_bc_period'],
					],
					'openregister_notif_bc_receipt' => [
						['id', 'broadcast_uuid', 'user_id', 'seen_at'],
						['or_notif_bc_rcpt_once', 'or_notif_bc_rcpt_user'],
					],
				],
			],
			'Version1Date20260915203000' => [
				Version1Date20260915203000::class,
				['openregister_scheduled_reports'],
				['openregister_export_profiles'],
				[
					'openregister_scheduled_reports' => [
						['id', 'profile_id'],
						[],
					],
					'openregister_export_profiles' => [
						['id', 'uuid', 'owner', 'name', 'description', 'register_id', 'schema_id', 'fields', 'value_mode', 'format', 'filters', 'whole_set', 'created_at', 'updated_at'],
						['or_exp_prof_owner', 'or_exp_prof_scope', 'or_exp_prof_uuid'],
					],
				],
			],
			'Version1Date20260322000000' => [
				Version1Date20260322000000::class,
				['openregister_organisations'],
				['openregister_tenant_usage'],
				[
					'openregister_organisations' => [
						['id', 'status', 'environment', 'provisioned_at', 'suspended_at', 'deprovisioned_at'],
						[],
					],
					'openregister_tenant_usage' => [
						['id', 'organisation_uuid', 'period', 'request_count', 'bandwidth_bytes', 'storage_bytes', 'created', 'updated'],
						['or_tu_org_uuid_idx', 'or_tu_period_idx', 'or_tu_org_period_idx'],
					],
				],
			],
		];
	}//end steps()

	/**
	 * On the schema before it, the step creates its table and extends the others exactly.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param list<string> $existing Tables that exist before it.
	 * @param list<string> $created Tables it creates.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $after Every table afterwards.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testTheStepCreatesAndExtendsExactly(string $class, array $existing, array $created, array $after): void {
		$this->seed($existing);

		$this->runStep($class);

		$this->assertSame($created, $this->created);
		$this->assertSame(array_keys($after), array_keys($this->tables));
		foreach ($after as $name => [$columns, $indexes]) {
			$this->assertSame($columns, $this->tables[$name]['columns'], $name);
			$this->assertEqualsCanonicalizing($indexes, $this->tables[$name]['indexes'], $name);
		}

		$this->assertSame([], $this->mistakes);
	}//end testTheStepCreatesAndExtendsExactly()

	/**
	 * Run a second time, the step creates and adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param list<string> $existing Tables that exist before it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testASecondRunChangesNothing(string $class, array $existing): void {
		$this->seed($existing);
		$this->runStep($class);
		$after = $this->tables;
		$this->created = [];

		$this->runStep($class);

		$this->assertSame([], $this->created);
		$this->assertSame($after, $this->tables);
		$this->assertSame([], $this->mistakes);
	}//end testASecondRunChangesNothing()

	/**
	 * Puts tables with only an id column in the fake schema.
	 *
	 * @param list<string> $names The tables.
	 *
	 * @return void
	 */
	private function seed(array $names): void {
		foreach ($names as $name) {
			$this->tables[$name] = ['columns' => ['id'], 'indexes' => []];
		}
	}//end seed()

	/**
	 * Runs the step against the fake schema, with a plain closure.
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
				$this->tables[$name] = ['columns' => [], 'indexes' => []];
				return $this->fakeTable($name);
			}
		);
		$schema->method('getTable')->willReturnCallback(
			function (string $name) {
				if (isset($this->tables[$name]) === false) {
					$this->mistakes[] = 'read missing ' . $name;
					$this->tables[$name] = ['columns' => [], 'indexes' => []];
				}

				return $this->fakeTable($name);
			}
		);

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
					$this->mistakes[] = 'column twice ' . $name . '.' . $column;
				}

				$this->tables[$name]['columns'][] = $column;
				return $this->createColumnMock();
			}
		);
		$addIndex = function (?string $index) use ($name, $table) {
			if (in_array((string)$index, $this->tables[$name]['indexes'], true) === true) {
				$this->mistakes[] = 'index twice ' . $name . '.' . $index;
			}

			$this->tables[$name]['indexes'][] = (string)$index;
			return $table;
		};
		$table->method('addIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));
		$table->method('addUniqueIndex')->willReturnCallback(fn (array $columns, ?string $index = null) => $addIndex($index));

		return $table;
	}//end fakeTable()
}//end class
