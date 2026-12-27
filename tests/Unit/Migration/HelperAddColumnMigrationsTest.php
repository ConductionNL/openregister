<?php

/**
 * Eleven migrations whose step adds columns (and sometimes indexes) through helper methods or
 * column specification lists: schemas, file texts, organisations, vectors, chunks, files,
 * contact links, registers and bulk jobs.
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

use OCA\OpenRegister\Migration\Version1Date20241227153853;
use OCA\OpenRegister\Migration\Version1Date20251107170000;
use OCA\OpenRegister\Migration\Version1Date20251110000000;
use OCA\OpenRegister\Migration\Version1Date20251111000000;
use OCA\OpenRegister\Migration\Version1Date20251117000000;
use OCA\OpenRegister\Migration\Version1Date20260831020000;
use OCA\OpenRegister\Migration\Version1Date20260901090000;
use OCA\OpenRegister\Migration\Version1Date20260903100000;
use OCA\OpenRegister\Migration\Version1Date20260915040000;
use OCA\OpenRegister\Migration\Version1Date20260916094217;
use OCA\OpenRegister\Migration\Version1Date20260916121200;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each step adds exactly its columns and indexes to a table that lacks them, adds nothing on a
 * second run, and skips a table that does not exist instead of failing on it.
 *
 * The steps are run with a plain schema closure, which a TargetedMigrationStep hands straight to
 * the step's own change. The schema is a small stateful fake: what the step adds is there for
 * its later checks, and a column or index added twice, or a missing table read, is recorded so
 * a test fails on it.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20241227153853
 * @covers \OCA\OpenRegister\Migration\Version1Date20251107170000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251110000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251111000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20251117000000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260831020000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260901090000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260903100000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260915040000
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916094217
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916121200
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class HelperAddColumnMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Tables of the fake schema: name => [columns, indexes].
	 *
	 * @var array<string, array{columns: list<string>, indexes: list<string>}>
	 */
	private array $tables = [];

	/**
	 * Mistakes the step made: a column or index added twice, a missing table read, a table created.
	 *
	 * @var list<string>
	 */
	private array $mistakes = [];

	/**
	 * Steps that read their table without checking it exists, because an earlier step always
	 * creates it (here the core schemas table), so the missing-table case does not apply to them.
	 *
	 * @var list<string>
	 */
	private const READ_WITHOUT_CHECK = [
		'Version1Date20241227153853',
	];

	/**
	 * Per step: the class and the tables it changes, each with the columns it adds (in order)
	 * and the indexes it adds.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: array<string, array{0: list<string>, 1: list<string>}>}>
	 */
	public static function steps(): array {
		return [
			'Version1Date20241227153853' => [
				Version1Date20241227153853::class,
				[
					'openregister_schemas' => [
						['max_depth'],
						[],
					],
				],
			],
			'Version1Date20251107170000' => [
				Version1Date20251107170000::class,
				[
					'openregister_file_texts' => [
						['chunks_json'],
						[],
					],
				],
			],
			'Version1Date20251110000000' => [
				Version1Date20251110000000::class,
				[
					'openregister_organisations' => [
						['parent'],
						['parent_organisation_idx'],
					],
				],
			],
			'Version1Date20251111000000' => [
				Version1Date20251111000000::class,
				[
					'openregister_vectors' => [
						['embedding_model'],
						['embedding_model_idx'],
					],
				],
			],
			'Version1Date20251117000000' => [
				Version1Date20251117000000::class,
				[
					'openregister_chunks' => [
						['checksum'],
						['chunks_checksum_idx'],
					],
				],
			],
			'Version1Date20260831020000' => [
				Version1Date20260831020000::class,
				[
					'openregister_organisations' => [
						['is_local_tenant', 'remote_instance_url'],
						[],
					],
				],
			],
			'Version1Date20260901090000' => [
				Version1Date20260901090000::class,
				[
					'openregister_organisations' => [
						['contact_email', 'default_permission_level', 'quality_score', 'quality_status'],
						[],
					],
				],
			],
			'Version1Date20260903100000' => [
				Version1Date20260903100000::class,
				[
					'openregister_files' => [
						['published', 'depublished'],
						['openregister_file_depub_idx'],
					],
				],
			],
			'Version1Date20260915040000' => [
				Version1Date20260915040000::class,
				[
					'openregister_contact_links' => [
						['party_uuid', 'party_kind', 'primary_party'],
						['idx_contact_party_uuid'],
					],
				],
			],
			'Version1Date20260916094217' => [
				Version1Date20260916094217::class,
				[
					'openregister_registers' => [
						['shared_with'],
						[],
					],
					'openregister_schemas' => [
						['shared_with'],
						[],
					],
				],
			],
			'Version1Date20260916121200' => [
				Version1Date20260916121200::class,
				[
					'openregister_bulk_jobs' => [
						['reversal_window', 'reversible_until', 'reverses_job_id', 'reversed_by_job_id'],
						['idx_or_bulkjob_reverses'],
					],
					'openregister_bulk_job_members' => [
						['prior_values', 'applied_values'],
						[],
					],
				],
			],
		];
	}//end steps()

	/**
	 * The steps that check their table exists before they read it.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: array<string, array{0: list<string>, 1: list<string>}>}>
	 */
	public static function stepsThatCheckTheirTable(): array {
		return array_diff_key(self::steps(), array_flip(self::READ_WITHOUT_CHECK));
	}//end stepsThatCheckTheirTable()

	/**
	 * A table that lacks the step's columns gets exactly those columns, in order, and its indexes.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables The tables it changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testATableWithoutTheColumnsGetsThem(string $class, array $tables): void {
		foreach (array_keys($tables) as $name) {
			$this->tables[$name] = ['columns' => ['id'], 'indexes' => []];
		}

		$this->runStep($class);

		foreach ($tables as $name => [$columns, $indexes]) {
			$this->assertSame(array_merge(['id'], $columns), $this->tables[$name]['columns'], $name);
			$this->assertEqualsCanonicalizing($indexes, $this->tables[$name]['indexes'], $name);
		}

		$this->assertSame([], $this->mistakes);
	}//end testATableWithoutTheColumnsGetsThem()

	/**
	 * Run a second time, the step adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param array<string, array{0: list<string>, 1: list<string>}> $tables The tables it changes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testASecondRunAddsNothing(string $class, array $tables): void {
		foreach (array_keys($tables) as $name) {
			$this->tables[$name] = ['columns' => ['id'], 'indexes' => []];
		}

		$this->runStep($class);
		$after = $this->tables;
		$this->runStep($class);

		$this->assertSame($after, $this->tables);
		$this->assertSame([], $this->mistakes);
	}//end testASecondRunAddsNothing()

	/**
	 * Without its tables the step reads, creates and adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('stepsThatCheckTheirTable')]
	public function testAMissingTableIsSkipped(string $class): void {
		$this->runStep($class);

		$this->assertSame([], $this->tables);
		$this->assertSame([], $this->mistakes);
	}//end testAMissingTableIsSkipped()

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
				$this->mistakes[] = 'created ' . $name;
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
