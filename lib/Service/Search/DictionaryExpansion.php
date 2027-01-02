<?php

/**
 * What the dictionary did to a query, said out loud.
 *
 * 🔴 A RESULT NOBODY EXPECTED MUST CARRY ITS OWN REASON. Expansion is the one
 * search feature that returns rows the searcher did not ask for: they typed
 * `omgevingsvergunning` and got a `bouwvergunning` back. Without this report
 * that reads as a broken search, and the person has no way to discover that an
 * administrator taught it the word.
 *
 * 🔴 THE REPORT NAMES WHAT THE DICTIONARY ADDED, not what the search matched.
 * Listing matched terms would let anything the pipeline attached appear as
 * though an administrator had declared it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use JsonSerializable;

/**
 * The account a search gives of its own expansion.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class DictionaryExpansion implements JsonSerializable {

	/**
	 * Constructor.
	 *
	 * @param string              $term      The term the search actually runs.
	 * @param string              $original  The term as typed.
	 * @param string[]            $added     Synonyms the dictionary added.
	 * @param DictionaryStopwords $stopwords Stopwords dropped, and whether the original stood regardless.
	 * @param string[]            $capped    Words that lost synonyms to the per-group or per-query cap.
	 */
	private function __construct(
		private readonly string $term,
		private readonly string $original,
		private readonly array $added,
		private readonly DictionaryStopwords $stopwords,
		private readonly array $capped=[],
	) {
	}//end __construct()

	/**
	 * The dictionary had nothing to say.
	 *
	 * @param string $term The term.
	 *
	 * @return self The expansion.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function unchanged(string $term): self {
		return new self(term: $term, original: $term, added: [], stopwords: new DictionaryStopwords());
	}//end unchanged()

	/**
	 * The dictionary changed the term.
	 *
	 * @param string   $term     The rewritten term.
	 * @param string   $original The term as typed.
	 * @param string[] $added    Synonyms added.
	 * @param string[] $removed  Stopwords dropped.
	 *
	 * @return self The expansion.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function expanded(string $term, string $original, array $added, array $removed): self {
		return new self(term: $term, original: $original, added: $added, stopwords: new DictionaryStopwords(removed: $removed));
	}//end expanded()

	/**
	 * This expansion, with the words a cap cut short.
	 *
	 * @param string[] $capped Words that lost synonyms to the per-group or per-query cap.
	 *
	 * @return self The expansion with its capped words.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function withCapped(array $capped): self {
		return new self(
			term: $this->term,
			original: $this->original,
			added: $this->added,
			stopwords: $this->stopwords,
			capped: $capped
		);
	}//end withCapped()

	/**
	 * Every word was a stopword, so the term as typed stands.
	 *
	 * @param string   $term    The original term.
	 * @param string[] $removed The stopwords that would have been dropped.
	 *
	 * @return self The expansion.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public static function stopwordsWouldEmptyIt(string $term, array $removed): self {
		return new self(term: $term, original: $term, added: [], stopwords: new DictionaryStopwords(removed: $removed, kept: true));
	}//end stopwordsWouldEmptyIt()

	/**
	 * The term the search runs.
	 *
	 * @return string The term.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function term(): string {
		return $this->term;
	}//end term()

	/**
	 * The term the search runs as groups of alternatives: one group per kept
	 * word, holding the word and the synonyms the dictionary added for it.
	 * A match holds one alternative of every group (#4038: the chunk arm cannot
	 * read the `(a OR b)` syntax and searches these groups instead).
	 *
	 * @return array<int, array<int, string>> The groups, in term order.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function groups(): array {
		preg_match_all('/\(([^()]*)\)|(\S+)/u', $this->term, $matches, PREG_SET_ORDER);
		$groups = [];
		foreach ($matches as $match) {
			if (($match[2] ?? '') !== '') {
				$groups[] = [$match[2]];
				continue;
			}

			$alternatives = array_values(array_filter(array_map('trim', explode(' OR ', $match[1])), static fn (string $alt): bool => $alt !== ''));
			if ($alternatives !== []) {
				$groups[] = $alternatives;
			}
		}

		return $groups;
	}//end groups()

	/**
	 * Whether the term the search runs differs from the one that was typed.
	 *
	 * @return bool True when it does.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function changed(): bool {
		return ($this->term !== $this->original);
	}//end changed()

	/**
	 * Whether this expansion is worth reporting at all.
	 *
	 * A term nothing happened to says nothing: an `@self.dictionary` block on
	 * every search would be noise on the many to serve the few.
	 *
	 * @return bool True when the dictionary did something, or a cap cut it short.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function isReportable(): bool {
		return ($this->changed() === true
			|| $this->stopwords->removed !== []
			|| $this->stopwords->kept === true
			|| $this->capped !== []);
	}//end isReportable()

	/**
	 * The report.
	 *
	 * @return array<string, mixed> The account.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return [
			'original' => $this->original,
			'searched' => $this->term,
			'added' => $this->added,
			'removedStopwords' => $this->stopwords->removed,
			// Says WHY nothing was removed from a term made only of stopwords,
			// which otherwise looks like a dictionary that did not load.
			'keptBecauseRemovalWouldEmptyIt' => $this->stopwords->kept,
			// Words whose synonyms a cap cut short, so the reader knows the
			// results may miss matches the dictionary would otherwise find.
			'capped' => $this->capped,
		];
	}//end jsonSerialize()
}//end class
