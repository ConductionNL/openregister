<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260907100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Gives flows and flow versions a semantic version and its source, each column only when missing, and reports only when something was added.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260907100000
 */
final class Version1Date20260907100000CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Changes made, in order, as "table: change".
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

		return (new Version1Date20260907100000())->changeSchema($output, static fn () => $schema, []);
	}

	/**
	 * @param array<string, array<int, string>> $tables The tables present, each with the columns it already has.
	 */
	private function schema(array $tables): ISchemaWrapper {
		$mocks = [];
		foreach ($tables as $name => $present) {
			$table = $this->createTableMock();
			$table->method('hasColumn')->willReturnCallback(static fn (string $c): bool => in_array($c, $present, true));
			$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options=[]) use ($name) {
				$this->changes[] = $name . ': add ' . $column . ' ' . $type . ' ' . json_encode($options);
				return $this->createColumnMock();
			});
			$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $index=null) use ($name, $table) {
				$this->changes[] = $name . ': index ' . $index . ' ' . implode(',', $columns);
				return $table;
			});
			$mocks[$name] = $table;
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => isset($mocks[$t]));
		$schema->method('getTable')->willReturnCallback(static fn (string $t) => $mocks[$t]);
		return $schema;
	}

	public function testWithoutEitherTableNothingChangesOrIsReported(): void {
		$schema = $this->schema(tables: []);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame([], $this->changes);
		$this->assertSame([], $this->lines);
	}

	public function testBothTablesGetBothColumns(): void {
		$this->migrate($this->schema(tables: ['openregister_flow_versions' => [], 'openregister_flows' => []]));

		$semver = ' ' . Types::STRING . ' {"notnull":false,"length":32,"default":null}';
		$source = ' ' . Types::STRING . ' {"notnull":false,"length":16,"default":null}';
		$this->assertSame(
			[
				'openregister_flow_versions: add semver' . $semver,
				'openregister_flow_versions: add semver_source' . $source,
				'openregister_flows: add semver' . $semver,
				'openregister_flows: add semver_source' . $source,
			],
			$this->changes
		);
		$this->assertSame(['Added semantic version columns to flows and flow versions; the ordinal is unchanged.'], $this->lines);
	}

	public function testOnlyTheMissingColumnIsAddedAndReported(): void {
		$this->migrate($this->schema(tables: ['openregister_flow_versions' => ['semver', 'semver_source'], 'openregister_flows' => ['semver']]));

		$this->assertSame(['openregister_flows: add semver_source ' . Types::STRING . ' {"notnull":false,"length":16,"default":null}'], $this->changes);
		$this->assertCount(1, $this->lines);
	}

	public function testAFullyMigratedSchemaIsLeftQuietly(): void {
		$this->migrate($this->schema(tables: ['openregister_flow_versions' => ['semver', 'semver_source'], 'openregister_flows' => ['semver', 'semver_source']]));

		$this->assertSame([], $this->changes);
		$this->assertSame([], $this->lines);
	}
}
