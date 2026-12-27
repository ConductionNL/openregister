<?php

/**
 * Four migrations whose step creates one table and adds columns to another (or to its own
 * table from an older release): contact links, configurations with the register and schema
 * authorization columns, processing purposes with the audit-trail purpose, and text
 * disclosures with the anonymisation-log steps.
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
use OCA\OpenRegister\Migration\Version1Date20260524100000;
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
 * @covers \OCA\OpenRegister\Migration\Version1Date20260524100000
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
