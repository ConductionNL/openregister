<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260916225200;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Adds the consumer column to the audit trails and its index, each only when missing.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260916225200
 */
final class Version1Date20260916225200Test extends TestCase {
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
		$table->method('hasIndex')->willReturnCallback(static fn (string $i): bool => in_array($i, $present, true));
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
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => $hasTable && $t === 'openregister_audit_trails');
		if ($hasTable === true) {
			$schema->method('getTable')->with('openregister_audit_trails')->willReturn($table);
		} else {
			$schema->expects($this->never())->method('getTable');
		}
		return $schema;
	}

	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		return (new Version1Date20260916225200())->changeSchema($this->reporter(), static fn () => $schema, []);
	}

	public function testWithoutTheTableNothingChanges(): void {
		$schema = $this->schema(hasTable: false);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame([], $this->changes);
	}

	public function testTheMessageIdColumnAndItsIndexAreAdded(): void {
		$schema = $this->schema(hasTable: true);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame(
			[
				'add consumer ' . Types::STRING . ' {"notnull":false,"length":255}',
				'index or_audit_consumer_idx consumer',
			],
			$this->changes
		);
	}

	public function testAnExistingColumnAndIndexAreLeft(): void {
		$this->migrate($this->schema(hasTable: true, present: ['consumer', 'or_audit_consumer_idx']));

		$this->assertSame([], $this->changes);
	}

	public function testAMissingIndexIsAddedToAnExistingColumn(): void {
		$this->migrate($this->schema(hasTable: true, present: ['consumer']));

		$this->assertSame(['index or_audit_consumer_idx consumer'], $this->changes);
	}
}
