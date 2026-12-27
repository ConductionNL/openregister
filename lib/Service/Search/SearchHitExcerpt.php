<?php

/**
 * OpenRegister search hit excerpt.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

/**
 * The excerpt line of a search hit: a window around the term in the object's
 * own string values, else its summary or shortened description.
 *
 * Moved out of ObjectSearchResultFormatter unchanged.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
final class SearchHitExcerpt {
	/**
	 * Characters of context on each side of the matched term.
	 *
	 * @var int
	 */
	private const EXCERPT_CONTEXT = 60;

	/**
	 * Build an excerpt around the first occurrence of the term.
	 *
	 * Walks the object's top-level scalar string values in property order
	 * (skipping `@self`), returns ±EXCERPT_CONTEXT chars around the first
	 * case-insensitive match of the term (ellipsised, matched substring
	 * left verbatim). With no string match — numeric/relational hit or a
	 * filter-only browse — falls back to `summary`, then a truncated
	 * `description`, then an empty string. The object passed in is the
	 * rendered object the user is allowed to read, so field-level security
	 * already redacted hidden fields from the excerpt source.
	 *
	 * @param array $object The rendered object data.
	 * @param string $term The search term (empty for filter-only browse).
	 *
	 * @return string The excerpt, or an empty string.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Excerpt walks fields with several optional paths.
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Excerpt has multiple fallback branches.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function of(array $object, string $term): string {
		if ($term !== '') {
			$excerpt = $this->termExcerpt(object: $object, term: $term);
			if ($excerpt !== null) {
				return $excerpt;
			}
		}

		return self::fallbackExcerpt(object: $object);
	}//end of()

	/**
	 * The excerpt around the term in the first of the object's own string values that holds it.
	 *
	 * @param array  $object The rendered object data.
	 * @param string $term   The (non-empty) search term.
	 *
	 * @return string|null The excerpt, or null when no own string value holds the term.
	 */
	private function termExcerpt(array $object, string $term): ?string {
		foreach ($this->ownStringValues(object: $object) as $value) {
			$excerpt = self::excerptAround(value: $value, term: $term);
			if ($excerpt !== null) {
				return $excerpt;
			}
		}

		return null;
	}//end termExcerpt()

	/**
	 * The object's own string values, in property order: the only excerpt material.
	 *
	 * `@self` is metadata, and an `_`-prefixed key is reserved: it is
	 * something the pipeline attached, not something the schema declares and
	 * field-level security rendered. Now that file text is in scope, that
	 * distinction is load-bearing. A chunk carries the text of a whole FILE,
	 * which can hold values the reader is redacted out of on the object, so an
	 * excerpt drawn from an attached key would leak past a redaction that the
	 * object itself still honours.
	 *
	 * @param array $object The rendered object data.
	 *
	 * @return list<string>
	 */
	private function ownStringValues(array $object): array {
		$values = [];
		foreach ($object as $key => $value) {
			if ($this->isOwnKey(key: (string)$key) === true && is_string($value) === true) {
				$values[] = $value;
			}
		}

		return $values;
	}//end ownStringValues()

	/**
	 * The excerpt without a term match: the summary, else the description truncated to 100 characters, else ''.
	 *
	 * @param array $object The rendered object data.
	 *
	 * @return string The excerpt, or an empty string.
	 */
	private static function fallbackExcerpt(array $object): string {
		// Fallback chain: summary → truncated description → empty.
		$summary = self::nonEmptyString(value: ($object['summary'] ?? null));
		if ($summary !== null) {
			return $summary;
		}

		$description = (self::nonEmptyString(value: ($object['description'] ?? null)) ?? '');
		if (mb_strlen($description) > 100) {
			return mb_substr($description, 0, 100) . '…';
		}

		return $description;
	}//end fallbackExcerpt()

	/**
	 * Cut a ±context window around the first case-insensitive match of the
	 * term, ellipsising the edges.
	 *
	 * @param string $value The full field value.
	 * @param string $term  The (non-empty) search term.
	 *
	 * @return string|null The ellipsised fragment with the matched substring
	 *                     verbatim, or null when the value does not contain the term.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private static function excerptAround(string $value, string $term): ?string {
		$position = mb_stripos($value, $term);
		if ($position === false) {
			return null;
		}

		$range = [
			max(0, ($position - self::EXCERPT_CONTEXT)),
			min(mb_strlen($value), ($position + mb_strlen($term) + self::EXCERPT_CONTEXT)),
		];

		return self::ellipsised(value: $value, range: $range);
	}//end excerptAround()

	/**
	 * The part of a value inside a range, with an ellipsis on each side the value goes on past.
	 *
	 * @param string             $value The value.
	 * @param array{0: int, 1: int} $range The start and end, in characters.
	 *
	 * @return string
	 */
	private static function ellipsised(string $value, array $range): string {
		[$start, $end] = $range;
		$fragment = mb_substr($value, $start, ($end - $start));
		if ($start > 0) {
			$fragment = '…' . $fragment;
		}

		if ($end < mb_strlen($value)) {
			$fragment .= '…';
		}

		return $fragment;
	}//end ellipsised()
	/**
	 * Whether a key is one of the object's own properties: not `@self`
	 * metadata and not an `_`-prefixed key the pipeline attached.
	 *
	 * @param string $key The property name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function isOwnKey(string $key): bool {
		return $key !== '@self' && str_starts_with($key, '_') === false;
	}//end isOwnKey()

	/**
	 * A value when it is a non-empty string, else null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function nonEmptyString(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end nonEmptyString()
}//end class
