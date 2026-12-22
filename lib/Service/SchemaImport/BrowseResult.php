<?php

/**
 * OpenRegister Schema Import — BrowseResult value object.
 *
 * One page of browse candidates with the provider's current upstream version.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

/**
 * One page of candidates. Each candidate carries `id`, `label`, `description`
 * and, where the provider has them, `path`, `propertyCount`, `parent` and `versions`.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class BrowseResult {
	/**
	 * Constructor.
	 *
	 * @param array<int, array<string, mixed>> $items           The candidates on this page.
	 * @param UpstreamVersion                  $upstreamVersion The provider's current upstream version.
	 * @param BrowseQuery                      $query           The query that produced this page.
	 * @param bool                             $hasMore         Whether a next page exists.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) A value-object field carried as data, not a behaviour switch.
	 */
	public function __construct(
		public readonly array $items,
		public readonly UpstreamVersion $upstreamVersion,
		public readonly BrowseQuery $query,
		public readonly bool $hasMore = false,
	) {
	}//end __construct()

	/**
	 * Page an in-memory candidate list by the query.
	 *
	 * @param array<int, array<string, mixed>> $candidates      Every candidate that matched, in order.
	 * @param BrowseQuery                      $query           The query.
	 * @param UpstreamVersion                  $upstreamVersion The provider's current upstream version.
	 *
	 * @return self The page the query asks for.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public static function page(array $candidates, BrowseQuery $query, UpstreamVersion $upstreamVersion): self {
		$list = array_values($candidates);
		return new self(
			items: array_slice($list, $query->offset(), BrowseQuery::PER_PAGE),
			upstreamVersion: $upstreamVersion,
			query: $query,
			hasMore: count($list) > ($query->offset() + BrowseQuery::PER_PAGE)
		);
	}//end page()

	/**
	 * The page as the browse endpoint answers it.
	 *
	 * @return array<string, mixed> items, upstreamVersion, q, path, page and hasMore.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
	 */
	public function toArray(): array {
		return [
			'items' => $this->items,
			'upstreamVersion' => $this->upstreamVersion->toArray(),
			'q' => $this->query->query,
			'path' => $this->query->path,
			'page' => $this->query->page,
			'hasMore' => $this->hasMore,
		];
	}//end toArray()
}//end class
