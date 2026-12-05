<?php

/**
 * SearchIndexNarrowing: the searchable schemas a unified search still has to open.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search\SearchIndex
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link https://OpenRegister.app
 * @spec openspec/changes/unified-search-index-table/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search\SearchIndex;

use OCA\OpenRegister\Service\Search\SearchTermParser;
use Psr\Log\LoggerInterface;

/**
 * Narrow the searchable schema list with one index query.
 *
 * The index only says which schemas can hold a hit. The magic-table search
 * then runs over those schemas exactly as before, so matching, access rules,
 * tenancy, the published filter, ordering and paging stay in one place. A
 * schema the index does not cover in full is always kept. When the index is
 * off, unsupported, the term uses operators, or the query fails, the list is
 * returned unchanged.
 *
 * @spec openspec/changes/unified-search-index-table/specs/unified-search-provider/spec.md
 */
class SearchIndexNarrowing {

	/**
	 * Constructor.
	 *
	 * @param SearchIndexStore $store  The index.
	 * @param SearchIndexState $state  The flag and the covered schemas.
	 * @param LoggerInterface  $logger Receives a failed index query.
	 */
	public function __construct(
		private readonly SearchIndexStore $store,
		private readonly SearchIndexState $state,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The schemas to search for the term, in their given order.
	 *
	 * @param array<int, int> $schemaIds The searchable schema ids.
	 * @param string|null     $term      The search term.
	 *
	 * @return array<int, int> The schemas that may hold a hit, plus every schema the index does not cover.
	 */
	public function narrow(array $schemaIds, ?string $term): array {
		$term = trim((string) $term);
		if ($term === '' || $schemaIds === [] || $this->state->enabled() === false || $this->store->supported() === false) {
			return $schemaIds;
		}

		// Operators, quotes and wildcards are compiled by object search itself; the index does not mirror that grammar.
		if ((new SearchTermParser())->needsParsing(term: $term) === true) {
			return $schemaIds;
		}

		$covered = array_flip($this->state->coveredSchemas());
		$askable = array_values(array_filter($schemaIds, static fn (int $id): bool => isset($covered[$id])));
		if ($askable === []) {
			return $schemaIds;
		}

		try {
			$candidates = array_flip($this->store->candidateSchemas(schemaIds: $askable, term: $term));
		} catch (\Throwable $e) {
			$this->logger->error(
				'[SearchIndex] The index query failed; unified search opens every searchable schema: {error}',
				['error' => $e->getMessage(), 'exception' => $e]
			);

			return $schemaIds;
		}

		return array_values(
			array_filter(
				$schemaIds,
				static fn (int $id): bool => isset($covered[$id]) === false || isset($candidates[$id]) === true
			)
		);
	}//end narrow()
}//end class
