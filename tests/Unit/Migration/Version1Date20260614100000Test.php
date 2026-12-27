<?php

/**
 * The data-sync migration adds only the sources columns and index that are missing.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Migration\Version1Date20260614100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

final class Version1Date20260614100000Test extends TestCase {
	use SchemaTableMockTrait;

	private const SYNC_COLUMNS = [
		'sync_enabled',
		'sync_schedule',
		'sync_interval',
		'last_sync_date',
		'last_sync_status',
		'last_sync_token',
		'auth_type',
		'auth_config',
		'mapping_id',
		'target_register',
		'target_schema',
		'conflict_strategy',
		'delete_strategy',
		'batch_size',
	];

	/**
	 * Run the step on a sources table that has the given columns and, optionally, the index.
	 *
	 * @param list<string> $existing The columns the table already has.
	 * @param bool         $hasIndex Whether the table already has the sync_enabled index.
	 *
	 * @return array{added: list<string>, index: bool, messages: list<string>, returned: mixed, schema: ISchemaWrapper}
	 */
	private function runStep(array $existing, bool $hasIndex): array {
		$added = [];
		$index = false;
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$table->method('addColumn')->willReturnCallback(
			function (string $name) use (&$added) {
				$added[] = $name;
				return $this->createColumnMock();
			}
		);
		$table->method('hasIndex')->willReturn($hasIndex);
		$table->method('addIndex')->willReturnCallback(
			function (array $over, string $name) use (&$index, $table) {
				$this->assertSame(['sync_enabled'], $over);
				$this->assertSame('sources_sync_enabled_idx', $name);
				$index = true;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_sources')->willReturn(true);
		$schema->method('getTable')->with('openregister_sources')->willReturn($table);

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$returned = (new Version1Date20260614100000())->changeSchema($output, static fn () => $schema, []);

		return ['added' => $added, 'index' => $index, 'messages' => $messages, 'returned' => $returned, 'schema' => $schema];
	}

	public function testAnOlderTableGetsEveryColumnInOrderAndTheIndex(): void {
		$result = $this->runStep(existing: [], hasIndex: false);

		$this->assertSame(self::SYNC_COLUMNS, $result['added']);
		$this->assertTrue($result['index']);
		$this->assertSame(['Added data-sync columns to openregister_sources table'], $result['messages']);
		$this->assertSame($result['schema'], $result['returned']);
	}

	public function testOnlyTheMissingColumnsAreAdded(): void {
		$result = $this->runStep(existing: ['sync_enabled', 'auth_type', 'batch_size'], hasIndex: true);

		$this->assertSame(
			array_values(array_diff(self::SYNC_COLUMNS, ['sync_enabled', 'auth_type', 'batch_size'])),
			$result['added']
		);
		$this->assertFalse($result['index']);
		$this->assertCount(1, $result['messages']);
	}

	public function testAMissingIndexAloneIsAddedAndReported(): void {
		$result = $this->runStep(existing: self::SYNC_COLUMNS, hasIndex: false);

		$this->assertSame([], $result['added']);
		$this->assertTrue($result['index']);
		$this->assertCount(1, $result['messages']);
	}

	public function testACompleteTableIsLeftAloneAndNothingIsReported(): void {
		$result = $this->runStep(existing: self::SYNC_COLUMNS, hasIndex: true);

		$this->assertSame([], $result['added']);
		$this->assertFalse($result['index']);
		$this->assertSame([], $result['messages']);
		$this->assertSame($result['schema'], $result['returned']);
	}

	public function testWithoutASourcesTableTheSchemaIsReturnedUntouched(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_sources')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');

		$this->assertSame($schema, (new Version1Date20260614100000())->changeSchema($output, static fn () => $schema, []));
	}
}//end class
