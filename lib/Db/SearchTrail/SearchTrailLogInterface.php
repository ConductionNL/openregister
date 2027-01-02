<?php

/**
 * SearchTrailLogInterface: Record a search trail and page or count the recorded ones.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Db\SearchTrail
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SearchTrail;

use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrailCriteria;
use OCA\OpenRegister\Db\SearchTrailOutcome;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Record a search trail and page or count the recorded ones.
 *
 * One role of SearchTrailMapperInterface, which extends every role.
 */
interface SearchTrailLogInterface {

	/**
	 * Create a new search trail entry
	 *
	 * @param array              $searchQuery The search query parameters.
	 * @param SearchTrailOutcome $outcome     The finished outcome values of the search.
	 *
	 * @return SearchTrail The created search trail entity
	 */
	public function createSearchTrail(array $searchQuery, SearchTrailOutcome $outcome): SearchTrail;

	/**
	 * Find all search trails with optional filters
	 *
	 * @param ListQuery                $query    The page and its sort; unbounded for every row.
	 * @param SearchTrailCriteria|null $criteria Filters, search term and created window; null for all.
	 *
	 * @return SearchTrail[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\SearchTrail>
	 */
	public function findAll(ListQuery $query, ?SearchTrailCriteria $criteria = null): array;

	/**
	 * Count search trails with optional filters
	 *
	 * @param SearchTrailCriteria|null $criteria Filters, search term and created window; null for all.
	 *
	 * @return int Number of matching search trails
	 */
	public function count(?SearchTrailCriteria $criteria = null): int;

	/**
	 * Count the search trails per value of a column, largest first, in one grouped query.
	 *
	 * @param string                   $column   The column to group by: `register`, `schema` or `user`.
	 * @param SearchTrailCriteria|null $criteria Filters, search term and created window; null for all.
	 *
	 * @return array<string, int> The count per value; an entry without a value is keyed by an empty string.
	 */
	public function countGrouped(string $column, ?SearchTrailCriteria $criteria = null): array;
}//end interface
