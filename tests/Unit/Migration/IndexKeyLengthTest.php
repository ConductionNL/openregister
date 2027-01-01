<?php

/**
 * No migration declares an index wider than MySQL's InnoDB key limit.
 *
 * MySQL caps an InnoDB index key at 3072 bytes, and Nextcloud stores strings
 * as utf8mb4 (4 bytes a character), so an index over more than 768 string
 * characters stops a fresh MySQL install at `occ app:enable` with SQLSTATE
 * 1071. A wider string column is indexed on a prefix through the `lengths`
 * index option, which PostgreSQL and SQLite ignore.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class IndexKeyLengthTest extends TestCase {

	private const MAX_KEY_BYTES = 3072;

	private const BYTES_PER_CHARACTER = 4;

	private const PATTERN = '/(?:createTable|getTable)\(\s*[\'"](?<table>[a-z0-9_]+)[\'"]'
		. '|addColumn\(\s*[\'"](?<column>[a-z0-9_]+)[\'"]\s*,\s*(?<type>[^,]+),\s*\[(?<options>[^\]]*)\]'
		. '|changeColumn\(\s*[\'"](?<changed>[a-z0-9_]+)[\'"]\s*,\s*\[(?<changes>[^\]]*)\]'
		. '|(?:addIndex|addUniqueIndex|setPrimaryKey)\(\s*\[(?<columns>[^\]]*)\](?<rest>[^;]*);/s';

	/**
	 * Every index on string columns fits the key limit unless it is a prefix index.
	 *
	 * @return void
	 */
	public function testNoMigrationDeclaresAnIndexWiderThanTheMysqlKeyLimit(): void {
		$lengths = [];
		$indexes = [];
		foreach (glob(__DIR__ . '/../../../lib/Migration/*.php') as $file) {
			$table = null;
			preg_match_all(self::PATTERN, (string)file_get_contents($file), $matches, PREG_SET_ORDER | PREG_UNMATCHED_AS_NULL);
			foreach ($matches as $match) {
				if ($match['table'] !== null) {
					$table = $match['table'];
				} elseif ($table === null) {
					continue;
				} elseif ($match['column'] !== null) {
					$this->recordLength(lengths: $lengths, table: $table, column: $match['column'], type: $match['type'], options: $match['options']);
				} elseif ($match['changed'] !== null) {
					$this->recordLength(lengths: $lengths, table: $table, column: $match['changed'], type: 'Types::STRING', options: $match['changes']);
				} elseif ($match['columns'] !== null && str_contains($match['rest'], "'lengths'") === false) {
					preg_match_all('/[\'"]([a-z0-9_]+)[\'"]/', $match['columns'], $columns);
					$indexes[] = [basename($file), $table, $columns[1]];
				}
			}
		}

		$offenders = [];
		foreach ($indexes as [$file, $table, $columns]) {
			$bytes = 0;
			foreach ($columns as $column) {
				$bytes += ($lengths[$table][$column] ?? 0) * self::BYTES_PER_CHARACTER;
			}

			if ($bytes > self::MAX_KEY_BYTES) {
				$offenders[] = $file . ': ' . $table . ' (' . implode(', ', $columns) . ') is ' . $bytes . ' bytes';
			}
		}

		$this->assertSame([], $offenders);
	}//end testNoMigrationDeclaresAnIndexWiderThanTheMysqlKeyLimit()

	/**
	 * Keep the widest string length any migration gives a column.
	 *
	 * @param array<string, array<string, int>> $lengths The lengths seen so far, by table and column.
	 * @param string $table The table name.
	 * @param string $column The column name.
	 * @param string $type The column type expression.
	 * @param string $options The column options source.
	 *
	 * @return void
	 */
	private function recordLength(array &$lengths, string $table, string $column, string $type, string $options): void {
		if (preg_match('/STRING|[\'"]string[\'"]/', $type) !== 1) {
			return;
		}

		$length = 255;
		if (preg_match('/[\'"]length[\'"]\s*=>\s*(\d+)/', $options, $match) === 1) {
			$length = (int)$match[1];
		}

		$lengths[$table][$column] = max($lengths[$table][$column] ?? 0, $length);
	}//end recordLength()
}//end class
