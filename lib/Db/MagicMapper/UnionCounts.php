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
		$parts = [];
		$params = [];
		$types = [];
		$keys = [];
		foreach ($queries as $key => $query) {
			$index = count($keys);
			$part = $this->part(query: $query, index: $index);
			if ($part === null) {
				return null;
			}

			$keys[$index] = (string)$key;
			$parts[] = $part['sql'];
			$params += $part['params'];
			$types += $part['types'];
		}

		if ($parts === []) {
			return [];
		}

		try {
			$result = $this->db->executeQuery(implode(' UNION ALL ', $parts), $params, $types);
			$rows = $result->fetchAll();
			$result->closeCursor();
		} catch (\Throwable $e) {
			return null;
		}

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
	}//end chunkCounts()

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
		$given = $query->getParameters();
		$givenTypes = $query->getParameterTypes();
		$params = [];
		$types = [];
		foreach ($given as $name => $value) {
			if (is_string($name) === false) {
				return null;
			}

			$params['u'.$index.'_'.$name] = $value;
			if (array_key_exists($name, $givenTypes) === true) {
				$types['u'.$index.'_'.$name] = $givenTypes[$name];
			}
		}

		if (str_contains($sql, '?') === true) {
			return null;
		}

		// A placeholder is ':' + a parameter name, not preceded by ':' or a word
		// character (PostgreSQL '::type' casts and 'a:b' text stay as they are).
		$renamed = preg_replace_callback(
			'/(?<![:\w]):([A-Za-z_]\w*)/',
			static function (array $match) use ($given, $index): string {
				if (array_key_exists($match[1], $given) === true) {
					return ':u'.$index.'_'.$match[1];
				}

				return $match[0];
			},
			$sql
		);
		if ($renamed === null) {
			return null;
		}

		return [
			'sql' => 'SELECT '.$index.' AS pair_index, c'.$index.'.* FROM ('.$renamed.') c'.$index,
			'params' => $params,
			'types' => $types,
		];
	}//end part()
}//end class
