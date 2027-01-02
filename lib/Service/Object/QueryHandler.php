<?php

/**
 * QueryHandler
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */

namespace OCA\OpenRegister\Service\Object;

use ArrayObject;
use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Contract\ObjectSelection;
use OCA\OpenRegister\Contract\SearchOptions;
use OCA\OpenRegister\Service\Search\HistoryNarrowing;
use OCA\OpenRegister\Service\Search\HistoryPredicate;
use OCA\OpenRegister\Service\Search\SearchDictionaryProvider;
use OCA\OpenRegister\Service\Search\SearchTermParser;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Search\SynonymCaps;
use OCP\AppFramework\IAppContainer;
use OCA\OpenRegister\Service\OrganisationContext;

/**
 * Handles all query and search operations for ObjectService.
 *
 * This is the LARGEST handler responsible for:
 * - find(), findSilent(), findAll(), count()
 * - searchObjects(), searchObjectsPaginated()
 * - Async and sync pagination
 * - Performance optimizations
 *
 * @category Service
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 * @version  1.0.0
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex query routing and optimization logic
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Query operations require many handler dependencies
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 * Boolean flags are part of established API pattern for RBAC/multitenancy filtering.
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)     Complex business logic requires multiple conditional paths
 * @SuppressWarnings(PHPMD.NPathComplexity)          Query operations have inherently complex execution paths
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)    Query methods handle complex operations that benefit from cohesion
 * @SuppressWarnings(PHPMD.TooManyMethods)          Each step of one paginated search is its own small private method.
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class QueryHandler implements QueryHandlerInterface {
	/**
	 * What a search answers when history left nothing to search in.
	 *
	 * @var array<string, mixed>
	 */
	private const NO_SEARCH_RESULT = [
		'results'        => [],
		'total'          => 0,
		'registers'      => [],
		'schemas'        => [],
		'ignoredFilters' => [],
		'source'         => 'database',
	];

	/**
	 * Page size a list/search request gets when it asks for none.
	 *
	 * Named rather than repeated so the number the capabilities answer
	 * publishes and the number this method applies are the same constant. A
	 * published limit that drifts from the enforced one is worse than no
	 * published limit: an integrator sizes their paging against it once and
	 * never checks again.
	 *
	 * @var integer
	 */
	public const DEFAULT_PAGE_SIZE = 20;

	/**
	 * Unified mapper for objects.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $objectMapper;

	/**
	 * Render handler.
	 *
	 * @var RenderObjectInterface
	 */
	private readonly RenderObjectInterface $renderHandler;

	/**
	 * App container.
	 *
	 * @var IAppContainer
	 */
	private readonly IAppContainer $container;

	/**
	 * Search handler.
	 *
	 * @var SearchQueryHandler
	 */
	private readonly SearchQueryHandler $searchQueryHandler;

	/**
	 * Facet handler.
	 *
	 * @var FacetHandler
	 */
	private readonly FacetHandler $facetHandler;

	/**
	 * Performance handler.
	 *
	 * @var PerformanceOptimizationHandler
	 */
	private readonly PerformanceOptimizationHandler $performanceHandler;

	/**
	 * Opt-in `_content_search` chunk fan-out handler.
	 *
	 * @var ContentSearchHandler
	 */
	private readonly ContentSearchHandler $contentSearchHandler;

	/**
	 * Resolves a history predicate to the ids the query keeps.
	 *
	 * @var HistoryNarrowing|null
	 */
	private readonly ?HistoryNarrowing $historyNarrowing;

	/**
	 * The administered synonym and stopword dictionary.
	 *
	 * @var SearchDictionaryProvider|null
	 */
	private readonly ?SearchDictionaryProvider $dictionary;

	/**
	 * Resolves a register/schema slug or uuid on a ready-made query.
	 *
	 * @var SearchReferenceResolver|null
	 */
	private readonly ?SearchReferenceResolver $referenceResolver;

	/**
	 * Constructor.
	 *
	 * @param QueryPlatform    $platform    The object mapper, render handler and app container.
	 * @param QueryHandlers    $handlers    The search, facet, performance and content-search handlers.
	 * @param QueryRefinements $refinements The optional history narrowing, search dictionary and reference resolver; none by default.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(QueryPlatform $platform, QueryHandlers $handlers, QueryRefinements $refinements=new QueryRefinements()) {
		$this->objectMapper = $platform->objectMapper;
		$this->renderHandler = $platform->renderHandler;
		$this->container = $platform->container;
		$this->searchQueryHandler = $handlers->searchQueryHandler;
		$this->facetHandler = $handlers->facetHandler;
		$this->performanceHandler = $handlers->performanceHandler;
		$this->contentSearchHandler = $handlers->contentSearchHandler;
		$this->historyNarrowing = $refinements->historyNarrowing;
		$this->dictionary = $refinements->dictionary;
		$this->referenceResolver = $refinements->referenceResolver;
	}//end __construct()

	/**
	 * Resolve the register and schema references a ready-made query carries.
	 *
	 * `@self.register`, `@self.schema` and their `_register` / `_schema` and
	 * plural spellings arrive here as ids, uuids or slugs, because the caller
	 * built the query by hand. Downstream they meet `(int)`, and `(int)'zaken'`
	 * is `0`: the search then ran against a register that cannot exist and
	 * reported nothing found. filinq's download gate read that as "no agreement
	 * rule", dossiq's cascades read it as "nothing linked".
	 *
	 * A reference is resolved when it needs resolving and refused when it names
	 * nothing. Both are what the write path already did with the same value.
	 *
	 * @param array $query The search query.
	 *
	 * @phpstan-param array<string, mixed> $query
	 * @psalm-param   array<string, mixed> $query
	 *
	 * @return array The query with every register/schema reference resolved.
	 *
	 * @phpstan-return array<string, mixed>
	 * @psalm-return   array<string, mixed>
	 *
	 * @throws \OCA\OpenRegister\Exception\RegisterNotFoundException When a register reference names no register.
	 * @throws \OCA\OpenRegister\Exception\SchemaNotFoundException When a schema reference names no schema.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function normaliseReferences(array $query): array {
		if ($this->referenceResolver === null) {
			return $query;
		}

		return $this->referenceResolver->normaliseQuery(query: $query);
	}//end normaliseReferences()

	/**
	 * Count search objects matching the query.
	 *
	 * @param array           $query         The search query.
	 * @param bool            $_rbac         Whether to apply RBAC checks.
	 * @param bool            $_multitenancy Whether to apply multitenancy filtering.
	 * @param ObjectSelection $selection     The ids and used objects the count is restricted to.
	 *
	 * @psalm-param   array<string, mixed> $query
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @return int The count of matching objects.
	 *
	 * @psalm-return   int
	 * @phpstan-return int
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function countSearchObjects(
		array $query = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
		ObjectSelection $selection = new ObjectSelection(),
	): int {
		// Code acting for an organisation counts inside it, whatever the flag says.
		$_multitenancy = (new OrganisationContext())->multitenancy(requested: $_multitenancy);

		// References are resolved or refused first: an int-cast 0 once made dossiq persist a count that never ran.
		return $this->countInMapper(query: $this->normaliseReferences(query: $query), multitenancy: $_multitenancy, rbac: $_rbac, selection: $selection);
	}//end countSearchObjects()

	/**
	 * Count through the unified mapper's countSearchObjects, for proper magic mapper routing.
	 *
	 * @param array<string, mixed> $query        The search query, its references resolved.
	 * @param bool                 $multitenancy Whether to apply multitenancy filtering.
	 * @param bool                 $rbac         Whether to apply RBAC checks.
	 * @param ObjectSelection      $selection    The ids and used objects the count is restricted to.
	 * @return int
	 */
	private function countInMapper(array $query, bool $multitenancy, bool $rbac, ObjectSelection $selection): int {
		return $this->objectMapper->countSearchObjects(
			query: $query,
			_activeOrgUuid: $this->activeOrganisation(multitenancy: $multitenancy),
			_rbac: $rbac,
			_multitenancy: $multitenancy,
			ids: $selection->ids,
			uses: $selection->uses
		);
	}//end countInMapper()

	/**
	 * Search objects using clean query structure.
	 *
	 * @param array         $query         The search query.
	 * @param bool          $_rbac         Whether to apply RBAC checks.
	 * @param bool          $_multitenancy Whether to apply multitenancy filtering.
	 * @param SearchOptions $options       The object selection and the views that scope the search.
	 *
	 * @psalm-param array<string, mixed> $query
	 *
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @return ObjectEntity[]|int
	 *
	 * @psalm-return   int<0, max>|list<ObjectEntity>
	 * @phpstan-return array<int, ObjectEntity>|int
	 *
	 * @throws \OCP\DB\Exception If a database error occurs.
	 * @throws \Exception If the views are required and cannot be applied.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors the `_rbac` / `_multitenancy` convention
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function searchObjects(
		array $query = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
		SearchOptions $options = new SearchOptions(),
	): array|int {
		// A caller that hands a ready-made query instead of going through
		// buildSearchQuery() reaches the same int-cast further down, in
		// MagicMapper. Resolve here too, so a slug means the same thing on both
		// routes (openregister#3990).
		$query = $this->scopedByViews(query: $this->normaliseReferences(query: $query), options: $options);

		$guards = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy];
		$result = $this->mapperSearch(query: $query, guards: $guards, selection: $options->selection);
		return $this->shaped(result: $result, query: $query, guards: $guards);
	}//end searchObjects()

	/**
	 * Run a search query through the object mapper, inside the active organisation when multitenancy applies.
	 *
	 * @param array<string, mixed>                     $query     The search query, references resolved.
	 * @param array{rbac: bool, multitenancy: bool}    $guards    Whether RBAC and multitenancy apply.
	 * @param ObjectSelection                          $selection The object ids and the uses filter the search is restricted to.
	 *
	 * @return array|int The mapper's result.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function mapperSearch(array $query, array $guards, ObjectSelection $selection): array|int {
		return $this->objectMapper->searchObjects(
			query: $query,
			_activeOrgUuid: $this->activeOrganisation(multitenancy: $guards['multitenancy']),
			_rbac: $guards['rbac'],
			_multitenancy: $guards['multitenancy'],
			ids: $selection->ids,
			uses: $selection->uses
		);
	}//end mapperSearch()

	/**
	 * Shape a mapper result into the search response: rendered rows, or the count as it came.
	 *
	 * @param array|int                             $result The mapper's result.
	 * @param array<string, mixed>                  $query  The search query the result answers.
	 * @param array{rbac: bool, multitenancy: bool} $guards Whether RBAC and multitenancy applied.
	 *
	 * @return array|int The shaped result.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function shaped(array|int $result, array $query, array $guards): array|int {
		$shaper = new SearchResultShaper(renderHandler: $this->renderHandler, container: $this->container);
		return $shaper->shape(
			result: $result,
			request: new SearchRenderRequest(query: $query, rbac: $guards['rbac'], multitenancy: $guards['multitenancy'])
		);
	}//end shaped()

	/**
	 * The query with the search's views applied.
	 *
	 * @param array         $query   The search query.
	 * @param SearchOptions $options The views and whether they are required.
	 *
	 * @phpstan-param array<string, mixed> $query
	 * @psalm-param   array<string, mixed> $query
	 *
	 * @return array The query scoped by the views.
	 *
	 * @phpstan-return array<string, mixed>
	 * @psalm-return   array<string, mixed>
	 *
	 * @throws \Exception If the views are required and there is none to apply.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function scopedByViews(array $query, SearchOptions $options): array {
		if (empty($options->views) === false) {
			$required = $options->viewScopeRequired;
			return $this->searchQueryHandler->applyViewsToQuery(query: $query, viewIds: $options->views, _viewScopeRequired: $required);
		}

		if ($options->viewScopeRequired === true) {
			// A caller bounded only by a view must never run without one.
			throw new Exception('Refusing a view-scoped search without a view to scope it by.');
		}

		return $query;
	}//end scopedByViews()

	/**
	 * The active organisation a search is scoped to, or null without multitenancy.
	 *
	 * @param bool $multitenancy Whether multitenancy filtering applies.
	 *
	 * @return string|null The organisation uuid of the session context.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function activeOrganisation(bool $multitenancy): ?string {
		if ($multitenancy === false) {
			return null;
		}

		return $this->performanceHandler->getActiveOrganisationForContext();
	}//end activeOrganisation()

	/**
	 * Search objects with pagination (main entry point).
	 *
	 * Deleted objects are never included, so the answer reports `deleted` as false.
	 *
	 * @param array         $query         The search query.
	 * @param bool          $_rbac         Whether to apply RBAC checks.
	 * @param bool          $_multitenancy Whether to apply multitenancy filtering.
	 * @param SearchOptions $options       The object selection and the views that scope the search.
	 *
	 * @psalm-param   array<string, mixed> $query
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @return array Paginated search results.
	 *
	 * @psalm-return   array<string, mixed>
	 * @phpstan-return array<string, mixed>
	 *
	 * @throws \Exception If the views are required and cannot be applied.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function searchObjectsPaginated(
		array $query = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
		SearchOptions $options = new SearchOptions(),
	): array {
		$query = $this->scopedByViews(query: $query, options: $options);
		return $this->searchDatabaseEchoed(query: $query, rbac: $_rbac, multitenancy: $_multitenancy, options: $options);
	}//end searchObjectsPaginated()

	/**
	 * Search the database (the only backend; the Solr/index tier was removed), the request echoed into `@self`.
	 * The deprecated `_source` parameter is silently dropped for backward compatibility.
	 *
	 * @param array<string, mixed> $query        The search query, scoped by its views.
	 * @param bool                 $rbac         Whether to apply RBAC checks.
	 * @param bool                 $multitenancy Whether to apply multitenancy filtering.
	 * @param SearchOptions        $options      The object selection and the deleted switch of the search.
	 *
	 * @return array<string, mixed> Paginated search results.
	 */
	private function searchDatabaseEchoed(array $query, bool $rbac, bool $multitenancy, SearchOptions $options): array {
		unset($query['_source']);
		$result = $this->searchObjectsPaginatedDatabase(
			query: $query,
			_rbac: $rbac,
			_multitenancy: $multitenancy,
			selection: $options->selection
		);
		$echo = ['query' => $query, 'rbac' => $rbac, 'multi' => $multitenancy, 'deleted' => $options->deleted];
		return self::withRequestEcho(result: $result, echo: $echo);
	}//end searchDatabaseEchoed()

	/**
	 * Echo the request into the response's `@self`, after the source of the result.
	 *
	 * @param array                $result The paginated result.
	 * @param array<string, mixed> $echo   The query, rbac, multi and deleted switches, in that order.
	 *
	 * @return array The result.
	 */
	private static function withRequestEcho(array $result, array $echo): array {
		// Use source from result if available (e.g., magic_mapper for multi-schema), otherwise default to database.
		$result['@self']['source'] = $result['@self']['source'] ?? 'database';
		foreach ($echo as $key => $value) {
			$result['@self'][$key] = $value;
		}

		return $result;
	}//end withRequestEcho()

	/**
	 * Database-based paginated search (extracted from main method).
	 *
	 * @param array $query The search query.
	 * @param bool $_rbac Whether to apply RBAC checks.
	 * @param bool $_multitenancy Whether to apply multitenancy filtering.
	 * @param ObjectSelection $selection The object ids and the uses filter the search is restricted to.
	 *
	 * @psalm-param   array<string, mixed> $query
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @return array Paginated search results.
	 *
	 * @psalm-return   array<string, mixed>
	 * @phpstan-return array<string, mixed>
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	public function searchObjectsPaginatedDatabase(
		array $query = [],
		bool $_rbac = true,
		bool $_multitenancy = true,
		ObjectSelection $selection = new ObjectSelection(),
	): array {
		$startTime = microtime(true);

		// Same seam as searchObjects(): a register or schema reference that
		// names nothing is refused here, never answered with an empty page.
		$query      = $this->normaliseReferences(query: $query);
		$run        = new SearchPageRun(query: $query, metrics: self::newMetrics());
		$run->scope = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy, 'ids' => $selection->ids, 'uses' => $selection->uses];

		$paginatedResults = $this->paginatedPage(run: $run);

		// Always add performance metrics to @self for debugging.
		$run->metrics['total'] = round((microtime(true) - $startTime) * 1000.0, 2);
		$paginatedResults['@self']['metrics'] = $run->metrics->getArrayCopy();

		return $paginatedResults;
	}//end searchObjectsPaginatedDatabase()

	/**
	 * One page of a search: planned, narrowed by history, searched, reported on and faceted.
	 *
	 * @param SearchPageRun $run The search: its query and its base scope.
	 *
	 * @return array<string, mixed> The paginated response, without the total time.
	 */
	private function paginatedPage(SearchPageRun $run): array {
		$paging = new SearchPaging();
		$window = $paging->window(query: $run->query);
		$plan   = $this->plannedSearch(run: $run, window: $window);

		$this->narrowByHistory(run: $run, predicate: $plan['history']);

		$searchResult = $this->searchedPage(run: $run, searchQuery: $plan['search']);

		$reports  = new SearchResponseReports();
		$response = $paging->response(searchResult: $searchResult, window: $window);
		$response['@self'] += $reports->historyReport(historyPredicate: $plan['history']);
		$response['@self'] += $reports->searchReports(query: $run->query, expansion: $plan['expansion']);
		$response['@self'] += $reports->requestedRegistersAndSchemas(query: $run->query, searchResult: $searchResult);
		$response['@self'] += $reports->ignoredFilterReport(ignoredFilters: $searchResult['ignoredFilters'] ?? []);

		return $this->withFacets(run: $run, response: $response);
	}//end paginatedPage()

	/**
	 * Plan a page: the history predicate, the expanded term, and the count and search queries; the run gets its window and term groups.
	 *
	 * @param SearchPageRun        $run    The search.
	 * @param array<string, mixed> $window The page window.
	 *
	 * @return array{history: HistoryPredicate, expansion: ?\OCA\OpenRegister\Service\Search\DictionaryExpansion, search: array<string, mixed>} The plan.
	 */
	private function plannedSearch(SearchPageRun $run, array $window): array {
		$historyPredicate = HistoryPredicate::parse(query: $run->query);
		$expansion        = $this->expandSearchTerm(query: $run->query);
		$queries          = self::withExpandedTerm(queries: (new SearchPaging())->queries(query: $run->query, window: $window), expansion: $expansion);

		$run->scope     += $window;
		$run->countQuery = $queries['count'];
		$run->termGroups = self::chunkTermGroups(expansion: $expansion);

		return ['history' => $historyPredicate, 'expansion' => $expansion, 'search' => $queries['search']];
	}//end plannedSearch()

	/**
	 * The term groups the chunk arm searches: the expanded term's, so it searches
	 * what the metadata arm searches (#4038), or none when nothing was expanded.
	 *
	 * @param \OCA\OpenRegister\Service\Search\DictionaryExpansion|null $expansion The expansion of `_search`, if any.
	 *
	 * @return array The term groups, empty when the term was not expanded.
	 */
	private static function chunkTermGroups(?\OCA\OpenRegister\Service\Search\DictionaryExpansion $expansion): array {
		if ($expansion !== null && $expansion->changed() === true) {
			return $expansion->groups();
		}

		return [];
	}//end chunkTermGroups()

	/**
	 * Search the database, widen with content matches and render the rows.
	 *
	 * @param SearchPageRun $run         The search: its query, scope and metrics.
	 * @param array         $searchQuery The query the metadata arm searches.
	 *
	 * @return array The mapper's search result with `results` rendered.
	 */
	private function searchedPage(SearchPageRun $run, array $searchQuery): array {
		$searchResult = $this->searchDatabase(run: $run, searchQuery: $searchQuery);
		$searchResult = $this->widenWithContentMatches(run: $run, searchResult: $searchResult);

		return ['results' => $this->renderListRows(run: $run, searchResult: $searchResult)] + $searchResult;
	}//end searchedPage()

	/**
	 * An empty collector for the timings of one search, keyed by step.
	 *
	 * @return ArrayObject<string, mixed>
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	private static function newMetrics(): ArrayObject {
		return new ArrayObject();
	}//end newMetrics()

	/**
	 * The queries with the search term the administered dictionary rewrote (ADR-007).
	 *
	 * @param array{search: array, count: array}                          $queries   The page and count queries
	 * @param \OCA\OpenRegister\Service\Search\DictionaryExpansion|null $expansion The expansion, if any
	 *
	 * @return array{search: array, count: array}
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function withExpandedTerm(array $queries, ?\OCA\OpenRegister\Service\Search\DictionaryExpansion $expansion): array {
		if ($expansion !== null && $expansion->changed() === true) {
			$queries['search']['_search'] = $expansion->term();
			$queries['count']['_search']  = $expansion->term();
		}

		return $queries;
	}//end withExpandedTerm()

	/**
	 * Narrow the id set by the history predicate, and resolve the active organisation.
	 *
	 * The narrowing only takes objects away from what the search allows; the
	 * search still enforces RBAC, tenant isolation and the published predicate.
	 * An empty narrowed set is marked `narrowedToNothing`, because an empty id
	 * set passed on would read as "no id filter" and answer the whole register.
	 *
	 * @param SearchPageRun    $run       The search; its scope gets `ids`, `narrowedToNothing` and `activeOrgUuid`
	 * @param HistoryPredicate $predicate The parsed history predicate
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function narrowByHistory(SearchPageRun $run, HistoryPredicate $predicate): void {
		$run->scope['narrowedToNothing'] = false;
		if ($predicate->narrows() === true && $this->historyNarrowing !== null) {
			$historyStart                    = microtime(true);
			$run->scope['ids']               = $this->historyNarrowing->narrow(predicate: $predicate, ids: $run->scope['ids']);
			$run->scope['narrowedToNothing'] = ($run->scope['ids'] === []);
			$run->metrics['history']         = round((microtime(true) - $historyStart) * 1000.0, 2);
		}

		$run->scope['activeOrgUuid'] = null;
		if ($run->scope['multitenancy'] === true) {
			$run->scope['activeOrgUuid'] = $this->performanceHandler->getActiveOrganisationForContext();
		}
	}//end narrowByHistory()

	/**
	 * Run the combined search and count, or answer an empty page when history left no candidates.
	 *
	 * @param SearchPageRun $run         The search: its narrowed scope, count query and timings
	 * @param array         $searchQuery The page query
	 *
	 * @return array The mapper's search result
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	private function searchDatabase(SearchPageRun $run, array $searchQuery): array {
		$searchStart  = microtime(true);
		$searchResult = self::NO_SEARCH_RESULT;
		if ($run->scope['narrowedToNothing'] === false) {
			$searchResult = $this->mapperPage(run: $run, searchQuery: $searchQuery);
		}

		$run->metrics['search'] = round((microtime(true) - $searchStart) * 1000.0, 2);
		self::recordMapperMetrics(searchResult: $searchResult, metrics: $run->metrics);

		return $searchResult;
	}//end searchDatabase()

	/**
	 * The mapper's combined search and count within the run's scope.
	 *
	 * @param SearchPageRun $run         The search: its scope and count query
	 * @param array         $searchQuery The page query
	 *
	 * @return array The mapper's search result
	 */
	private function mapperPage(SearchPageRun $run, array $searchQuery): array {
		$scope = $run->scope;
		return $this->objectMapper->searchObjectsPaginated(
			searchQuery: $searchQuery,
			countQuery: $run->countQuery,
			_activeOrgUuid: $scope['activeOrgUuid'],
			_rbac: $scope['rbac'],
			_multitenancy: $scope['multitenancy'],
			ids: $scope['ids'],
			uses: $scope['uses']
		);
	}//end mapperPage()

	/**
	 * Copy the timings a mapper reports into the metrics.
	 *
	 * @param array       $searchResult The mapper's answer.
	 * @param ArrayObject $metrics      The metrics.
	 *
	 * @return void
	 */
	private static function recordMapperMetrics(array $searchResult, ArrayObject $metrics): void {
		if (isset($searchResult['metrics']) === true) {
			$metrics['db_search'] = $searchResult['metrics']['search_ms'] ?? null;
			$metrics['db_count']  = $searchResult['metrics']['count_ms'] ?? null;
		}
	}//end recordMapperMetrics()

	/**
	 * Widen the result with objects whose chunk text matches `_search`, when `_content_search` asks for it.
	 *
	 * Opt-in (ZKN-CONTENT-001): without it no query touches openregister_chunks.
	 * It runs before rendering so appended rows get the same `_extend`/`_fields`
	 * treatment (ZKN-CONTENT-003).
	 *
	 * @param SearchPageRun $run          The search: its query, its scope with the pagination window, and its metrics
	 * @param array         $searchResult The mapper's search result
	 *
	 * @return array The search result with `results` and `total` widened
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	private function widenWithContentMatches(SearchPageRun $run, array $searchResult): array {
		if (filter_var($run->query['_content_search'] ?? false, FILTER_VALIDATE_BOOLEAN) === false) {
			return $searchResult;
		}

		$contentSearchStart = microtime(true);
		$augmented          = $this->contentSearchHandler->widen(
			widening: self::contentWidening(run: $run, searchResult: $searchResult),
			guards: new ContentSearchGuards(rbac: $run->scope['rbac'], multitenancy: $run->scope['multitenancy'])
		);
		$searchResult['results']   = $augmented['results'];
		$searchResult['total']     = $augmented['total'];
		$run->chunkArmGroups       = ($augmented['chunkOnlyGroups'] ?? []);
		$run->metrics['content_search'] = round((microtime(true) - $contentSearchStart) * 1000.0, 2);

		return $searchResult;
	}//end widenWithContentMatches()

	/**
	 * What the chunk arm widens: the metadata arm's page, scope and searched term.
	 *
	 * @param SearchPageRun $run          The search: its query, its scope with the pagination window, and its term groups
	 * @param array         $searchResult The mapper's search result
	 *
	 * @return ContentSearchWidening The widening request.
	 */
	private static function contentWidening(SearchPageRun $run, array $searchResult): ContentSearchWidening {
		$scope = $run->scope;
		return new ContentSearchWidening(
			query: self::wideningQuery(run: $run),
			page: new MetadataArmPage(
				results: $searchResult['results'],
				total: $searchResult['total'],
				limit: $scope['limit'],
				offset: $scope['offset']
			),
			reach: new ContentSearchReach(activeOrgUuid: $scope['activeOrgUuid'], ids: self::widenedIds(scope: $scope)),
			termGroups: $run->termGroups
		);
	}//end contentWidening()

	/**
	 * The query the chunk arm widens with: the metadata arm's searched term when it was expanded.
	 *
	 * @param SearchPageRun $run The search: its query, count query and term groups
	 *
	 * @return array
	 */
	private static function wideningQuery(SearchPageRun $run): array {
		$query = $run->query;
		if ($run->termGroups !== [] && isset($run->countQuery['_search']) === true) {
			// The overlap probe asks the metadata arm what it searched: the expanded term (#4038).
			$query['_search'] = $run->countQuery['_search'];
		}

		return $query;
	}//end wideningQuery()

	/**
	 * The id restriction the chunk arm keeps to: the metadata arm's, or none.
	 *
	 * A history predicate that left nothing is the empty set, so the chunk arm adds
	 * nothing either; an empty selection without one is no restriction, as the
	 * metadata arm reads it.
	 *
	 * @param array $scope The search scope: `ids` and `narrowedToNothing`.
	 *
	 * @return array<int, string>|null The ids, or null for no restriction.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private static function widenedIds(array $scope): ?array {
		if (($scope['narrowedToNothing'] ?? false) === true) {
			return [];
		}

		$ids = ($scope['ids'] ?? null);
		if (is_array($ids) === false || $ids === []) {
			return null;
		}

		return array_values($ids);
	}//end widenedIds()

	/**
	 * Render the rows when the request or a schema needs it, otherwise take the cheap path.
	 *
	 * Rendering is needed for `_extend` (other than the schema and register,
	 * which the response carries at `@self` level), `_fields`, `_filter`,
	 * `_unset`, property-level authorization or a lens.
	 *
	 * @param SearchPageRun $run          The search: its query, scope and timings
	 * @param array         $searchResult The search result
	 *
	 * @return mixed The rows
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	private function renderListRows(SearchPageRun $run, array $searchResult): mixed {
		$results = $searchResult['results'];
		if (is_array($results) === false) {
			return $results;
		}

		$renderNeed = new SearchRenderNeed();
		$extend     = self::rowExtend(query: $run->query);
		if ($renderNeed->asked(query: $run->query, extend: $extend) === false
			&& $renderNeed->declaredBy(schemas: ($searchResult['schemas'] ?? [])) === false
		) {
			$this->prepareCheapRows(run: $run, results: $results);
			return $results;
		}

		return $this->renderRows(run: $run, results: $results);
	}//end renderListRows()

	/**
	 * Render the rows through renderRows(), timed.
	 *
	 * @param SearchPageRun $run     The search: its query, scope and timings
	 * @param array         $results The rows
	 *
	 * @return mixed The rendered rows
	 */
	private function renderRows(SearchPageRun $run, array $results): mixed {
		$renderStart = microtime(true);
		$results     = $this->renderedEntities(run: $run, results: $results);
		$run->metrics['render'] = round((microtime(true) - $renderStart) * 1000.0, 2);

		return $results;
	}//end renderRows()

	/**
	 * The rows through renderRows(), with the search's extend, filter, fields, unset and scope.
	 *
	 * @param SearchPageRun $run     The search: its query and scope
	 * @param array         $results The rows
	 *
	 * @return mixed The rendered rows
	 */
	private function renderedEntities(SearchPageRun $run, array $results): mixed {
		$query = $run->query;
		return $this->renderHandler->renderRows(
			entities: $results,
			selection: RenderSelection::fromQuery(query: $query, extend: self::rowExtend(query: $query)),
			_rbac: $run->scope['rbac'],
			_multitenancy: $run->scope['multitenancy']
		);
	}//end renderedEntities()

	/**
	 * The `_extend` list for the rows, without the schema and register the response carries itself.
	 *
	 * @param array $query The search query
	 *
	 * @return array
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	private static function rowExtend(array $query): array {
		$extend = $query['_extend'] ?? [];
		if (is_string($extend) === true) {
			$extend = array_filter(array_map('trim', explode(',', $extend)));
		}

		return array_filter(
			$extend,
			function (string $item): bool {
				return !in_array($item, ['@self.schema', '@self.register', '_schema', '_register'], true);
			}
		);
	}//end rowExtend()

	/**
	 * The cheap path for rows that skip renderRows().
	 *
	 * Every list row must still carry `@self.files` (one batched lookup), have
	 * its translatable properties projected to the negotiated language, and
	 * have write-only properties redacted (openregister#380, ocon#147), so a
	 * list read never shows what a single-object read would strip.
	 *
	 * @param SearchPageRun $run     The search: whether access control applies, and its timings
	 * @param array         $results The rows, modified in place
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	private function prepareCheapRows(SearchPageRun $run, array &$results): void {
		$metrics    = $run->metrics;
		$filesStart = microtime(true);
		$this->renderHandler->attachLightweightFilesToRows(rows: $results);
		$metrics['lightweightFiles'] = round((microtime(true) - $filesStart) * 1000.0, 2);

		$translateStart = microtime(true);
		$this->renderHandler->resolveTranslationsForRows(rows: $results);
		$metrics['translations'] = round((microtime(true) - $translateStart) * 1000.0, 2);

		$redactStart = microtime(true);
		$this->renderHandler->redactWriteOnlyFromRows(rows: $results, _rbac: $run->scope['rbac']);
		$metrics['writeOnlyRedaction'] = round((microtime(true) - $redactStart) * 1000.0, 2);
	}//end prepareCheapRows()

	/**
	 * Add facets and facetable fields when the query asks for them.
	 *
	 * @param SearchPageRun $run      The search: its query, the count query facets are computed over, and timings
	 * @param array         $response The response so far
	 *
	 * @return array
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	private function withFacets(SearchPageRun $run, array $response): array {
		$query = $run->query;
		// The facet path reads `_rbac`/`_multitenancy` from the query it is
		// handed; the posture is this search's arguments, never a query key.
		$countQuery = array_merge($run->countQuery, ['_rbac' => $run->scope['rbac'], '_multitenancy' => $run->scope['multitenancy']]);
		if (empty($query['_facets']) === false) {
			$response['facets'] = $this->facetsWithChunkArm(run: $run, countQuery: $countQuery);
		}

		if (($query['_facetable'] ?? false) === true || ($query['_facetable'] ?? false) === 'true') {
			$facetableStart            = microtime(true);
			$response['facetable']     = $this->facetHandler->getFacetableFields(baseQuery: $countQuery, _sampleSize: 100);
			$run->metrics['facetable'] = round((microtime(true) - $facetableStart) * 1000.0, 2);
		}

		return $response;
	}//end withFacets()

	/**
	 * The facets of the metadata arm plus those of the owners found only in attachment text.
	 *
	 * @param SearchPageRun $run        The search: its chunk arm groups and timings
	 * @param array         $countQuery The query without paging, with the access posture
	 *
	 * @return array
	 */
	private function facetsWithChunkArm(SearchPageRun $run, array $countQuery): array {
		$facets = $this->facetResults(countQuery: $countQuery, metrics: $run->metrics);
		// A `_content_search` hit only in attachment text is not in the
		// metadata arm the facets above describe; count those owners too.
		// The two sets are disjoint, so their buckets add up (#4039).
		$sum = new FacetBucketSum();
		foreach ($run->chunkArmGroups as $group) {
			$chunkQuery = $this->contentSearchHandler->chunkArmFacetQuery(countQuery: $countQuery, group: $group);
			$facets     = $sum->sum(facets: $facets, more: $this->facetResults(countQuery: $chunkQuery, metrics: $run->metrics));
		}

		return $facets;
	}//end facetsWithChunkArm()

	/**
	 * The facets of a search, timed.
	 *
	 * @param array       $countQuery The query without paging.
	 * @param ArrayObject $metrics    The metrics.
	 *
	 * @return array The facets.
	 */
	private function facetResults(array $countQuery, ArrayObject $metrics): array {
		$facetStart        = microtime(true);
		$facetResult       = $this->facetHandler->getFacetsForObjects($countQuery);
		$metrics['facets'] = round((microtime(true) - $facetStart) * 1000.0, 2);
		if (isset($facetResult['performance_metadata']['facet_db_ms']) === true) {
			$metrics['facets_breakdown'] = $facetResult['performance_metadata']['facet_db_ms'];
		}

		return ($facetResult['facets'] ?? []);
	}//end facetResults()

	/**
	 * Rewrite a plain search term through the administered dictionary.
	 *
	 * Answers null when there is nothing to do: no dictionary wired, no term,
	 * an empty dictionary, or a term that already carries operators, brackets,
	 * quotes or wildcards. That last one is deliberate — the person has said
	 * precisely what they want, and splicing synonyms into their expression
	 * would answer a different question while looking like the same search.
	 *
	 * @param array $query The search query.
	 *
	 * @phpstan-param array<string, mixed> $query
	 *
	 * @psalm-param array<string, mixed> $query
	 *
	 * @return \OCA\OpenRegister\Service\Search\DictionaryExpansion|null The expansion, or null.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function expandSearchTerm(array $query): ?\OCA\OpenRegister\Service\Search\DictionaryExpansion {
		$term = self::plainSearchTerm(query: $query);
		if ($this->dictionary === null || $term === null) {
			return null;
		}

		$dictionary = $this->dictionary->forLanguage();
		if ($dictionary->isEmpty() === true) {
			return null;
		}

		return $dictionary->expand(term: $term, caps: $this->synonymCaps(dictionary: $this->dictionary));
	}//end expandSearchTerm()

	/**
	 * The synonym caps the search dictionary sets, per group and per query.
	 *
	 * @param SearchDictionaryProvider $dictionary The search dictionary.
	 *
	 * @return SynonymCaps The caps.
	 */
	private function synonymCaps(SearchDictionaryProvider $dictionary): SynonymCaps {
		return new SynonymCaps(perGroup: $dictionary->perGroupCap(), perQuery: $dictionary->perQueryCap());
	}//end synonymCaps()

	/**
	 * The search term, when it is plain words a dictionary can expand.
	 *
	 * @param array $query The query.
	 *
	 * @return string|null The trimmed term.
	 */
	private static function plainSearchTerm(array $query): ?string {
		$term = ($query['_search'] ?? null);
		if (is_string($term) === false || trim($term) === '') {
			return null;
		}

		if ((new SearchTermParser())->needsParsing(term: trim($term)) === true) {
			return null;
		}

		return trim($term);
	}//end plainSearchTerm()

}//end class
