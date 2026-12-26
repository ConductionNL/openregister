<?php

/**
 * SearchableSchemaIds — which schemas an objects search may reach.
 *
 * The searchable allow-list, the schemas opted out of search (cached per request) and the id a
 * schema reference (id or slug) names, each read from the schema catalog. A failed read logs and
 * answers empty, so a broken catalog never fails a search.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;

/**
 * The searchable and opted-out schema ids of an objects search.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
final class SearchableSchemaIds {
	/**
	 * Request-scoped cache of schema IDs flagged `searchable = false`.
	 *
	 * Null means not yet resolved this request.
	 *
	 * @var int[]|null
	 */
	private ?array $nonSearchableIds = null;

	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaCatalogInterface $catalog The schema catalog.
	 * @param ObjectsProviderOutput          $output  The provider's logger and l10n.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function __construct(
		private readonly RegisterSchemaCatalogInterface $catalog,
		private readonly ObjectsProviderOutput $output,
	) {
	}//end __construct()

	/**
	 * Resolve the searchable-schema allow-list.
	 *
	 * Fails soft to an empty list, which the caller answers with an empty
	 * result, and says so at ERROR level: a lookup that cannot run is a
	 * broken instance, not a search with no hits.
	 *
	 * @return int[] Schema IDs flagged `searchable = true`.
	 *
	 * @psalm-return list<int>
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function getSearchableIds(): array {
		try {
			return $this->catalog->schemas()->findSearchableIds();
		} catch (\Throwable $e) {
			$this->output->logger->error(
				'[ObjectsProvider] Failed to resolve searchable schemas, returning no results: {error}',
				['error' => $e->getMessage(), 'exception' => $e]
			);
			return [];
		}
	}//end getSearchableIds()

	/**
	 * The numeric id a schema reference names, when it names one.
	 *
	 * A filter value typed into unified search can be an id, a uuid or a slug.
	 * Only the id could ever be compared against the opt-out list, so the other
	 * two are resolved here. Null means "this reference resolves to nothing as
	 * far as this provider can tell", and the reference is then passed on
	 * unchanged so that the search path refuses it by name rather than this
	 * provider quietly returning an empty section.
	 *
	 * @param string $reference The schema id, uuid or slug from the filter.
	 *
	 * @return int|null The schema id, or null when the reference does not resolve.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function schemaIdOf(string $reference): ?int {
		$trimmed = trim($reference);
		if (ctype_digit($trimmed) === true && (int)$trimmed > 0) {
			return (int)$trimmed;
		}

		try {
			return (int)$this->catalog->schemas()->find($trimmed, _rbac: false, _multitenancy: false)->getId();
		} catch (\Throwable $e) {
			return null;
		}
	}//end schemaIdOf()

	/**
	 * Resolve the request-scoped set of non-searchable schema IDs.
	 *
	 * Cached for the lifetime of the request; fails soft (treats all
	 * schemas as searchable) if the mapper lookup errors.
	 *
	 * @return int[] Schema IDs flagged `searchable = false`.
	 *
	 * @psalm-return list<int>
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function getNonSearchableIds(): array {
		if ($this->nonSearchableIds !== null) {
			return $this->nonSearchableIds;
		}

		try {
			$this->nonSearchableIds = $this->catalog->schemas()->findNonSearchableIds();
		} catch (\Throwable $e) {
			$this->output->logger->warning(
				'[ObjectsProvider] Failed to resolve non-searchable schemas, treating all as searchable: {error}',
				['error' => $e->getMessage()]
			);
			$this->nonSearchableIds = [];
		}

		return $this->nonSearchableIds;
	}//end getNonSearchableIds()

}//end class
