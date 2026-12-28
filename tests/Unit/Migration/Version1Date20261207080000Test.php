<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261207080000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Adds the public summary and public location to the calendar links, each only when missing,
 * and reports only when it added one.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261207080000
 */
final class Version1Date20261207080000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Changes made, in order.
	 *
	 * @var array<int, string>
	 */
	private array $changes = [];

	/** @var array<int, string> Lines the migration reported. */
	private array $lines = [];

	private function reporter(): IOutput {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->lines[] = $message;
		});
		return $output;
	}

	/**
	 * @param array<int, string> $present Columns the table already has.
	 */
	private function schema(bool $hasTable, array $present=[]): ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $c): bool => in_array($c, $present, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options=[]) {
			$this->changes[] = 'add ' . $name . ' ' . $type . ' ' . json_encode($options);
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $name=null) use ($table) {
			$this->changes[] = 'index ' . $name . ' ' . implode(',', $columns);
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => $hasTable && $t === 'openregister_calendar_links');
		if ($hasTable === true) {
			$schema->method('getTable')->with('openregister_calendar_links')->willReturn($table);
		} else {
			$schema->expects($this->never())->method('getTable');
		}
		return $schema;
	}

	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version1Date20261207080000())->changeSchema($this->reporter(), static fn () => $schema, []);
	}

	public function testWithoutTheTableNothingChanges(): void {
		$schema = $this->schema(hasTable: false);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame([], $this->changes);
	}

	public function testEveryMissingColumnIsAddedAsNullableText(): void {
		$schema = $this->schema(hasTable: true);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame(
			[
				'add public_summary ' . Types::STRING . ' {"notnull":false,"length":255,"default":null}',
				'add public_location ' . Types::STRING . ' {"notnull":false,"length":255,"default":null}',
			],
			$this->changes
		);
		$this->assertSame(['Added public_summary and public_location to openregister_calendar_links'], $this->lines);
	}

	public function testOnlyTheMissingColumnsAreAdded(): void {
		$this->migrate($this->schema(hasTable: true, present: ['public_summary']));

		$this->assertSame(['add public_location ' . Types::STRING . ' {"notnull":false,"length":255,"default":null}'], $this->changes);
		$this->assertCount(1, $this->lines);
	}

	public function testAFullyMigratedTableIsLeftQuietly(): void {
		$this->migrate($this->schema(hasTable: true, present: ['public_summary', 'public_location']));

		$this->assertSame([], $this->changes);
		$this->assertSame([], $this->lines);
	}
}
