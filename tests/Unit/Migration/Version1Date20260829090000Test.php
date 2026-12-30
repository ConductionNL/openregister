<?php

/**
 * The flow versioning migration adds the flow head columns and the run pin only where missing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Migration\Version1Date20260829090000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class Version1Date20260829090000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Run pinColumns on a schema with the given tables and their existing columns.
	 *
	 * @param array<string, list<string>> $tables Table name => the columns it already has.
	 *
	 * @return array{changed: bool, added: list<string>}
	 */
	private function pin(array $tables): array {
		$added  = [];
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => array_key_exists($name, $tables));
		$schema->method('getTable')->willReturnCallback(
			function (string $name) use ($tables, &$added) {
				$table = $this->createTableMock();
				$table->method('hasColumn')->willReturnCallback(static fn (string $column): bool => in_array($column, $tables[$name], true));
				$table->method('addColumn')->willReturnCallback(
					function (string $column) use ($name, &$added) {
						$added[] = $name.'.'.$column;
						return $this->createColumnMock();
					}
				);
				return $table;
			}
		);

		$step    = new ReflectionMethod(Version1Date20260829090000::class, 'pinColumns');
		$changed = $step->invoke(new Version1Date20260829090000(), $schema);

		return ['changed' => $changed, 'added' => $added];
	}

	public function testWithoutEitherTableNothingChanges(): void {
		$this->assertSame(['changed' => false, 'added' => []], $this->pin(tables: []));
	}

	public function testAnOlderSchemaGetsTheHeadColumnsAndThePin(): void {
		$result = $this->pin(tables: ['openregister_flows' => ['status'], 'openregister_flow_runs' => []]);

		$this->assertTrue($result['changed']);
		$this->assertSame(
			['openregister_flows.version', 'openregister_flows.lifecycle_status', 'openregister_flow_runs.flow_version'],
			$result['added']
		);
	}

	public function testOnlyTheMissingPinIsAdded(): void {
		$result = $this->pin(
			tables: ['openregister_flows' => ['version', 'lifecycle_status'], 'openregister_flow_runs' => []]
		);

		$this->assertTrue($result['changed']);
		$this->assertSame(['openregister_flow_runs.flow_version'], $result['added']);
	}

	public function testOnlyAMissingHeadColumnIsAdded(): void {
		$result = $this->pin(
			tables: ['openregister_flows' => ['version'], 'openregister_flow_runs' => ['flow_version']]
		);

		$this->assertTrue($result['changed']);
		$this->assertSame(['openregister_flows.lifecycle_status'], $result['added']);
	}

	public function testAnUpToDateSchemaIsLeftAlone(): void {
		$result = $this->pin(
			tables: ['openregister_flows' => ['version', 'lifecycle_status'], 'openregister_flow_runs' => ['flow_version']]
		);

		$this->assertSame(['changed' => false, 'added' => []], $result);
	}
}//end class
