<?php

/**
 * Object search on ObjectService
 *
 * Search, count, facets and snippets, moved out of ObjectService unchanged.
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

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Search\ContentSnippetFinder;
use OCA\OpenRegister\Service\Search\SearchSnippetAttacher;
use OCA\OpenRegister\Service\Search\SnippetBuilder;
use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Service\Object\AccessFlags;
use OCP\AppFramework\Db\DoesNotExistException as OcpDoesNotExistException;

/**
 * Object search on ObjectService.
 */
trait ObjectServiceSearch
{

    /**
     * Search objects using clean query structure
     *
     * This method provides a cleaner search interface that uses the searchObjects
     * method from MagicMapper with proper query structure. It automatically
     * handles metadata filters, object field searches, and search options.
     *
     * **Numeric-ID contract (runtime-schema-api):** `@self.register` and
     * `@self.schema` MUST be numeric IDs (int). Passing a slug string here
     * is the documented foot-gun the OpenBuild smoke test surfaced — it
     * silently returns zero results instead of resolving the slug.
     * Slug-aware callers MUST use {@see self::searchObjectsBySlug()},
     * which resolves the slugs via the mappers and then delegates here on
     * the fast path. Keeping this method strict means the next misuse
     * fails loudly at the call site rather than silently returning empty.
     *
     * @param array       $query         The search query array containing filters and options
     *                                   - @self: Metadata filters (register, schema, uuid,
     *                                   etc.) - Direct keys: Object field filters for JSON
     *                                   data - _limit: Maximum results to return - _offset:
     *                                   Results to skip (pagination) - _order: Sorting
     *                                   criteria - _search: Full-text search term -
     *                                   _includeDeleted: Include soft-deleted objects -
     *                                   _ids: Array of
     *                                   IDs/UUIDs to filter by - _count: Return count instead
     *                                   of objects (boolean)
     * @param bool          $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool          $_multitenancy Whether to apply multitenancy filtering (default: true)
     * @param SearchOptions $options       The id and uses selection, the view ids, and whether the
     *                                     view filter is this caller's ONLY bound. A caller that
     *                                     switches `$_rbac` and `$_multitenancy` off because it
     *                                     carries its own authorization (a published access link
     *                                     naming one view) MUST set `viewScopeRequired`: it makes an
     *                                     unresolvable or non-narrowing view throw instead of
     *                                     silently yielding an unbounded search.
     *
     * @psalm-param array<string, mixed> $query
     *
     * @phpstan-param array<string, mixed> $query
     *
     * @return \OCA\OpenRegister\Db\ObjectEntity[]|int
     *
     * @throws \OCP\DB\Exception If a database error occurs
     * @throws \Exception If `viewScopeRequired` is set and the view cannot be applied
     *
     * @psalm-return int<0, max>|list<\OCA\OpenRegister\Db\ObjectEntity>
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors the `_rbac` / `_multitenancy` convention
     *
     * @spec exclude One-line delegation to QueryHandler::searchObjects(); search behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function searchObjects(
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true,
        SearchOptions $options=new SearchOptions()
    ): array|int {
        // ARCHITECTURAL DELEGATION: Delegate to QueryHandler for all search operations.
        return $this->search->queryHandler->searchObjects(
            query: $query,
            _rbac: $_rbac,
            _multitenancy: $_multitenancy,
            options: $options
        );
    }//end searchObjects()

    /**
     * Search objects by register and schema slugs
     *
     * Slug-aware bridge to {@see self::searchObjects()}. Resolves both slugs
     * to numeric IDs via the mappers (scoped to the active organisation by
     * the mappers' standard multi-tenancy filter) and delegates to the
     * numeric-ID search path.
     *
     * This helper exists to close the OpenBuild smoke-test foot-gun where
     * callers passed slugs in `@self.register` / `@self.schema` and got
     * zero results back. The strict numeric-ID contract on `searchObjects`
     * means any future misuse fails loudly at the call site; slug-aware
     * callers (the controller layer, OpenCatalogi, softwarecatalog) get a
     * one-method-call upgrade path.
     *
     * Multi-tenancy: the objects are scoped by the same `_multitenancy`
     * flag every other lookup uses. The register slug is looked up in the
     * caller's organisation first, and only when that organisation has no
     * register with the slug, across organisations: an app's register is
     * configuration stamped with the organisation that imported it (the
     * Default Organisation on a fresh install), and slugs are unique per
     * organisation, so the caller's own register always wins over an older
     * foreign one with the same slug.
     *
     * @param RegisterSchemaSlugs $target        The register and schema slugs. The schema may also
     *                                           be the numeric id or UUID of a schema the register
     *                                           carries (dossiq#1361).
     * @param array               $filters       Additional filters merged into the @self block.
     *                                           Direct keys like 'status' are merged at the top
     *                                           level.
     * @param bool                $_rbac         Whether to apply RBAC checks (default: true).
     * @param bool                $_multitenancy Whether to apply multi-tenancy filter (default: true).
     *
     * @psalm-param array<string, mixed> $filters
     *
     * @phpstan-param array<string, mixed> $filters
     *
     * @return \OCA\OpenRegister\Db\ObjectEntity[]|int Same shape as searchObjects.
     *
     * @throws OcpDoesNotExistException If either slug fails to resolve. The exception
     *                                  message identifies which slug (register vs
     *                                  schema) failed.
     * @throws \OCP\DB\Exception        If a database error occurs.
     *
     * @psalm-return int<0, max>|list<\OCA\OpenRegister\Db\ObjectEntity>
     *
     * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Flags mirror searchObjects() upstream.
     *
     * @spec exclude Slug-resolution bridge delegating to searchObjects(); search behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function searchObjectsBySlug(
        RegisterSchemaSlugs $target,
        array $filters=[],
        bool $_rbac=true,
        bool $_multitenancy=true
    ): array|int {
        $access   = new AccessFlags(rbac: $_rbac, multitenancy: $_multitenancy);
        $register = $this->registerForSlugSearch(slug: (string) $target->register, access: $access);
        $schema   = $this->schemaWithinRegister(slug: (string) $target->schema, register: $register);

        // Merge resolved numeric IDs into the @self block of the filters.
        // Direct keys (status, etc.) stay at the top level so they hit the
        // object JSON filter path, not the metadata filter path.
        $resolved         = ['register' => $register->getId(), 'schema' => $schema->getId()];
        $filters['@self'] = array_merge(($filters['@self'] ?? []), $resolved);

        // Delegate to the numeric-ID searchObjects on the documented fast path.
        return $this->searchObjects(query: $filters, _rbac: $_rbac, _multitenancy: $_multitenancy);
    }//end searchObjectsBySlug()

    /**
     * Whether a schema identifier is a numeric id or a UUID rather than a slug.
     *
     * @param string $identifier The identifier.
     *
     * @return bool
     *
     * @spec openspec/specs/zoeken-filteren/spec.md
     */
    private function isSchemaIdOrUuid(string $identifier): bool
    {
        if (ctype_digit($identifier) === true) {
            return true;
        }

        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $identifier) === 1;
    }//end isSchemaIdOrUuid()

    /**
     * Count objects using clean query structure
     *
     * This method provides an optimized count interface that mirrors the searchObjects
     * functionality but returns only the count of matching objects. It uses the new
     * countSearchObjects method which is optimized for counting operations.
     *
     * @param array<string, mixed> $query         The search query array containing filters and options
     *                                            - @self: Metadata filters (register, schema, uuid,
     *                                            etc.) - Direct keys: Object field filters for JSON
     *                                            data - _includeDeleted: Include soft-deleted objects
     *                                            - _search: Full-text search term
     * @param bool                 $_rbac         Whether to apply RBAC checks (default: true)
     * @param bool                 $_multitenancy Whether to apply multitenancy filtering (default: true)
     * @param ObjectSelection      $selection     The object ids and the uses filter the count is restricted to
     *
     * @psalm-param   array<string, mixed> $query
     * @phpstan-param array<string, mixed> $query
     *
     * @return int The number of objects matching the criteria
     *
     * @psalm-return   int
     * @phpstan-return int
     *
     * @throws \OCP\DB\Exception If a database error occurs
     *
     * @spec exclude Resolves org context then delegates to ObjectMapper::countSearchObjects(); count behavior owned by zoeken-filteren.
     */
    #[\Override]
    public function countSearchObjects(
        array $query=[],
        bool $_rbac=true,
        bool $_multitenancy=true,
        ObjectSelection $selection=new ObjectSelection()
    ): int {
        return $this->search->queryHandler->countSearchObjects(
            query: $query,
            _rbac: $_rbac,
            _multitenancy: $_multitenancy,
            selection: $selection
        );
    }//end countSearchObjects()

    /**
     * Get facetable fields for discovery (ULTRA-OPTIMIZED)
     *
     * CRITICAL PERFORMANCE OPTIMIZATION**: This method now uses pre-computed facet
     * configurations stored directly in schema entities instead of runtime analysis.
     * This eliminates the ~15ms overhead for _facetable=true requests.
     *
     * Benefits:
     * - ~15ms eliminated per request (from ~15ms to <1ms)
     * - Consistent facet configurations across requests
     * - No runtime schema analysis overhead
     * - Cached and reusable facet definitions
     *
     * @param array $baseQuery  Base query filters to apply for context
     * @param int   $sampleSize Unused parameter, kept for backward compatibility
     *
     * @psalm-param array<string, mixed> $baseQuery
     * @psalm-param int $sampleSize
     *
     * @phpstan-param array<string, mixed> $baseQuery
     * @phpstan-param int $sampleSize
     *
     * @return array[] Comprehensive facetable field information from schemas
     *
     * @throws \Exception If facetable field discovery fails
     *
     * @psalm-return array{'@self': array, object_fields: array}
     *
     * @spec exclude One-line delegation to FacetHandler::getFacetableFields(); facetable-field discovery owned by faceting-configuration.
     */
    #[\Override]
    public function getFacetableFields(array $baseQuery=[], int $sampleSize=100): array
    {
        // **ARCHITECTURAL IMPROVEMENT**: Delegate to FacetHandler.
        return $this->search->facetHandler->getFacetableFields(baseQuery: $baseQuery, _sampleSize: $sampleSize);
    }//end getFacetableFields()

    /**
     * Stamp a paginated search result's `@self` block with how the search ran.
     *
     * Keeps the source the backend reported (e.g. magic_mapper for a
     * multi-schema search) and defaults it to database only when absent.
     *
     * @param array<string, mixed> $result The backend's paginated result.
     * @param array<string, mixed> $query  The scoped query that ran.
     * @param array{rbac: bool, multi: bool, deleted: bool} $flags The RBAC, multitenancy and deleted switches.
     *
     * @return array<string, mixed> The result with its `@self` block filled in.
     */
    private function describeSearchResult(array $result, array $query, array $flags): array
    {
        $result['@self']['source']  = $result['@self']['source'] ?? 'database';
        $result['@self']['query']   = $query;
        $result['@self']['rbac']    = $flags['rbac'];
        $result['@self']['multi']   = $flags['multi'];
        $result['@self']['deleted'] = $flags['deleted'];

        return $result;
    }//end describeSearchResult()

    /**
     * Add `@self.snippet` to each row when the query asks `_snippet=true`
     * (search-dutch-language-quality REQ-SDL-002); otherwise the result is returned untouched.
     *
     * @param array<string, mixed> $result The paginated search result.
     * @param array<string, mixed> $query  The scoped search query.
     *
     * @return array<string, mixed>
     *
     * @SuppressWarnings(PHPMD.StaticAccess) SearchSnippetAttacher::asked() reads the query only.
     */
    private function attachSearchSnippets(array $result, array $query): array
    {
        if (SearchSnippetAttacher::asked(query: $query) === false) {
            return $result;
        }

        return (new SearchSnippetAttacher(
            schemas: $this->schemaMapper,
            snippets: $this->snippetBuilder(),
            content: $this->contentSnippetFinder()
        ))->attach(result: $result, query: $query);
    }//end attachSearchSnippets()

    /**
     * The finder that quotes a content hit from a clean, published anonymised copy; null when it cannot be built.
     *
     * Null means content hits get no snippet (fail closed), property hits are unaffected.
     *
     * @return ContentSnippetFinder|null The finder, or null.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
     */
    private function contentSnippetFinder(): ?ContentSnippetFinder
    {
        try {
            $finder = $this->container->get(ContentSnippetFinder::class);
        } catch (\Throwable $e) {
            $this->logSnippetsUnavailable(error: $e);
            return null;
        }

        if ($finder instanceof ContentSnippetFinder) {
            return $finder;
        }

        return null;
    }//end contentSnippetFinder()

    /**
     * Log at debug level that content snippets are off because their finder could not be built.
     *
     * @param \Throwable $error Why the container could not build the finder.
     *
     * @return void
     *
     * @spec exclude Refactoring: split out of contentSnippetFinder() for unit size, no behaviour change.
     */
    private function logSnippetsUnavailable(\Throwable $error): void
    {
        $this->logger->debug(
            message: '[ObjectService] Content snippets unavailable',
            context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
        );
    }//end logSnippetsUnavailable()

    /**
     * The passage builder, with PostgreSQL's stemmed marking when the container provides it.
     *
     * @return SnippetBuilder The builder; a substring-only one when the container has none.
     *
     * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
     */
    private function snippetBuilder(): SnippetBuilder
    {
        try {
            $builder = $this->container->get(SnippetBuilder::class);
        } catch (\Throwable $e) {
            $builder = null;
        }

        if ($builder instanceof SnippetBuilder) {
            return $builder;
        }

        return new SnippetBuilder();
    }//end snippetBuilder()
}//end trait
