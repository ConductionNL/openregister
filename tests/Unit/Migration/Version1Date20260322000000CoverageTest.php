<?php

/**
 * Unit tests for Version1Date20260322000000: tenant lifecycle columns and the tenant usage table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260322000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The organisation table gains the lifecycle columns it lacks; the usage table is created once.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260322000000
 */
class Version1Date20260322000000CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	private const LIFECYCLE = ['status', 'environment', 'provisioned_at', 'suspended_at', 'deprovisioned_at'];

	/**
	 * Columns added per table, name => options with the type under `type`.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	private array $added = [];

	/**
	 * Indexes added to the usage table: name => [unique, columns].
	 *
	 * @var array<string, array{0: bool, 1: list<string>}>
	 */
	private array $indexes = [];

	/**
	 * The info lines written.
	 *
	 * @var list<string>
	 */
	private array $lines = [];

	/**
	 * Run the step.
	 *
	 * @param bool         $organisations Whether the organisations table exists.
	 * @param list<string> $columns       The columns it already has.
	 * @param bool         $usage         Whether the usage table exists.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null}
	 */
	private function migrate(bool $organisations, array $columns, bool $usage): array {
		$tables = ['openregister_organisations' => $organisations, 'openregister_tenant_usage' => $usage];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => $tables[$name] ?? false);
		$schema->method('getTable')->willReturnCallback(fn (string $name) => $this->recordingTable(name: $name, columns: $columns));
		$schema->method('createTable')->willReturnCallback(fn (string $name) => $this->recordingTable(name: $name, columns: []));

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $line): void {
			$this->lines[] = $line;
		});

		return [$schema, (new Version1Date20260322000000())->changeSchema($output, static fn () => $schema, [])];
	}

	private function recordingTable(string $name, array $columns): object {
		$this->added[$name] = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => in_array($column, $columns, true));
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options = []) use ($name) {
			$this->added[$name][$column] = ['type' => $type] + $options;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $index) use ($table) {
			$this->indexes[$index] = [false, $cols];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $cols, string $index) use ($table) {
			$this->indexes[$index] = [true, $cols];
			return $table;
		});

		return $table;
	}

	public function testAnOrganisationTableWithoutLifecycleGetsAllFiveColumns(): void {
		[$schema, $result] = $this->migrate(organisations: true, columns: [], usage: true);

		$this->assertSame($schema, $result);
		$added = $this->added['openregister_organisations'];
		$this->assertSame(self::LIFECYCLE, array_keys($added));
		$this->assertSame('active', $added['status']['default']);
		$this->assertSame('production', $added['environment']['default']);
		$this->assertTrue($added['status']['notnull']);
		$this->assertFalse($added['suspended_at']['notnull']);
		$this->assertContains("Added 'deprovisioned_at' column to openregister_organisations", $this->lines);
	}

	public function testOnlyTheMissingLifecycleColumnsAreAdded(): void {
		$this->migrate(organisations: true, columns: ['status', 'suspended_at'], usage: true);

		$this->assertSame(['environment', 'provisioned_at', 'deprovisioned_at'], array_keys($this->added['openregister_organisations']));
	}

	public function testAMissingOrganisationTableIsSkipped(): void {
		[$schema, $result] = $this->migrate(organisations: false, columns: [], usage: true);

		$this->assertSame($schema, $result);
		$this->assertArrayNotHasKey('openregister_organisations', $this->added);
		$this->assertSame(
			['Table openregister_organisations does not exist, skipping', 'Table openregister_tenant_usage already exists, skipping'],
			$this->lines
		);
	}

	public function testTheUsageTableIsCreatedWithOneRowPerOrganisationAndHour(): void {
		$this->migrate(organisations: true, columns: self::LIFECYCLE, usage: false);

		$usage = $this->added['openregister_tenant_usage'];
		$this->assertSame(
			['id', 'organisation_uuid', 'period', 'request_count', 'bandwidth_bytes', 'storage_bytes', 'created', 'updated'],
			array_keys($usage)
		);
		$this->assertSame(0, $usage['request_count']['default']);
		$this->assertSame(0, $usage['storage_bytes']['default']);
		$this->assertSame(
			[
				'or_tu_org_uuid_idx'   => [false, ['organisation_uuid']],
				'or_tu_period_idx'     => [false, ['period']],
				'or_tu_org_period_idx' => [true, ['organisation_uuid', 'period']],
			],
			$this->indexes
		);
		$this->assertSame(['Created table openregister_tenant_usage'], $this->lines);
	}

	public function testAnUpToDateDatabaseIsLeftAlone(): void {
		[$schema, $result] = $this->migrate(organisations: true, columns: self::LIFECYCLE, usage: true);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->added['openregister_organisations']);
		$this->assertArrayNotHasKey('openregister_tenant_usage', $this->added);
		$this->assertSame(['Table openregister_tenant_usage already exists, skipping'], $this->lines);
	}
}
