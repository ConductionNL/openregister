<?php

/**
 * A schema double that records every call a migration makes, for golden tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock builders use positional args.

namespace OCA\OpenRegister\Tests\Support;

use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;

/**
 * Records every schema, table and output call as [subject, method, arguments...], in order.
 *
 * The schema reports the tables in $existing as present (with no columns and no indexes), and every
 * other table as absent. A golden test runs a migration against it and compares $calls with a file
 * written from the migration before it was refactored.
 */
trait RecordsSchemaCalls {
	use SchemaTableMockTrait;

	/**
	 * Every call, as [subject, method, arguments...], in the order the migration made it.
	 *
	 * @var array<int, array<int, mixed>>
	 */
	private array $calls = [];

	/**
	 * A schema double where only the tables in $existing are present.
	 *
	 * @param list<string> $existing The tables that already exist.
	 *
	 * @return ISchemaWrapper The double.
	 */
	private function recordingSchema(array $existing): ISchemaWrapper {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $existing, true));
		$schema->method('createTable')->willReturnCallback(function (string $name) {
			$this->calls[] = [$name, 'createTable'];
			return $this->recordingTable($name);
		});
		$schema->method('getTable')->willReturnCallback(fn (string $name) => $this->recordingTable($name));
		return $schema;
	}//end recordingSchema()

	/**
	 * An output double that records its info and warning messages.
	 *
	 * @return IOutput The double.
	 */
	private function recordingOutput(): IOutput {
		$output = $this->createMock(IOutput::class);
		foreach (['info', 'warning'] as $level) {
			$output->method($level)->willReturnCallback(function (string $message) use ($level): void {
				$this->calls[] = ['output', $level, $message];
			});
		}

		return $output;
	}//end recordingOutput()

	/**
	 * The calls recorded in a golden file.
	 *
	 * @param string $file The golden file.
	 *
	 * @return array<int, array<int, mixed>> The calls.
	 */
	private function goldenCalls(string $file): array {
		return json_decode((string) file_get_contents($file), true, 32, JSON_THROW_ON_ERROR);
	}//end goldenCalls()

	/**
	 * A table double without columns or indexes that records every change made to it.
	 *
	 * @param string $name The table name.
	 *
	 * @return mixed The double.
	 */
	private function recordingTable(string $name): mixed {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->method('hasIndex')->willReturn(false);
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) use ($name) {
			$this->calls[] = [$name, 'addColumn', $column, $type, $options];
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($name, $table) {
			$this->calls[] = [$name, 'setPrimaryKey', $columns];
			return $table;
		});
		foreach (['addUniqueIndex', 'addIndex'] as $method) {
			$table->method($method)->willReturnCallback(function (array $columns, string $index) use ($name, $table, $method) {
				$this->calls[] = [$name, $method, $columns, $index];
				return $table;
			});
		}

		return $table;
	}//end recordingTable()
}//end trait
