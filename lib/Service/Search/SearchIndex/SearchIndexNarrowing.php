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
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search\SearchIndex;

use OCA\OpenRegister\Kernel\Contracts\SearchSchemaNarrowingInterface;
use OCA\OpenRegister\Service\Search\SearchDictionaryProvider;
use OCA\OpenRegister\Service\Search\SearchTermParser;
use OCA\OpenRegister\Service\Search\SynonymCaps;
use Psr\Log\LoggerInterface;

/**
 * Narrow the searchable schema list with one index query.
 *
 * The index only says which schemas can hold a hit. The magic-table search
 * then runs over those schemas exactly as before, so matching, access rules,
 * tenancy, the published filter, ordering and paging stay in one place. A
 * schema the index does not cover in full, or that holds an object whose
 * text was cut to the size limit, is always kept. When the index is
 * off, unsupported, the term uses operators, the administered dictionary
 * rewrites the term, or the query fails, the list is returned unchanged.
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
 */
class SearchIndexNarrowing implements SearchSchemaNarrowingInterface {

	/**
	 * Constructor.
	 *
	 * @param SearchIndexStore              $store      The index.
	 * @param SearchIndexState              $state      The flag and the covered schemas.
	 * @param LoggerInterface               $logger     Receives a failed index query.
	 * @param SearchDictionaryProvider|null $dictionary The synonyms object search expands a term with.
	 */
	public function __construct(
		private readonly SearchIndexStore $store,
		private readonly SearchIndexState $state,
		private readonly LoggerInterface $logger,
		private readonly ?SearchDictionaryProvider $dictionary = null,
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
	#[\Override]
	public function narrow(array $schemaIds, ?string $term): array {
		$term = trim((string) $term);
		if ($this->mayNarrow(schemaIds: $schemaIds, term: $term) === false) {
			return $schemaIds;
		}

		$covered    = array_diff_key(array_flip($this->state->coveredSchemas()), array_flip($this->state->cutSchemas()));
		$askable    = array_values(array_filter($schemaIds, static fn (int $id): bool => isset($covered[$id])));
		$candidates = $this->candidatesAmong(askable: $askable, term: $term);
		if ($candidates === null) {
			return $schemaIds;
		}

		return self::keptSchemas(schemaIds: $schemaIds, covered: $covered, candidates: $candidates);
	}//end narrow()

	/**
	 * The schemas kept after narrowing: every uncovered schema, and the covered ones that may hold a hit.
	 *
	 * @param array<int, int>        $schemaIds  The searchable schema ids, in their given order.
	 * @param array<int|string, int> $covered    The schemas the index covers in full, as a lookup.
	 * @param array<int, int>        $candidates The covered schemas that may hold a hit, as a lookup.
	 *
	 * @return array<int, int>
	 */
	private static function keptSchemas(array $schemaIds, array $covered, array $candidates): array {
		return array_values(
			array_filter(
				$schemaIds,
				static fn (int $id): bool => isset($covered[$id]) === false || isset($candidates[$id]) === true
			)
		);
	}//end keptSchemas()

	/**
	 * The covered schemas the index says can hold a hit, as a lookup; null when the index cannot narrow.
	 *
	 * Null when none of the schemas is covered, or when the index query fails.
	 *
	 * @param array<int, int> $askable The searchable schemas the index covers in full.
	 * @param string          $term    The trimmed search term.
	 *
	 * @return array<int, int>|null
	 */
	private function candidatesAmong(array $askable, string $term): ?array {
		if ($askable === []) {
			return null;
		}

		try {
			return array_flip($this->store->candidateSchemas(schemaIds: $askable, term: $term));
		} catch (\Throwable $e) {
			$this->logger->error(
				'[SearchIndex] The index query failed; unified search opens every searchable schema: {error}',
				['error' => $e->getMessage(), 'exception' => $e]
			);

			return null;
		}
	}//end candidatesAmong()

	/**
	 * Whether the index may narrow this search: a term and schemas are given, the index is on and
	 * supported, and the term is one the index text can answer as written.
	 *
	 * @param array<int, int> $schemaIds The searchable schema ids.
	 * @param string          $term      The trimmed search term.
	 *
	 * @return bool
	 */
	private function mayNarrow(array $schemaIds, string $term): bool {
		if ($term === '' || $schemaIds === [] || $this->indexReady() === false) {
			return false;
		}

		// Operators, quotes and wildcards are compiled by object search itself; the index does not mirror that grammar.
		if ((new SearchTermParser())->needsParsing(term: $term) === true) {
			return false;
		}

		return $this->expandsTerm(term: $term) === false;
	}//end mayNarrow()

	/**
	 * Whether the index is switched on and the database supports it.
	 *
	 * @return bool
	 */
	private function indexReady(): bool {
		return $this->state->enabled() === true && $this->store->supported() === true;
	}//end indexReady()

	/**
	 * Whether object search rewrites the term with synonyms, which the index text does not hold.
	 *
	 * @param string $term The trimmed, operator-free term.
	 *
	 * @return bool True when a synonym widens the term; also true when the dictionary cannot be read.
	 */
	private function expandsTerm(string $term): bool {
		if ($this->dictionary === null) {
			return false;
		}

		try {
			return $this->synonymsWiden(provider: $this->dictionary, term: $term);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[SearchIndex] The dictionary could not be read; unified search opens every searchable schema: {error}',
				['error' => $e->getMessage()]
			);

			return true;
		}
	}//end expandsTerm()

	/**
	 * Whether the dictionary of the current language widens the term.
	 *
	 * @param SearchDictionaryProvider $provider The dictionary provider.
	 * @param string                   $term     The trimmed, operator-free term.
	 *
	 * @return bool
	 */
	private function synonymsWiden(SearchDictionaryProvider $provider, string $term): bool {
		$dictionary = $provider->forLanguage();
		if ($dictionary->isEmpty() === true) {
			return false;
		}

		return $dictionary->expand(
			term: $term,
			caps: new SynonymCaps(perGroup: $provider->perGroupCap(), perQuery: $provider->perQueryCap())
		)->changed();
	}//end synonymsWiden()
}//end class
