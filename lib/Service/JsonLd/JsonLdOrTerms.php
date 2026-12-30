<?php

/**
 * OpenRegister JSON-LD `or:` terms
 *
 * How OpenRegister's own data lands in the `or:` vocabulary of a JSON-LD
 * document: data properties with `@self` dropped and other `@`-keys escaped
 * under `or:raw#`, the `@self` envelope lifted into `or:` terms, and the
 * pagination of a collection as `or:` terms with the next-page link.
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
 * The `or:` terms of a JSON-LD document: escaped data keys, lifted `@self` metadata and pagination.
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */
final class JsonLdOrTerms {

	/**
	 * The escape prefix used for data keys that begin with `@` (other than the
	 * injected `@context`/`@id`/`@type`), so the document stays valid JSON-LD.
	 *
	 * @var string
	 */
	public const RAW_PREFIX = 'or:raw#';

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
	 * The data properties of a rendered object: `@self` dropped (it is lifted
	 * to `or:` terms) and other `@`-keys escaped under the raw prefix.
	 *
	 * @param array<string, mixed> $renderedObject The rendered object.
	 *
	 * @return array<int|string, mixed> The properties to copy onto the node, in order.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public function data(array $renderedObject): array {
		$properties = [];
		foreach ($renderedObject as $key => $value) {
			if ($key === '@self') {
				// Replaced by the lifted or: terms; never emitted.
				continue;
			}

			if ($this->isReservedKey(key: $key) === true) {
				$properties[self::RAW_PREFIX . ltrim((string)$key, '@')] = $value;
				continue;
			}

			$properties[$key] = $value;
		}

		return $properties;
	}//end data()

	/**
	 * Lift the `@self` envelope into `or:`-prefixed JSON-LD terms. The `uri`
	 * key is excluded (it is the document node's `@id`); null/empty values are skipped.
	 *
	 * @param array<string, mixed> $self The `@self` envelope.
	 *
	 * @return array<string, mixed> The lifted `or:` terms.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public function lifted(array $self): array {
		$lifted = [];
		foreach ($self as $key => $value) {
			// The uri is the document's @id, not duplicated; empty values are skipped.
			if ($key === 'uri' || $this->isEmptyMetadata(value: $value) === true) {
				continue;
			}

			$lifted['or:' . $key] = $value;
		}

		return $lifted;
	}//end lifted()

	/**
	 * Whether a `@self` value is empty (null, empty string or empty array).
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True when the value is left off the node.
	 */
	private function isEmptyMetadata(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmptyMetadata()

	/**
	 * Whether a data key is a reserved JSON-LD keyword that must be escaped to
	 * avoid colliding with the injected keywords.
	 *
	 * @param int|string $key The data key.
	 *
	 * @return bool True when the key must be escaped.
	 */
	private function isReservedKey(int|string $key): bool {
		return is_string($key) === true && str_starts_with($key, '@') === true;
	}//end isReservedKey()

	/**
	 * The pagination terms of a paginated result, in emission order, with `or:next` last when there is a next page.
	 *
	 * @param array<string, mixed> $paginatedResult The `index()` result.
	 *
	 * @return array<string, mixed> The `or:` terms the result carries.
	 *
	 * @spec openspec/specs/json-ld-output/spec.md
	 */
	public function pagination(array $paginatedResult): array {
		$terms = [];
		foreach (self::PAGINATION_TERMS as $key => $term) {
			if (array_key_exists($key, $paginatedResult) === true) {
				$terms[$term] = $paginatedResult[$key];
			}
		}

		$next = $this->nextLink(paginatedResult: $paginatedResult);
		if ($next !== null) {
			$terms['or:next'] = $next;
		}

		return $terms;
	}//end pagination()

	/**
	 * The `or:next` page URL of a paginated result, when there is a next page.
	 *
	 * @param array<string, mixed> $paginatedResult The paginated result.
	 *
	 * @return string|null The next-page URL, or null when on the last page.
	 */
	private function nextLink(array $paginatedResult): ?string {
		// Honour a server-provided next link if present.
		if (isset($paginatedResult['next']) === true && is_string($paginatedResult['next']) === true) {
			return $paginatedResult['next'];
		}

		$page  = ($paginatedResult['page'] ?? null);
		$pages = ($paginatedResult['pages'] ?? null);
		if ($this->hasNextPage(page: $page, pages: $pages) === false) {
			return null;
		}

		// Derive next-page URL from the current request URI when available.
		return $this->nextPageUrl(current: ($paginatedResult['@self']['self'] ?? null), page: $page);
	}//end nextLink()

	/**
	 * Whether integer pagination values say there is a page after this one.
	 *
	 * @param mixed $page  The current page.
	 * @param mixed $pages The page count.
	 *
	 * @return bool True when both are integers and the page is before the last.
	 *
	 * @psalm-assert-if-true int $page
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
