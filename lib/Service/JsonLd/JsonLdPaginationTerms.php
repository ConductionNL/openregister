<?php

/**
 * OpenRegister JSON-LD pagination terms
 *
 * Adds the pagination metadata of an `index()` result to a JSON-LD collection
 * document under `or:` terms, and the `or:next` link when a page follows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\JsonLd
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\JsonLd;

/**
 * The pagination terms of a JSON-LD collection document.
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
final class JsonLdPaginationTerms {

	/**
	 * Pagination keys of an `index()` result and the `or:` term each is
	 * emitted under, in emission order.
	 *
	 * @var array<string, string>
	 */
	private const PAGINATION_TERMS = [
		'total' => 'or:total',
		'page' => 'or:page',
		'pages' => 'or:pages',
		'limit' => 'or:limit',
	];

	/**
	 * Add the pagination metadata under or: terms and the next link (keeps the document valid JSON-LD).
	 *
	 * @param array<string, mixed> $document        The collection document so far.
	 * @param array<string, mixed> $paginatedResult The `index()` result (results/total/page/...).
	 *
	 * @return array<string, mixed> The document with its pagination terms.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public function applyTo(array $document, array $paginatedResult): array {
		foreach (self::PAGINATION_TERMS as $key => $term) {
			if (array_key_exists($key, $paginatedResult) === true) {
				$document[$term] = $paginatedResult[$key];
			}
		}

		$next = $this->buildNextLink(paginatedResult: $paginatedResult);
		if ($next !== null) {
			$document['or:next'] = $next;
		}

		return $document;
	}//end applyTo()

	/**
	 * Build the `or:next` page URL from a paginated result, when there is a
	 * next page.
	 *
	 * @param array<string, mixed> $paginatedResult The paginated result.
	 *
	 * @return string|null The next-page URL, or null when on the last page.
	 */
	private function buildNextLink(array $paginatedResult): ?string {
		// Honour a server-provided next link if present.
		if (isset($paginatedResult['next']) === true && is_string($paginatedResult['next']) === true) {
			return $paginatedResult['next'];
		}

		$page = ($paginatedResult['page'] ?? null);
		$pages = ($paginatedResult['pages'] ?? null);
		if ($this->hasNextPage(page: $page, pages: $pages) === false) {
			return null;
		}

		// Derive next-page URL from the current request URI when available.
		return $this->nextPageUrl(current: ($paginatedResult['@self']['self'] ?? null), page: $page);
	}//end buildNextLink()

	/**
	 * Whether integer pagination values say there is a page after this one.
	 *
	 * @param mixed $page  The current page.
	 * @param mixed $pages The page count.
	 *
	 * @return bool True when both are integers and the page is before the last.
	 */
	private function hasNextPage(mixed $page, mixed $pages): bool {
		return is_int($page) === true && is_int($pages) === true && $page < $pages;
	}//end hasNextPage()

	/**
	 * Append `_page={page + 1}` to the current request URI.
	 *
	 * @param mixed $current The current request URI, if known.
	 * @param int   $page    The current page.
	 *
	 * @return string|null The next-page URL, or null without a current URI.
	 */
	private function nextPageUrl(mixed $current, int $page): ?string {
		if (is_string($current) === false || $current === '') {
			return null;
		}

		$separator = '?';
		if (str_contains($current, '?') === true) {
			$separator = '&';
		}

		return $current . $separator . '_page=' . ($page + 1);
	}//end nextPageUrl()
}//end class
