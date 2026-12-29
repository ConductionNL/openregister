<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261221120000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Gives flows a slug and a configuration reference: both columns, the
 * unique (organisation, app, slug) key and the configuration lookup, each
 * only when missing, and says so when the flows table is not there yet.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261221120000
 */
final class Version1Date20261221120000CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Changes made, in order.
	 *
	 * @var array<int, string>
	 */
	private array $changes = [];

	/** @var array<int, string> Lines the migration reported. */
	private array $lines = [];

	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->lines[] = $message;
		});

		return (new Version1Date20261221120000())->changeSchema($output, static fn () => $schema, []);
	}

	/**
	 * @param array<int, string> $present Columns and indexes the table already has.
	 */
	private function schema(bool $hasTable, array $present=[]): ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $c): bool => in_array($c, $present, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $i): bool => in_array($i, $present, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options=[]) {
			$this->changes[] = 'add ' . $name . ' ' . $type . ' ' . json_encode($options);
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $name=null) use ($table) {
			$this->changes[] = 'index ' . $name . ' ' . implode(',', $columns);
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, ?string $name=null) use ($table) {
			$this->changes[] = 'unique ' . $name . ' ' . implode(',', $columns);
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => $hasTable && $t === 'openregister_flows');
		if ($hasTable === true) {
			$schema->method('getTable')->with('openregister_flows')->willReturn($table);
		} else {
			$schema->expects($this->never())->method('getTable');
		}
		return $schema;
	}

	public function testWithoutTheTableItOnlyReports(): void {
		$schema = $this->schema(hasTable: false);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame([], $this->changes);
		$this->assertSame(['openregister_flows does not exist yet; nothing to alter.'], $this->lines);
	}

	public function testBothColumnsTheUniqueKeyAndTheLookupAreAdded(): void {
		$schema = $this->schema(hasTable: true);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame(
			[
				'add slug ' . Types::STRING . ' {"notnull":false,"length":128,"default":null}',
				'add configuration ' . Types::STRING . ' {"notnull":false,"length":255,"default":null}',
				'unique or_flows_org_app_slug organisation,app,slug',
				'index or_flows_configuration configuration',
			],
			$this->changes
		);
		$this->assertSame([], $this->lines);
	}

	public function testOnlyWhatIsMissingIsAdded(): void {
		$this->migrate($this->schema(hasTable: true, present: ['slug', 'or_flows_configuration']));

		$this->assertSame(
			[
				'add configuration ' . Types::STRING . ' {"notnull":false,"length":255,"default":null}',
				'unique or_flows_org_app_slug organisation,app,slug',
			],
			$this->changes
		);
	}
}
