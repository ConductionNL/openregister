<?php

/**
 * OpenRegister SearchPageRun
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */

namespace OCA\OpenRegister\Service\Object;

use ArrayObject;

/**
 * The state one paginated database search carries between its steps in QueryHandler.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */
final class SearchPageRun {

	/**
	 * The rbac, multitenancy, ids, uses, narrowedToNothing and activeOrgUuid of the search, with its limit, offset and page.
	 *
	 * @var array<string, mixed>
	 */
	public array $scope = [];

	/**
	 * The query the facets are computed over: the search query without paging.
	 *
	 * @var array<string, mixed>
	 */
	public array $countQuery = [];

	/**
	 * The chunk-only owners of a `_content_search`, one group per table (register, schema, uuids).
	 *
	 * They are not in the metadata arm, so the facets count them separately (#4039).
	 *
	 * @var array<int, array{register: int, schema: int, uuids: array<int, string>}>
	 */
	public array $chunkArmGroups = [];

	/**
	 * The search term as the dictionary expanded it, one group of alternatives per word (#4038).
	 *
	 * Empty when the dictionary left the term as typed; the chunk arm then searches the term itself.
	 *
	 * @var array<int, array<int, string>>
	 */
	public array $termGroups = [];

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>       $query   The search query.
	 * @param ArrayObject<string, mixed> $metrics Collects the timings of the search, keyed by step.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	public function __construct(
		public readonly array $query,
		public ArrayObject $metrics,
	) {
	}//end __construct()
}//end class
