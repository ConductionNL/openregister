<?php

/**
 * OpenRegister ObjectsSearchWindow
 *
 * Reads two things of a unified search query for the objects provider: the
 * `since` / `until` filters as a created-date range, and the page size and
 * offset (the cursor is an integer offset, the size capped at 25).
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCP\Search\ISearchQuery;

/**
 * The created-date range and page window of a search query.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
final class ObjectsSearchWindow {
	/**
	 * Maximum number of results returned per unified-search page.
	 *
	 * @var int
	 */
	private const PAGE_LIMIT = 25;

	/**
	 * Add the `since` / `until` filters as a created-date range.
	 *
	 * @param array<string, mixed> $searchQuery The pipeline query
	 * @param ISearchQuery         $query       The search query from Nextcloud
	 *
	 * @return array<string, mixed> The pipeline query with the range.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function withCreatedRange(array $searchQuery, ISearchQuery $query): array {
		/*
		 * @var string|null $since
		 */

		$since = $query->getFilter('since')?->get();

		/*
		 * @var string|null $until
		 */

		$until = $query->getFilter('until')?->get();

		if ($since !== null) {
			$searchQuery['@self']['created'] = ['$gte' => $since];
		}

		// Added to the range when there is one, else the range on its own.
		if ($until !== null) {
			$searchQuery['@self']['created']['$lte'] = $until;
		}

		return $searchQuery;
	}//end withCreatedRange()

	/**
	 * The page size and offset of a search.
	 *
	 * The cursor is an integer offset serialised as a string (matching the NC
	 * core files/contacts providers). The limit is capped at PAGE_LIMIT.
	 *
	 * @param ISearchQuery $query The search query from Nextcloud
	 *
	 * @return array{0: int, 1: int} The limit and the offset.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function pageWindow(ISearchQuery $query): array {
		$limit = self::PAGE_LIMIT;
		$queryLimit = $query->getLimit();
		if ($queryLimit > 0 && $queryLimit < $limit) {
			$limit = $queryLimit;
		}

		$offset = 0;
		$cursor = $query->getCursor();
		if (is_numeric($cursor) === true) {
			$offset = max(0, (int)$cursor);
		}

		return [$limit, $offset];
	}//end pageWindow()
}//end class
