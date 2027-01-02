<?php

/**
 * Four migrations whose step only adds indexes, each guarded on the indexed columns: object
 * performance indexes, the schema and register indexes, the unique UUID index on objects, and
 * the calendar index on flow timers.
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

use OCA\OpenRegister\Migration\Version1Date20250903170000;
use OCA\OpenRegister\Migration\Version1Date20250904170000;
use OCA\OpenRegister\Migration\Version1Date20250908174500;
use OCA\OpenRegister\Migration\Version1Date20260918235900;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each step adds exactly its indexes when the indexed columns exist, adds nothing when they do
 * not or when the index is already there, and skips a missing table.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
class GuardedIndexMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Indexes the step added: name => [columns, unique].
	 *
	 * @var array<string, array{0: list<string>, 1: bool}>
	 */
	private array $added = [];

	/**
	 * Whether the step read its table.
	 *
	 * @var boolean
	 */
	private bool $read = false;

	/**
	 * The step class and its table, for the test that needs nothing else.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: string}>
	 */
	public static function stepTables(): array {
		return array_map(static fn (array $step): array => array_slice($step, 0, 2), self::steps());
	}//end stepTables()

	/**
	 * Just the step class of each step, for the test that needs nothing else.
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>}>
	 */
	public static function stepClasses(): array {
		return array_map(static fn (array $step): array => array_slice($step, 0, 1), self::steps());
	}//end stepClasses()

	/**
	 * Per step: class, table, the columns it indexes, and the indexes it adds (name => [columns, unique]).
	 *
	 * @return array<string, array{0: class-string<SimpleMigrationStep>, 1: string, 2: list<string>, 3: array<string, array{0: list<string>, 1: bool}>}>
	 */
	public static function steps(): array {
		return [
			'performance indexes' => [
				Version1Date20250903170000::class,
				'openregister_objects',
				['uuid', 'slug', 'owner', 'application', 'version', 'created', 'updated'],
				[
					'objects_uuid_perf_idx' => [['uuid'], false],
					'objects_created_perf_idx' => [['created'], false],
					'objects_updated_perf_idx' => [['updated'], false],
				],
			],
			'schema and register indexes' => [
				Version1Date20250904170000::class,
				'openregister_objects',
				['schema', 'register'],
				[
					'idx_schema_only' => [['schema'], false],
					'idx_register_only' => [['register'], false],
				],
			],
			'unique uuid' => [
				Version1Date20250908174500::class,
				'openregister_objects',
				['uuid'],
				['unique_uuid' => [['uuid'], true]],
			],
			'flow timer calendar index' => [
				Version1Date20260918235900::class,
				'openregister_flow_timers',
				['calendar_slug', 'state'],
				['or_flowtimer_cal_idx' => [['calendar_slug', 'state'], false]],
			],
		];
	}//end steps()

	/**
	 * With the indexed columns present, the step adds exactly its indexes; the performance step
	 * leaves out the columns whose index could exceed the key size limit.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param string $table Its table.
	 * @param list<string> $columns The columns it indexes.
	 * @param array<string, array{0: list<string>, 1: bool}> $indexes The indexes it adds.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testWithTheColumnsTheIndexesAreAdded(string $class, string $table, array $columns, array $indexes): void {
		$this->runStep($class, $table, $columns, []);

		$this->assertSame($indexes, $this->added);
	}//end testWithTheColumnsTheIndexesAreAdded()

	/**
	 * Without the indexed columns the step adds no index.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param string $table Its table.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('stepTables')]
	public function testWithoutTheColumnsNoIndexIsAdded(string $class, string $table): void {
		$this->runStep($class, $table, ['id'], []);

		$this->assertSame([], $this->added);
	}//end testWithoutTheColumnsNoIndexIsAdded()

	/**
	 * The calendar index needs both of its columns: with only one of them it is not added.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	public function testTheCalendarIndexNeedsBothColumns(): void {
		$this->runStep(Version1Date20260918235900::class, 'openregister_flow_timers', ['id', 'state'], []);
		$this->assertSame([], $this->added);

		$this->runStep(Version1Date20260918235900::class, 'openregister_flow_timers', ['id', 'calendar_slug'], []);
		$this->assertSame([], $this->added);
	}//end testTheCalendarIndexNeedsBothColumns()

	/**
	 * When the indexes already exist the step adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param string $table Its table.
	 * @param list<string> $columns The columns it indexes.
	 * @param array<string, array{0: list<string>, 1: bool}> $indexes The indexes it adds.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('steps')]
	public function testExistingIndexesAreNotAddedAgain(string $class, string $table, array $columns, array $indexes): void {
		$this->runStep($class, $table, $columns, array_keys($indexes));

		$this->assertSame([], $this->added);
	}//end testExistingIndexesAreNotAddedAgain()

	/**
	 * Without its table the step reads and adds nothing.
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	#[DataProvider('stepClasses')]
	public function testAMissingTableIsSkipped(string $class): void {
		$this->runStep($class, null, [], []);

		$this->assertFalse($this->read);
		$this->assertSame([], $this->added);
	}//end testAMissingTableIsSkipped()

	/**
	 * Runs the step on a schema with one table (or none).
	 *
	 * @param class-string<SimpleMigrationStep> $class The step.
	 * @param string|null $table The table that exists, or null for none.
	 * @param list<string> $columns Its columns.
	 * @param list<string> $indexes Its indexes.
	 *
	 * @return void
	 */
	private function runStep(string $class, ?string $table, array $columns, array $indexes): void {
		$fake = $this->createTableMock();
		$fake->method('hasColumn')->willReturnCallback(fn (string $column): bool => in_array($column, $columns, true));
		$fake->method('hasIndex')->willReturnCallback(
			fn (string $index): bool => in_array($index, $indexes, true) || isset($this->added[$index])
		);
		$fake->method('addIndex')->willReturnCallback(
			function (array $cols, ?string $name = null) use ($fake) {
				$this->added[(string)$name] = [$cols, false];
				return $fake;
			}
		);
		$fake->method('addUniqueIndex')->willReturnCallback(
			function (array $cols, ?string $name = null) use ($fake) {
				$this->added[(string)$name] = [$cols, true];
				return $fake;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(fn (string $name): bool => $name === $table);
		$schema->method('getTable')->willReturnCallback(
			function (string $name) use ($fake) {
				$this->read = true;
				return $fake;
			}
		);

		/** @var SimpleMigrationStep $step */
		$step = new $class();
		$step->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
	}//end runStep()
}//end class
