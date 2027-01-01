<?php

/**
 * Three steps that add missing columns: verwerkingsactiviteiten GDPR columns, entity-relation
 * redaction decisions and the calendar-link public fields.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Migration\Version1Date20261114100100;
use OCA\OpenRegister\Migration\Version1Date20261207080000;
use OCA\OpenRegister\Migration\Version1Date20261214070000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use OCP\Migration\SimpleMigrationStep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class AddedColumnMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Each step, its table and the columns it adds to a table that has none of them, in order.
	 *
	 * @return array<string, array{0: string, 1: string, 2: array<string, array{0: string, 1: array<string, mixed>}>}>
	 */
	public static function stepProvider(): array {
		return [
			'gdpr columns' => [
				'gdpr',
				'openregister_verwerkingsactiviteiten',
				[
					'special_categories' => [Types::BOOLEAN, ['notnull' => false, 'default' => false]],
					'special_categories_basis' => [Types::TEXT, ['notnull' => false, 'default' => null]],
					'legitimate_interest_assessment' => [Types::TEXT, ['notnull' => false, 'default' => null]],
				],
			],
			'redaction decision' => [
				'redaction',
				'openregister_entity_relations',
				[
					'redaction_decision' => [Types::STRING, ['notnull' => true, 'length' => 16, 'default' => 'undecided']],
					'decided_by' => [Types::STRING, ['notnull' => false, 'length' => 64]],
					'decided_at' => [Types::DATETIME, ['notnull' => false]],
				],
			],
			'calendar public fields' => [
				'calendar',
				'openregister_calendar_links',
				[
					'public_summary' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
					'public_location' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
				],
			],
		];
	}

	private function step(string $which): SimpleMigrationStep {
		if ($which === 'gdpr') {
			return new Version1Date20261214070000();
		}

		if ($which === 'redaction') {
			return new Version1Date20261114100100($this->createMock(IDBConnection::class));
		}

		return new Version1Date20261207080000();
	}

	/**
	 * @param string $which The step.
	 * @param string $name  Its table.
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns The columns it adds, in order.
	 * @param callable(string): bool $has Whether the table has a column.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>}> What was added.
	 */
	private function migrate(string $which, string $name, array $columns, callable $has): array {
		$added = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback($has);
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) use (&$added) {
			$added[$column] = [$type, $options];
			return $this->createColumnMock();
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with($name)->willReturn(true);
		$schema->method('getTable')->with($name)->willReturn($table);

		$this->assertSame($schema, $this->step($which)->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));

		return $added;
	}

	/**
	 * @param string $which The step.
	 * @param string $name  Its table.
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns The columns it adds, in order.
	 *
	 * @return void
	 */
	#[DataProvider('stepProvider')]
	public function testATableWithoutTheColumnsGetsEachInOrderWithItsOptions(string $which, string $name, array $columns): void {
		$added = $this->migrate($which, $name, $columns, static fn (string $column): bool => false);

		$this->assertSame($columns, $added);
		$this->assertSame(array_keys($columns), array_keys($added));
	}

	/**
	 * @param string $which The step.
	 * @param string $name  Its table.
	 * @param array<string, array{0: string, 1: array<string, mixed>}> $columns The columns it adds, in order.
	 *
	 * @return void
	 */
	#[DataProvider('stepProvider')]
	public function testOnlyTheMissingColumnIsAdded(string $which, string $name, array $columns): void {
		$last  = array_key_last($columns);
		$added = $this->migrate($which, $name, $columns, static fn (string $column): bool => $column !== $last);

		$this->assertSame([$last => $columns[$last]], $added);
	}

	/**
	 * @param string $which The step.
	 * @param string $name  Its table.
	 *
	 * @return void
	 */
	#[DataProvider('stepProvider')]
	public function testWithoutTheTableNothingIsRead(string $which, string $name, array $columns): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with($name)->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, $this->step($which)->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}

	public function testTheCalendarStepReportsOnlyWhenItAddedAColumn(): void {
		foreach ([true => 0, false => 1] as $present => $reports) {
			$table = $this->createTableMock();
			$table->method('hasColumn')->willReturn((bool)$present);
			$table->method('addColumn')->willReturn($this->createColumnMock());

			$schema = $this->createMock(ISchemaWrapper::class);
			$schema->method('hasTable')->willReturn(true);
			$schema->method('getTable')->willReturn($table);

			$output = $this->createMock(IOutput::class);
			$output->expects($this->exactly($reports))->method('info');

			(new Version1Date20261207080000())->changeSchema($output, static fn () => $schema, []);
		}
	}
}
