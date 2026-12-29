<?php

/**
 * The quality audit migration creates only the audit tables that are missing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-quality-scoring/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Migration\Version1Date20261114130000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

final class Version1Date20261114130000Test extends TestCase {
	use SchemaTableMockTrait;

	private const TABLES = [
		'openregister_quality_audits',
		'openregister_quality_audit_runs',
		'openregister_quality_audit_failures',
	];

	/**
	 * Run the step on a schema that already has the given tables.
	 *
	 * @param list<string> $existing The tables the schema already has.
	 *
	 * @return array{created: list<string>, indexes: list<string>, messages: list<string>, returned: mixed, schema: ISchemaWrapper}
	 */
	private function runStep(array $existing): array {
		$created = [];
		$indexes = [];

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(
			function (string $name) use (&$created, &$indexes) {
				$created[] = $name;
				$table     = $this->createTableMock();
				$table->method('addColumn')->willReturnCallback(fn () => $this->createColumnMock());
				$table->method('addIndex')->willReturnCallback(
					function (array $over, string $index) use (&$indexes, $table) {
						$indexes[] = $index;
						return $table;
					}
				);
				$table->method('addUniqueIndex')->willReturnCallback(
					function (array $over, string $index) use (&$indexes, $table) {
						$indexes[] = $index;
						return $table;
					}
				);
				return $table;
			}
		);

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$step   = new ReflectionMethod(Version1Date20261114130000::class, 'changeTargetedSchema');
		$result = $step->invoke(new Version1Date20261114130000(), $output, static fn () => $schema, []);

		return ['created' => $created, 'indexes' => $indexes, 'messages' => $messages, 'returned' => $result, 'schema' => $schema];
	}

	public function testAFreshInstanceGetsAllThreeTablesInOrderWithTheirIndexes(): void {
		$result = $this->runStep(existing: []);

		$this->assertSame(self::TABLES, $result['created']);
		$this->assertSame(
			['idx_or_qaudit_uuid', 'idx_or_qaudit_schedule', 'idx_or_qarun_uuid', 'idx_or_qarun_audit', 'idx_or_qafail_run'],
			$result['indexes']
		);
		$this->assertSame(['Created the quality audit tables'], $result['messages']);
		$this->assertSame($result['schema'], $result['returned']);
	}

	public function testOnlyTheMissingTableIsCreated(): void {
		$result = $this->runStep(existing: ['openregister_quality_audits', 'openregister_quality_audit_runs']);

		$this->assertSame(['openregister_quality_audit_failures'], $result['created']);
		$this->assertSame(['idx_or_qafail_run'], $result['indexes']);
		$this->assertCount(1, $result['messages']);
	}

	public function testAnUpToDateSchemaIsLeftAloneAndNothingIsReported(): void {
		$result = $this->runStep(existing: self::TABLES);

		$this->assertSame([], $result['created']);
		$this->assertSame([], $result['messages']);
		$this->assertSame($result['schema'], $result['returned']);
	}
}//end class
