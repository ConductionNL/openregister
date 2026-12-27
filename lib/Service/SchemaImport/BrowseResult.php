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
	 * Optional record keys and their defaults.
	 *
	 * @var array<string, mixed>
	 */
	private const DEFAULTS = ['hasMore' => false];

	/**
	 * The candidates on this page.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public readonly array $items;

	/**
	 * The provider's current upstream version.
	 *
	 * @var UpstreamVersion
	 */
	public readonly UpstreamVersion $upstreamVersion;

	/**
	 * The query that produced this page.
	 *
	 * @var BrowseQuery
	 */
	public readonly BrowseQuery $query;

	/**
	 * Whether a next page exists.
	 *
	 * @var bool
	 */
	public readonly bool $hasMore;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: items, upstreamVersion, query, hasMore (hasMore optional).
	 */
	public function __construct(array $record) {
		$record = $record + self::DEFAULTS;
		$this->items = $record['items'];
		$this->upstreamVersion = $record['upstreamVersion'];
		$this->query = $record['query'];
		$this->hasMore = $record['hasMore'];
	}//end __construct()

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
