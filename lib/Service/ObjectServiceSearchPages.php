<?php

/**
 * Paginated search on ObjectService
 *
 * Paginated and faceted search helpers, moved out of ObjectService unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Structural move of existing methods, no functional requirement.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Search\SearchSnippetAttacher;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Paginated search on ObjectService.
 */
trait ObjectServiceSearchPages
{

    /**
     * Get facets for objects matching the given criteria
     *
     * This method provides comprehensive faceting capabilities for object data,
     * supporting both metadata facets (like register, schema, dates) and object
     * field facets (like status, category, priority). It uses the new facet
     * handlers for optimal performance and consistency.
     *
     * @param array $query The search query array containing filters and options
     *                     - @self: Metadata filters (register, schema, uuid, etc.)
     *                     - Direct keys: Object field filters for JSON data
     *                     - _search: Full-text search term
     *                     - _facets: Facet configuration (required)
     *
     * @psalm-param array<string, mixed> $query
     *
     * @phpstan-param array<string, mixed> $query
     *
     * @return array The facets for objects matching the criteria
     *
     * @throws \OCP\DB\Exception If a database error occurs
     *
     * @psalm-return array<string, mixed>
     *
     * @spec exclude One-line delegation to FacetHandler::getFacetsForObjects(); faceting owned by faceting-configuration.
     */
    #[\Override]
    public function getFacetsForObjects(array $query=[]): array
    {
        // **ARCHITECTURAL IMPROVEMENT**: Delegate to FacetHandler.
        // This provides clean separation of concerns and centralized faceting logic.
        return $this->search->facetHandler->getFacetsForObjects($query);
    }//end getFacetsForObjects()

    /**
     * Search objects with pagination and comprehensive faceting support
     *
     * **SEARCH ENGINE**: This method searches the database (magic tables).
     *
     * **PERFORMANCE OPTIMIZATION**: This method intelligently determines which operations
     * are needed based on the query parameters and only executes the required operations.
     * For simple requests without faceting, it skips facet calculations entirely.
     *
     * This method provides a complete search interface with pagination, faceting,
     * and optional facetable field discovery. It supports all the features of the
     * searchObjects method while adding pagination and URL generation for navigation.
     *
     * **Performance Note**: For requests with facets + facetable discovery,
     * consider using `searchObjectsPaginatedAsync()` which runs operations concurrently.
     * For simple requests, this optimized version provides sub-500ms performance.
     *
     * ### Supported Query Parameters
     *
     * **Pagination:**
     * - `_limit`: Maximum results per page (default: 20)
     * - `_offset`: Number of results to skip
     * - `_page`: Page number (alternative to offset)
     *
     * **Search and Filtering:**
     * - `@self`: Metadata filters (register, schema, uuid, etc.)
     * - Direct keys: Object field filters for JSON data
     * - `_search`: Full-text search term
     * - `_includeDeleted`: Include soft-deleted objects
     * - `_ids`: Array of IDs/UUIDs to filter by
     *
     * **Faceting:**
     * - `_facets`: Facet configuration for aggregations (~10ms performance impact)
     * - `_facetable`: Include facetable field discovery (~15ms performance impact)
     *
     * **Rendering:**
     * - `_extend`: Properties to extend
     * - `_fields`: Fields to include
     * - `_filter/_unset`: Fields to exclude
     *
     * ### Facet Types
     *
     * - **terms**: Categorical data with enumerated values and counts
     * - **date_histogram**: Time-based data with configurable intervals (day, week, month, year)
     * - **range**: Numeric data with custom range buckets
     *
     * ### Disjunctive Faceting
     *
     * Facets use disjunctive logic, meaning each facet shows counts as if its own
     * filter were not applied. This prevents facet options from disappearing when
     * selected, providing a better user experience.
     *
     * ### Performance Impact
     *
     * - Simple queries (no facets): Target <500ms response time
     * - With `_facets`: Adds ~10ms to response time
     * - With `_facetable=true`: Adds ~15ms to response time
     * - Combined: Adds ~25ms total
     *
     * Use faceting and discovery strategically for optimal performance.
     *
     * @param array       $query         The search query array containing filters and options
     *                                   - @self: Metadata filters (register, schema, uuid,
     *                                   etc.) - Direct keys: Object field filters for JSON
     *                                   data - _limit: Maximum results to return - _offset:
     *                                   Results to skip (pagination) - _page: Page number
     *                                   (alternative to offset) - _order: Sorting criteria -
     *                                   _search: Full-text search term - _includeDeleted:
     *                                   Include soft-deleted objects - _ids: Array of IDs/UUIDs to
     *                                   filter by - _facets: Facet configuration for
     *                                   aggregations - _facetable: Include facetable field
     *                                   discovery (true/false) - _extend: Properties to
     *                                   extend - _fields: Fields to include - _filter/_unset:
     *                                   Fields to exclude - _queries: Specific fields for
     *                                   legacy facets - _content_search: opt-in bool
     *                                   (default false) to widen `_search` matches to
     *                                   attached-file/object chunk body text via
     *                                   `ChunkMapper::searchByKeyword()`; absent/false is
     *                                   byte-identical to pre-change behaviour (see
     *                                   openspec/specs/zoeken-filteren/spec.md)
     * @param bool          $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool          $_multitenancy Whether to apply multitenancy filtering (default: true)
     * @param SearchOptions $options       The id and uses selection, the view ids whose filters
     *                                     apply (refused when `viewScopeRequired` is set and no view
     *                                     narrows the query) and the deleted flag echoed as
     *                                     `@self.deleted`
     *
     * @psalm-param   array<string, mixed> $query
     * @phpstan-param array<string, mixed> $query
     *
     * @return array<string, mixed> Array containing:
     *                              - results: Array of rendered ObjectEntity objects
     *                              - total: Total number of matching objects
     *                              - page: Current page number
     *                              - pages: Total number of pages
     *                              - limit: Items per page
     *                              - offset: Current offset
     *                              - facets: Comprehensive facet data with counts and metadata (if _facets provided)
     *                              - facetable: Facetable field discovery (if _facetable=true)
     *                              - next: URL for next page (if available)
     *                              - prev: URL for previous page (if available)
     *
     * @psalm-return   array<string, mixed>
     * @phpstan-return array<string, mixed>
     *
     * @throws \OCP\DB\Exception If a database error occurs
     * @throws \Exception If the search fails and cannot be recovered
     *
     * @spec exclude Facade routing the unified paginated/faceted search to the query + facet handlers;
     *   behavior owned by zoeken-filteren / faceting-configuration.
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SearchSnippetAttacher is a stateless helper over its arguments; there is nothing to inject.
     */
    #[\Override]
    public function searchObjectsPaginated(
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true,
        SearchOptions $options=new SearchOptions()
    ): array {
        // Object-source delegation: a schema served from an external source
        // (x-openregister-object-source) lists live from its provider, never the
        // search index or magic table. Returns the standard paginated shape.
        return $this->paginateObjectSource(query: $query, _rbac: $_rbac)
            ?? $this->searchPaginatedScoped(query: $query, rbac: $_rbac, multitenancy: $_multitenancy, options: $options);
    }//end searchObjectsPaginated()

    /**
     * Scope a paginated search, run it on the database and record it in the search trail.
     *
     * @param array<string, mixed> $query        The search query, before scoping.
     * @param bool                 $rbac         Whether RBAC applies.
     * @param bool                 $multitenancy Whether multitenancy applies.
     * @param SearchOptions        $options      The search options.
     *
     * @return array<string, mixed> The paginated result.
     *
     * @throws \OCP\DB\Exception If a database error occurs
     *
     * @spec exclude Refactoring: split out of searchObjectsPaginated() for unit size, no behaviour change.
     */
    private function searchPaginatedScoped(array $query, bool $rbac, bool $multitenancy, SearchOptions $options): array
    {
        // Capture the start time so the search trail can record the real
        // response time regardless of which backend (index/database) runs.
        $searchStartTime = microtime(true);

        $query  = $this->scopeSearchQuery(query: $query, options: $options);
        $result = $this->attachSearchSnippets(
            result: $this->extendSearchResult(
                result: $this->databaseSearchResult(query: $query, rbac: $rbac, multitenancy: $multitenancy, options: $options),
                query: $query
            ),
            query: $query
        );

        $this->recordSearch(search: [$query, $result], startTime: $searchStartTime);

        return $result;
    }//end searchPaginatedScoped()

    /**
     * Run a scoped paginated search on the database and stamp how it ran.
     *
     * @param array<string, mixed> $query        The scoped query.
     * @param bool                 $rbac         Whether RBAC applies.
     * @param bool                 $multitenancy Whether multitenancy applies.
     * @param SearchOptions        $options      The search options.
     *
     * @return array<string, mixed> The backend's result with its `@self` block filled in.
     *
     * @throws \OCP\DB\Exception If a database error occurs
     *
     * @spec exclude Refactoring: split out of searchObjectsPaginated() for unit size, no behaviour change.
     */
    private function databaseSearchResult(array $query, bool $rbac, bool $multitenancy, SearchOptions $options): array
    {
        $result = $this->search->queryHandler->searchObjectsPaginatedDatabase(
            query: $query,
            _rbac: $rbac,
            _multitenancy: $this->searchMultitenancy(multitenancy: $multitenancy),
            selection: $options->selection
        );

        return $this->describeSearchResult(
            result: $result,
            query: $query,
            flags: ['rbac' => $rbac, 'multi' => $multitenancy, 'deleted' => $options->deleted]
        );
    }//end databaseSearchResult()

    /**
     * Scope a paginated search query to the service context, apply views and drop `_source`.
     *
     * @param array<string, mixed> $query   The search query.
     * @param SearchOptions        $options The view ids whose filters apply, and whether they must.
     *
     * @return array<string, mixed> The query the database search runs with.
     *
     * @throws \Exception When `viewScopeRequired` is set and no view can scope the query.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function scopeSearchQuery(array $query, SearchOptions $options): array
    {
        $query = $this->scopeQueryToContext(query: $query);

        if (empty($options->views) === false) {
            $query = $this->search->searchQueryHandler->applyViewsToQuery(
                query: $query,
                viewIds: $options->views,
                _viewScopeRequired: $options->viewScopeRequired
            );
        } else if ($options->viewScopeRequired === true) {
            throw new Exception('Refusing a view-scoped search without a view to scope it by.');
        }

        // Strip deprecated _source parameter (silently ignore for backward compatibility).
        unset($query['_source']);

        return $query;
    }//end scopeSearchQuery()

    /**
     * Read one page of the current source-backed schema through its provider,
     * after the schema-level read authorization check.
     *
     * Read-access parity (no enumeration oracle): the check runs BEFORE the
     * provider, and therefore the external database, is consulted. A denied
     * user receives the same NotAuthorizedException a native schema raises,
     * whether or not any matching external rows exist.
     *
     * @param array $query The search query (filters/limit/offset).
     * @param bool  $_rbac Whether to enforce RBAC checks.
     *
     * @return array The paginated result.
     *
     * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the acting user lacks read access to the schema.
     *
     * @spec openspec/specs/dbal-virtual-registers/spec.md
     */
    private function readPermittedObjectSourcePage(array $query, bool $_rbac): array
    {
        $schema = $this->currentSchema;
        $this->permissionHandler->checkPermission(schema: $schema, action: 'read', _rbac: $_rbac);

        $page = $this->readObjectSourcePage(schema: $schema, query: $query);

        // An explicit `_extend` is honoured on a sourced list as on a native one:
        // the rows go through the same render pass, which resolves a `$ref` to
        // another sourced schema through that schema's provider. Without it the
        // list answered the raw keys while a single read answered the objects.
        $extend = ($query['_extend'] ?? []);
        if (empty($extend) === false) {
            $selection       = RenderSelection::fromQuery(query: [], extend: $extend);
            $page['results'] = $this->read->renderHandler->renderRows(entities: $page['results'], selection: $selection, _rbac: $_rbac);
        }

        return $page;
    }//end readPermittedObjectSourcePage()
}//end trait
