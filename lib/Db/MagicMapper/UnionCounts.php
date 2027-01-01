<?php

/**
 * UnionCounts
 *
 * Runs many single-table COUNT queries as one statement.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Handler
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * Many COUNT queries, each built exactly as for its own table, sent as
 * `SELECT <i> AS pair_index, c<i>.* FROM (<count query>) c<i> UNION ALL ...`.
 *
 * Every query keeps its own SQL and parameters; only the parameter names are
 * prefixed per query so they cannot collide. A statement walking hundreds of
 * tables (the dashboard counts every register/schema table) then costs one
 * round trip per chunk instead of one per table.
 *
 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-1
 */
final class UnionCounts {

	/**
	 * Count queries per statement: well inside every database's placeholder limit.
	 *
	 * @var int
	 */
	public const CHUNK = 100;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The connection the statement runs on.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IDBConnection $db,
	) {
	}//end __construct()

	/**
	 * The counts of the queries, keyed as given; a chunk that cannot be combined
	 * or run is left out, so its caller counts those keys on their own.
	 *
	 * @param array<string, IQueryBuilder> $queries Count queries selecting one `count` column, keyed by caller key.
	 *
	 * @return array<string, int> The counts that were made.
	 *
	 * @spec openspec/changes/archive/2026-11-30-dashboard-pair-counts-in-one-statement/tasks.md#task-1
	 */
	public function counts(array $queries): array {
		$counts = [];
		foreach (array_chunk($queries, self::CHUNK, true) as $chunk) {
			$counts += ($this->chunkCounts(queries: $chunk) ?? []);
		}

		return $counts;
	}//end counts()

	/**
	 * One statement for one chunk, or null when it cannot be combined or fails.
	 *
	 * @param array<string, IQueryBuilder> $queries The chunk.
	 *
	 * @return array<string, int>|null The counts by key.
	 */
	private function chunkCounts(array $queries): ?array {
		$union = $this->union(queries: $queries);
		if ($union === null) {
			return null;
		}

		if ($union['keys'] === []) {
			return [];
		}

		$rows = $this->run(union: $union);
		if ($rows === null) {
			return null;
		}

		return $this->countsOf(rows: $rows, keys: $union['keys']);
	}//end chunkCounts()

	/**
	 * The members of one chunk combined into one statement.
	 *
	 * @param array<string, IQueryBuilder> $queries The chunk.
	 *
	 * @return array{sql: string, params: array<string, mixed>, types: array<string, mixed>, keys: array<int, string>}|null
	 *   The statement, or null when a member cannot be combined.
	 */
	private function union(array $queries): ?array {
		$parts = [];
		$keys = [];
		foreach ($queries as $key => $query) {
			$part = $this->part(query: $query, index: count($keys));
			if ($part === null) {
				return null;
			}

			$keys[] = (string)$key;
			$parts[] = $part;
		}

		return self::combined(parts: $parts, keys: $keys);
	}//end union()

	/**
	 * The members joined into one statement; their parameter names carry their
	 * index, so merging them cannot overwrite one.
	 *
	 * @param array<int, array{sql: string, params: array<string, mixed>, types: array<string, mixed>}> $parts The members.
	 * @param array<int, string>                                                                         $keys  The caller key per member index.
	 *
	 * @return array{sql: string, params: array<string, mixed>, types: array<string, mixed>, keys: array<int, string>} The statement.
	 */
	private static function combined(array $parts, array $keys): array {
		return [
			'sql' => implode(' UNION ALL ', array_column($parts, 'sql')),
			'params' => array_merge([], ...array_column($parts, 'params')),
			'types' => array_merge([], ...array_column($parts, 'types')),
			'keys' => $keys,
		];
	}//end combined()

	/**
	 * The rows of the combined statement, or null when it fails.
	 *
	 * @param array{sql: string, params: array<string, mixed>, types: array<string, mixed>} $union The statement.
	 *
	 * @return array<int, array<string, mixed>>|null The rows.
	 */
	private function run(array $union): ?array {
		try {
			$result = $this->db->executeQuery($union['sql'], $union['params'], $union['types']);
			$rows = $result->fetchAll();
			$result->closeCursor();
		} catch (\Throwable $e) {
			return null;
		}

		return $rows;
	}//end run()

	/**
	 * The count of every member, or null when a row is unknown or one is missing.
	 *
	 * @param array<int, array<string, mixed>> $rows The rows of the statement.
	 * @param array<int, string>               $keys The caller key per member index.
	 *
	 * @return array<string, int>|null The counts by key.
	 */
	private function countsOf(array $rows, array $keys): array|null {
		$counts = [];
		foreach ($rows as $row) {
			$index = (int)($row['pair_index'] ?? -1);
			if (isset($keys[$index]) === false || array_key_exists('count', $row) === false) {
				return null;
			}

			$counts[$keys[$index]] = (int)$row['count'];
		}

		if (count($counts) !== count($keys)) {
			return null;
		}

		return $counts;
	}//end countsOf()

	/**
	 * One query as a member of the union, its parameters renamed `u<i>_<name>`.
	 *
	 * @param IQueryBuilder $query The count query.
	 * @param int           $index Its position in the chunk.
	 *
	 * @return array{sql: string, params: array<string, mixed>, types: array<string, mixed>}|null Null when it uses positional parameters.
	 */
	private function part(IQueryBuilder $query, int $index): ?array {
		$sql = $query->getSQL();
		$renamed = $this->renamedParameters(query: $query, index: $index);
		if ($renamed === null || str_contains($sql, '?') === true) {
			return null;
		}

		$member = $this->memberSql(query: $query, index: $index);
		if ($member === null) {
			return null;
		}

		return ['sql' => $member] + $renamed;
	}//end part()

	/**
	 * The parameters and their types of one query, renamed `u<i>_<name>`.
	 *
	 * @param IQueryBuilder $query The count query.
	 * @param int           $index Its position in the chunk.
	 *
	 * @return array{params: array<string, mixed>, types: array<string, mixed>}|null Null when a parameter is positional.
	 */
	private function renamedParameters(IQueryBuilder $query, int $index): ?array {
		$givenTypes = $query->getParameterTypes();
		$params = [];
		$types = [];
		foreach ($query->getParameters() as $name => $value) {
			if (is_string($name) === false) {
				return null;
			}

			$params['u'.$index.'_'.$name] = $value;
			if (array_key_exists($name, $givenTypes) === true) {
				$types['u'.$index.'_'.$name] = $givenTypes[$name];
			}
		}

		return ['params' => $params, 'types' => $types];
	}//end renamedParameters()

	/**
	 * The SQL of one query as a union member, its named placeholders renamed `:u<i>_<name>`.
	 *
	 * A placeholder is ':' + a parameter name, not preceded by ':' or a word
	 * character (PostgreSQL '::type' casts and 'a:b' text stay as they are).
	 *
	 * @param IQueryBuilder $query The count query.
	 * @param int           $index Its position in the chunk.
	 *
	 * @return string|null The member SQL, or null when the pattern fails.
	 */
	private function memberSql(IQueryBuilder $query, int $index): ?string {
		$renamed = preg_replace_callback(
			'/(?<![:\w]):([A-Za-z_]\w*)/',
			self::placeholderRenamer(given: $query->getParameters(), index: $index),
			$query->getSQL()
		);
		if ($renamed === null) {
			return null;
		}

		return 'SELECT '.$index.' AS pair_index, c'.$index.'.* FROM ('.$renamed.') c'.$index;
	}//end memberSql()

	/**
	 * The callback that renames a placeholder of one of the query's own parameters
	 * to `:u<i>_<name>` and leaves any other match as written.
	 *
	 * @param array<string, mixed> $given The query's parameters by name.
	 * @param int                  $index Its position in the chunk.
	 *
	 * @return \Closure(array<int, string>): string The callback.
	 */
	private static function placeholderRenamer(array $given, int $index): \Closure {
		return static function (array $match) use ($given, $index): string {
			if (array_key_exists($match[1], $given) === true) {
				return ':u'.$index.'_'.$match[1];
			}

			return $match[0];
		};
	}//end placeholderRenamer()
}//end class
