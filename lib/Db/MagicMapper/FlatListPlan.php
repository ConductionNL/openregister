<?php

/**
 * FlatListPlan: a plain list query of one register and schema as a one-scan query plan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\MagicMapper\Plan\Slice;
use OCA\OpenRegister\Db\MagicMapper\Plan\SliceBounds;
use OCA\OpenRegister\Db\MagicMapper\Plan\Sort;
use OCA\OpenRegister\Support\QueryLimit;

/**
 * Compiles the flat list query of `searchObjects` into a one-`Scan` plan, so a list read runs
 * through the same executor as every other plan (REQ-SEA-003).
 *
 * The plan is `Slice(Sort(Scan))`: the scan carries the caller's access rules (the executor
 * adds them), the sort is the list path's stable default `_id ASC`, and the slice is the
 * list path's `_limit` with `_offset` or the 1-based `_page`. A query that asks for anything
 * else (a property filter, an order, a search term, a lens, a count, or reading without RBAC
 * or multitenancy) is not flat yet and gives null, so the caller keeps the list path for it.
 * Each later slice of the engine work moves one more of those into the plan.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.2
 */
final class FlatListPlan {

	/**
	 * The alias of the one scan; also the alias the list path uses for its table.
	 */
	public const ALIAS = 't';

	/**
	 * The keys that name the register and schema; the scan reads them.
	 */
	private const TARGET_KEYS = ['register', 'schema', '_register', '_schema'];

	/**
	 * The paging keys; the slice reads them.
	 */
	private const PAGING_KEYS = ['_limit', '_offset', '_page'];

	/**
	 * Keys the list read itself does not act on: they shape the rendering of the objects
	 * after the read, so the rows are the same with or without them.
	 */
	private const RENDER_KEYS = ['_extend', '_fields', '_unset', '_debug', '_validation', '_events'];

	/**
	 * The scope flags; a flat read applies both.
	 */
	private const SCOPE_KEYS = ['_rbac', '_multitenancy'];

	/**
	 * Keep the query to compile.
	 *
	 * @param array<string, mixed> $query The search query, as searchObjects hands it to one table.
	 */
	public function __construct(
		private readonly array $query,
	) {
	}//end __construct()

	/**
	 * The one-scan plan of the query on a table, or null when the query is not flat.
	 *
	 * @param ScanTarget $target The register and schema of the table.
	 *
	 * @return MagicQueryPlan|null The plan, or null when the list path must answer the query.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.2
	 */
	public function forTable(ScanTarget $target): ?MagicQueryPlan {
		$query = $this->query;
		if (self::isFlat(query: $query) === false) {
			return null;
		}

		$limit = QueryLimit::normalise($query['_limit'] ?? null);
		$scan  = new Scan(target: $target, alias: self::ALIAS);
		$sort  = new Sort(input: $scan, keys: [[new ColumnRef(alias: self::ALIAS, column: '_id'), false]]);

		return new MagicQueryPlan(
			root: new Slice(input: $sort, bounds: new SliceBounds(offset: self::offset(query: $query, limit: $limit), limit: $limit))
		);
	}//end forTable()

	/**
	 * Whether every key of the query is one a one-scan plan answers the same as the list path.
	 *
	 * @param array<string, mixed> $query The search query.
	 *
	 * @return bool True when the query is flat.
	 */
	private static function isFlat(array $query): bool {
		foreach ($query as $key => $value) {
			if (self::isFlatKey(key: (string) $key, value: $value) === false) {
				return false;
			}
		}

		return true;
	}//end isFlat()

	/**
	 * Whether one key of the query keeps it flat.
	 *
	 * @param string $key   The key.
	 * @param mixed  $value Its value.
	 *
	 * @return bool True when the plan answers the key the way the list path does.
	 */
	private static function isFlatKey(string $key, mixed $value): bool {
		if ($key === '@self') {
			return is_array($value) === true && array_diff(array_keys($value), ['register', 'schema']) === [];
		}

		if (in_array($key, self::SCOPE_KEYS, true) === true) {
			return $value === true;
		}

		return in_array($key, [...self::TARGET_KEYS, ...self::PAGING_KEYS, ...self::RENDER_KEYS], true);
	}//end isFlatKey()

	/**
	 * The rows to skip: `_offset`, else the start of the 1-based `_page`, never negative.
	 *
	 * The same reading as the list path's MagicSearchHandler::pageOffset().
	 *
	 * @param array<string, mixed> $query The search query.
	 * @param int|null             $limit The normalised limit, null for unlimited.
	 *
	 * @return int The offset.
	 */
	private static function offset(array $query, ?int $limit): int {
		$offset = $query['_offset'] ?? null;
		if ($offset !== null) {
			return max(0, (int) $offset);
		}

		$page = $query['_page'] ?? null;
		if ($page === null || $limit === null) {
			return 0;
		}

		return max(0, ((int) $page - 1) * $limit);
	}//end offset()
}//end class
