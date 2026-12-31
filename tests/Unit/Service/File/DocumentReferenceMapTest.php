<?php

/**
 * Every column that can hold a Nextcloud node id is mapped for the move.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\DocumentReferenceMap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Reads the migrations and the object property shapes against the map.
 */
#[CoversClass(DocumentReferenceMap::class)]
class DocumentReferenceMapTest extends TestCase {

	/**
	 * Column names that look like a node id.
	 */
	private const ID_SHAPED = '/(^|_)(file_id|fileid|folder|node_id)$/';

	/**
	 * Every "table.column" a migration adds whose name looks like a node id.
	 *
	 * Tables are resolved from literal names and from the migration's own
	 * `self::CONSTANT` table names. Columns are read from literal
	 * `addColumn('name')` calls and from a `foreach (self::COLUMNS as $name => ...)`
	 * loop that hands `$name` to `addColumn`, whose keys are the column names.
	 *
	 * @return list<string>
	 */
	private static function idShapedColumns(): array {
		$found = [];
		foreach (glob(dirname(__DIR__, 4) . '/lib/Migration/*.php') as $file) {
			$source = (string)file_get_contents($file);
			$constants = [];
			preg_match_all('/const\s+(\w+)\s*=\s*\'([a-z_]+)\'/', $source, $matches, PREG_SET_ORDER);
			foreach ($matches as $match) {
				$constants[$match[1]] = $match[2];
			}

			$table = null;
			$pattern = '/(?:getTable|createTable)\(\s*(?:tableName:\s*)?(?:[\'"]([a-z_]+)[\'"]|self::(\w+))|addColumn\(\s*[\'"]([a-z_]+)[\'"]'
				. '|foreach\s*\(\s*self::(\w+)\s+as\s+\$(\w+)\s*=>[^{]*\{[^}]*?addColumn\(\s*\$\5\b/';
			preg_match_all($pattern, $source, $tokens, PREG_SET_ORDER);
			foreach ($tokens as $token) {
				if (($token[4] ?? '') !== '') {
					foreach (self::constantKeys(source: $source, name: $token[4]) as $column) {
						if ($table !== null && preg_match(self::ID_SHAPED, $column) === 1) {
							$found[$table . '.' . $column] = true;
						}
					}

					continue;
				}

				if (($token[3] ?? '') !== '') {
					if ($table !== null && preg_match(self::ID_SHAPED, $token[3]) === 1) {
						$found[$table . '.' . $token[3]] = true;
					}

					continue;
				}

				$table = $token[1] !== '' ? $token[1] : ($constants[$token[2]] ?? null);
			}
		}

		foreach (glob(dirname(__DIR__, 4) . '/lib/Migration/*.php') as $file) {
			foreach (self::jsonColumns(source: (string)file_get_contents($file)) as $column) {
				if (preg_match(self::ID_SHAPED, explode('.', $column)[1]) === 1) {
					$found[$column] = true;
				}
			}
		}

		$columns = array_keys($found);
		sort($columns);
		return $columns;
	}//end idShapedColumns()

	/**
	 * The string keys of a migration's `const NAME = [...]` column map.
	 *
	 * @param string $source The migration's PHP source.
	 * @param string $name   The constant's name.
	 *
	 * @return list<string>
	 */
	private static function constantKeys(string $source, string $name): array {
		if (preg_match('/const\s+' . preg_quote($name, '/') . '\s*=\s*\[(.*?)\n\s*\];/s', $source, $body) !== 1) {
			return [];
		}

		preg_match_all('/^\s*\'([a-z_]+)\'\s*=>/m', $body[1], $keys);
		return $keys[1];
	}//end constantKeys()

	/**
	 * Every "table.column" a migration adds from a JSON column file beside it.
	 *
	 * Four shapes: `tables` keyed by table name, each with its `columns`; a
	 * column map the migration hands to `getTable('t')` as `$data['key']`;
	 * one table's `columns` for the single table the migration names; and a
	 * blueprint read from `self::FILE` whose `columns` are created in
	 * `tableName: self::TABLE`.
	 *
	 * @param string $source The migration's PHP source.
	 *
	 * @return list<string>
	 */
	private static function jsonColumns(string $source): array {
		preg_match_all('#__DIR__\s*\.\s*\'/([\w-]+\.json)\'#', $source, $files);
		preg_match_all('/getTable\(\s*\'([a-z_]+)\'\s*\)\s*,\s*columns:\s*\$data\[\'(\w+)\'\]/', $source, $handed, PREG_SET_ORDER);
		preg_match_all('/(?:hasTable|createTable)\(\s*\'([a-z_]+)\'/', $source, $named);
		$columns = [];
		foreach ($files[1] as $name) {
			$data = json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/lib/Migration/' . $name), true);
			foreach (($data['tables'] ?? []) as $table => $definition) {
				foreach (array_keys($definition['columns'] ?? []) as $column) {
					$columns[] = $table . '.' . $column;
				}
			}

			foreach ($handed as [, $table, $key]) {
				foreach (array_keys($data[$key] ?? []) as $column) {
					$columns[] = $table . '.' . $column;
				}
			}

			$tables = array_values(array_unique($named[1]));
			if (isset($data['columns']) === true && count($tables) === 1) {
				foreach (array_keys($data['columns']) as $column) {
					$columns[] = $tables[0] . '.' . $column;
				}
			}
		}

		return array_merge($columns, self::blueprintColumns(source: $source));
	}//end jsonColumns()

	/**
	 * Every "table.column" a migration creates from a blueprint file named by constants.
	 *
	 * The shape is `read(file: self::FILE)` followed by `tableName: self::TABLE`,
	 * where FILE is `__DIR__ . '/x.json'` and TABLE a literal table name.
	 *
	 * @param string $source The migration's PHP source.
	 *
	 * @return list<string>
	 */
	private static function blueprintColumns(string $source): array {
		preg_match_all('/const\s+(\w+)\s*=\s*(?:__DIR__\s*\.\s*)?\'\/?([\w.-]+)\'/', $source, $constants, PREG_SET_ORDER);
		$values = [];
		foreach ($constants as [, $name, $value]) {
			$values[$name] = $value;
		}

		preg_match_all('/read\(\s*file:\s*self::(\w+)\s*\).*?tableName:\s*self::(\w+)/s', $source, $reads, PREG_SET_ORDER);
		$columns = [];
		foreach ($reads as [, $file, $table]) {
			if (isset($values[$file], $values[$table]) === false || str_ends_with($values[$file], '.json') === false) {
				continue;
			}

			$data = json_decode((string)file_get_contents(dirname(__DIR__, 4) . '/lib/Migration/' . $values[$file]), true);
			foreach (array_keys($data['columns'] ?? []) as $column) {
				$columns[] = $values[$table] . '.' . $column;
			}
		}

		return $columns;
	}//end blueprintColumns()

	public function testEveryFileIdColumnIsMapped(): void {
		$map = new DocumentReferenceMap();
		$unknown = [];
		foreach (self::idShapedColumns() as $column) {
			[$table, $name] = explode('.', $column);
			if ($map->isMapped(table: $table, column: $name) === false && isset($map->notFileIds()[$column]) === false) {
				$unknown[] = $column;
			}
		}

		$this->assertSame([], $unknown, "A column holds a file id the move would not rewrite. Map it, or list it as not a file id with the reason:\n" . implode("\n", $unknown));
	}//end testEveryFileIdColumnIsMapped()

	public function testTheScanFindsTheKnownColumns(): void {
		$columns = self::idShapedColumns();

		// Columns whose migration reads them from a JSON file beside it.
		$this->assertContains('openregister_objects.folder', $columns);

		$this->assertContains('openregister_registers.folder', $columns);
		$this->assertContains('openregister_file_texts.file_id', $columns);
		$this->assertContains('openregister_tasks.node_id', $columns);

		// A column map looped into addColumn, and a table blueprint read from a JSON file.
		$this->assertContains('openregister_flow_moments.node_id', $columns);
		$this->assertContains('openregister_task_sequences.node_id', $columns);
	}//end testTheScanFindsTheKnownColumns()

	public function testEveryExclusionNamesAColumnThatExists(): void {
		$columns = self::idShapedColumns();
		$stale = array_values(array_diff(array_keys((new DocumentReferenceMap())->notFileIds()), $columns));

		$this->assertSame([], $stale, 'An exclusion names a column no migration adds.');
	}//end testEveryExclusionNamesAColumnThatExists()

	public function testChunksAreMappedOnlyForFileSources(): void {
		$chunks = array_values(array_filter((new DocumentReferenceMap())->columns(), fn (array $entry) => $entry['table'] === 'openregister_chunks'));

		$this->assertSame([['table' => 'openregister_chunks', 'column' => 'source_id', 'kind' => 'file', 'where' => ['source_type' => 'file']]], $chunks);
	}//end testChunksAreMappedOnlyForFileSources()

	public function testFileIdsAreReadInEveryShapeAFilePropertyTakes(): void {
		$object = [
			'single' => 12,
			'text' => '13',
			'many' => [14, '15', ['id' => 16, 'path' => 'x']],
			'asObject' => ['id' => 17, 'title' => 'a.pdf'],
			'empty' => null,
			'notAFile' => 18,
		];

		$found = (new DocumentReferenceMap())->objectFileIds(object: $object, properties: ['single', 'text', 'many', 'asObject', 'empty', 'missing']);

		$this->assertSame(['single' => [12], 'text' => [13], 'many' => [14, 15, 16], 'asObject' => [17]], $found);
	}//end testFileIdsAreReadInEveryShapeAFilePropertyTakes()

	public function testRewritingKeepsEachValueItsShape(): void {
		$object = [
			'single' => 12,
			'text' => '13',
			'many' => [14, '15', ['id' => 16, 'path' => 'x']],
			'asObject' => ['id' => 17, 'title' => 'a.pdf'],
			'notMoved' => 99,
			'notAFile' => 12,
		];
		$moved = [12 => 112, 13 => 113, 14 => 114, 15 => 115, 16 => 116, 17 => 117];

		$rewritten = (new DocumentReferenceMap())->rewriteObject(object: $object, properties: ['single', 'text', 'many', 'asObject', 'notMoved'], moved: $moved);

		$this->assertSame([
			'single' => 112,
			'text' => '113',
			'many' => [114, '115', ['id' => 116, 'path' => 'x']],
			'asObject' => ['id' => 117, 'title' => 'a.pdf'],
			'notMoved' => 99,
			'notAFile' => 12,
		], $rewritten);
	}//end testRewritingKeepsEachValueItsShape()
}//end class
