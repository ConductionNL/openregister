<?php

/**
 * OpenRegister ObjectsProvider
 *
 * This file contains the provider class for the objects search.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use Psr\Container\ContainerInterface;
use OCA\OpenRegister\Kernel\Contracts\SearchSchemaNarrowingInterface;
use OCP\IUser;
use OCA\OpenRegister\Search\SearchScopes;
use OCP\Search\FilterDefinition;
use OCP\Search\IFilteringProvider;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResult;
use OCP\Search\SearchResultEntry;

/**
 * ObjectsProvider class for the objects search.
 *
 * This class is the single, fleet-wide Nextcloud unified-search provider
 * (id `openregister_objects`) over OpenRegister objects. Leaf apps do NOT
 * register their own OCP\Search\IProvider; they participate by claiming
 * (register, schema) pairs through the deep-link registry, which supplies
 * result URLs, icons, and display names.
 *
 * SECURITY CONTRACT — the provider performs NO second access filter. All
 * RBAC scoping, tenant isolation, the published predicate, and row/field
 * level security are enforced inside the OR search pipeline, by always
 * delegating to ObjectService::searchObjectsPaginated(query, _rbac: true,
 * _multitenancy: true). The provider narrows the result set by schema
 * (`searchable = true`), and widens the MATCH — never the entitlement — with
 * `_content_search: true`, which brings in objects whose attached-file chunk
 * text matches. That fan-out receives the same `_rbac`/`_multitenancy` flags,
 * so a chunk hit is filtered exactly like a metadata hit.
 *
 * Excerpts are derived exclusively from the rendered object the user is
 * allowed to read, so field-level redaction applies to excerpt content for
 * free. THIS IS LOAD-BEARING NOW THAT FILE TEXT IS IN SCOPE: an excerpt built
 * from chunk text could surface a value the reader is redacted out of, while
 * the object itself stayed correctly filtered. See
 * openspec/changes/unified-search-provider/specs/unified-search-provider/spec.md.
 *
 * QUERY SHAPE — every schema is its own table, and the pipeline answers a
 * cross-schema search with ONE statement that unions all of them. The
 * database locks each table, and each of its indexes, for the whole
 * statement, so the number of schemas one statement spans is bounded here
 * (SCHEMA_CHUNK_SIZE): the searchable allow-list is always passed, in
 * chunks, and the chunk pages are merged in the pipeline's own order. A
 * chunk that fails is an ERROR in the log and a gap in the page, never a
 * silent "no results" for the whole section.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
class ObjectsProvider implements IFilteringProvider {

	/**
	 * Upper bound on the number of schemas one pipeline call may span.
	 *
	 * A cross-schema search is one UNION ALL over one table per schema,
	 * and Postgres holds a lock on every table AND every index the planner
	 * opens for the whole statement. Measured 2026-09-07 on the fleet dev
	 * instance: 1,272 searchable schemas with ~14 indexes each, against a
	 * lock table of max_locks_per_transaction (64) × max_connections (200)
	 * = 12,800 slots, so the statement died with SQLSTATE[53200] "out of
	 * shared memory" and the top-bar search answered nothing. Fifty
	 * schemas is roughly 750 locks per statement, which fits the smallest
	 * default lock table (64 × 100 = 6,400) with room for other sessions.
	 * Raising the database setting is not the fix: the next clone register
	 * would exhaust it again.
	 *
	 * @var int
	 */
	private const SCHEMA_CHUNK_SIZE = 50;

	/**
	 * Request-scoped cache of schema IDs flagged `searchable = false`.
	 *
	 * Null means not yet resolved this request.
	 *
	 * @var int[]|null
	 */
	private ?array $nonSearchableIds = null;

	/**
	 * The searchable schemas described the way a scope names them.
	 *
	 * @var SearchScopeCatalog
	 */
	private readonly SearchScopeCatalog $scopeCatalog;

	/**
	 * The identities the provider presents itself under, one per claiming app.
	 *
	 * @var SearchProviderIdentities
	 */
	private readonly SearchProviderIdentities $identities;

	/**
	 * The file arm; null keeps the older widening, where a file match answers its owning object.
	 *
	 * @var FileHitSearch|null
	 */
	private readonly ?FileHitSearch $fileHits;

	/**
	 * The per-object index that names the schemas a term can hit; null opens every searchable schema.
	 *
	 * @var SearchSchemaNarrowingInterface|null
	 */
	private readonly ?SearchSchemaNarrowingInterface $indexNarrowing;


	/**
	 * Runs a page over schema chunks and merges the answers in pipeline order.
	 *
	 * @var ObjectsChunkSearch
	 */
	private readonly ObjectsChunkSearch $chunkSearch;

	/**
	 * Lists the first page's file hits.
	 *
	 * @var ObjectsFileArm
	 */
	private readonly ObjectsFileArm $fileArm;

	/**
	 * Reads the created-date range and the page window of a search.
	 *
	 * @var ObjectsSearchWindow
	 */
	private readonly ObjectsSearchWindow $window;

	/**
	 * Constructor for the ObjectsProvider class
	 *
	 * The object service comes from the container on the first search, not
	 * here: Nextcloud's SearchComposer constructs every search provider
	 * registered before the one a request asks for, so every unified-search
	 * request for a later provider built the object service (~11 ms).
	 *
	 * @param ContainerInterface     $container Resolves the object service for search operations
	 * @param SchemaCatalogInterface $catalog   Schemas for the searchable-schema opt-out, registers for resolving a register a search scope names
	 * @param ObjectsProviderOutput  $output    The localization service, shared result formatter and logger
	 * @param ObjectsProviderArms|null $arms    The scope catalog, file arm, provider identities and index narrowing;
	 *                                          null, or a part left null, keeps the older behaviour for that part
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		ContainerInterface $container,
		private readonly SchemaCatalogInterface $catalog,
		private readonly ObjectsProviderOutput $output,
		?ObjectsProviderArms $arms = null,
	) {
		$this->fileHits       = $arms?->fileHits;
		$this->indexNarrowing = $arms?->indexNarrowing;
		$this->scopeCatalog   = ($arms->scopeCatalog ?? new SearchScopeCatalog(catalog: $catalog, logger: $output->logger));
		$this->identities     = ($arms->identities
			?? new SearchProviderIdentities(l10n: $output->l10n, logger: $output->logger, claims: $this->scopeCatalog));
		$this->chunkSearch    = new ObjectsChunkSearch(container: $container, output: $output);
		$this->fileArm        = new ObjectsFileArm(fileHits: $arms?->fileHits, output: $output);
		$this->window         = new ObjectsSearchWindow();
	}//end __construct()

	/**
	 * Returns the unique identifier for this search provider
	 *
	 * @return string Unique identifier for the search provider
	 *
	 * @psalm-return 'openregister_objects'
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister_objects';
	}//end getId()

	/**
	 * Returns the human-readable name for this search provider
	 *
	 * @return string Display name for the search provider
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return $this->output->l10n->t('Open Register Objects');
	}//end getName()

	/**
	 * Returns the order/priority of this search provider
	 *
	 * Lower values appear first in search results
	 *
	 * @param string $route The route/context for which to get the order
	 * @param array $routeParameters Parameters for the route
	 *
	 * @return int
	 *
	 * @psalm-return     10
	 * @psalm-suppress   UnusedParam Parameters required by interface but not used
	 * @SuppressWarnings (PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function getOrder(string $route, array $routeParameters): ?int {
		// Parameters $route and $routeParameters required by interface but not used.
		unset($route, $routeParameters);
		return 10;
	}//end getOrder()

	/**
	 * Returns the list of supported filters for the search provider
	 *
	 * @return string[]
	 *
	 * @psalm-return   list{'term', 'since', 'until', 'person', 'register', 'schema', 'scopes', 'provider'}
	 * @phpstan-return array<string>
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function getSupportedFilters(): array {
		return [
			// Generic.
			'term',
			'since',
			'until',
			'person',
			// Open Register Specific.
			'register',
			'schema',
			// What to look in (content-search-index). `app:<id>`,
			// `register:<slug>`, `schema:<slug>` or `files`, comma separated.
			'scopes',
			// One provider identity (platform-search-provider): a claiming
			// app's id, or `openregister` for the pairs no app claimed.
			'provider',
		];
	}//end getSupportedFilters()

	/**
	 * Returns the list of alternate IDs for the search provider
	 *
	 * @return array
	 *
	 * @psalm-return   array<never, never>
	 * @phpstan-return array<string>
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	#[\Override]
	public function getAlternateIds(): array {
		return [];
	}//end getAlternateIds()

	/**
	 * Returns the list of custom filters for the search provider
	 *
	 * @return FilterDefinition[]
	 *
	 * `provider` is not declared here although `getSupportedFilters()` lists it:
	 * it is one of Nextcloud's built-in filters (`IFilter::BUILTIN_PROVIDER`), a
	 * string like ours. Declaring a built-in name again makes Nextcloud's search
	 * composer throw "Filter name is already used" while it loads the providers,
	 * which fails the provider list and every search through this provider.
	 *
	 * @psalm-return   list{FilterDefinition, FilterDefinition, FilterDefinition}
	 * @phpstan-return list<\OCP\Search\FilterDefinition>
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md
	 */
	#[\Override]
	public function getCustomFilters(): array {
		return [
			new FilterDefinition(name: 'register', type: FilterDefinition::TYPE_STRING),
			new FilterDefinition(name: 'schema', type: FilterDefinition::TYPE_STRING),
			new FilterDefinition(name: 'scopes', type: FilterDefinition::TYPE_STRING),
		];
	}//end getCustomFilters()

	/**
	 * Performs a search based on the provided query using searchObjectsPaginated
	 *
	 * This method integrates with Nextcloud's search interface by converting
	 * search query filters to OpenRegister's advanced search parameters and
	 * using the optimized searchObjectsPaginated method for best performance.
	 *
	 * @param IUser $user The user performing the search
	 * @param ISearchQuery $query The search query from Nextcloud
	 *
	 * @return SearchResult The search results formatted for Nextcloud's search interface
	 *
	 * @throws \Exception If search operation fails
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @SuppressWarnings(PHPMD.StaticAccess)          SearchResult::complete is standard Nextcloud search pattern
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
	 */
	#[\Override]
	public function search(IUser $user, ISearchQuery $query): SearchResult {
		$target = $this->resolveSchemaTarget(query: $query);
		if ($target === null) {
			return SearchResult::complete(
				name: $this->getSectionName(),
				entries: []
			);
		}

		$page = $this->requestedPage(query: $query, schema: $target['schema']);
		$this->logSearchRequested(page: $page, schemaChunks: $target['chunks']);

		if ($this->fileHits === null) {
			return $this->objectArmOnlyPage(page: $page, target: $target);
		}

		return $this->objectAndFileArmPage(page: $page, target: $target);
	}//end search()

	/**
	 * The result page without the file arm: a file match widens the object search instead.
	 *
	 * @param ListQuery $page   The requested page.
	 * @param array     $target The schemas searched.
	 *
	 * @psalm-param array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool} $target
	 *
	 * @return SearchResult The page.
	 */
	private function objectArmOnlyPage(ListQuery $page, array $target): SearchResult {
		$searchResults = $this->chunkSearch->searchChunks(query: $this->withContentSearch(page: $page), schemaChunks: $target['chunks']);
		$entries = $this->formatEntries(results: $searchResults['results'], term: $page->search);
		$this->logSearchCompleted(entries: $entries, total: $searchResults['total']);

		return $this->resultPage(entries: $entries, page: $page);
	}//end objectArmOnlyPage()

	/**
	 * The result page of the object arm with the file hits after it.
	 *
	 * @param ListQuery $page   The requested page.
	 * @param array     $target The schemas searched.
	 *
	 * @psalm-param array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool} $target
	 *
	 * @return SearchResult The page.
	 */
	private function objectAndFileArmPage(ListQuery $page, array $target): SearchResult {
		// Delegate to the OR search pipeline, one call per schema chunk.
		// RBAC, tenant isolation, the published predicate, and soft-delete
		// exclusion are ALL enforced there — the provider applies no second
		// access filter. A chunk that fails is logged as an error and
		// skipped, so the top-bar search never errors out and never blanks
		// the section for one broken table. A `files` scope keeps only file hits.
		$searchResults = ['results' => [], 'total' => 0];
		if ($target['filesOnly'] === false) {
			$searchResults = $this->chunkSearch->searchChunks(query: $page, schemaChunks: $target['chunks']);
		}

		$entries = $this->kinded(entries: $this->formatEntries(results: $searchResults['results'], term: $page->search), kind: FileHitSearch::KIND_OBJECT);
		$files   = $this->kinded(entries: $this->fileArm->entries(page: $page, target: $target), kind: FileHitSearch::KIND_FILE);
		$this->logSearchCompleted(entries: array_merge($entries, $files), total: ($searchResults['total'] + count($files)));

		return $this->resultPage(entries: $entries, page: $page, fileEntries: $files);
	}//end objectAndFileArmPage()

	/**
	 * The requested page: the pipeline query for the term, register, schema and
	 * created range, the page window, and the term itself.
	 *
	 * @param ISearchQuery $query  The search query from Nextcloud
	 * @param mixed        $schema The explicit schema filter, or null for none
	 *
	 * @return ListQuery The page window; its filters are the pipeline query and its search is the term.
	 */
	private function requestedPage(ISearchQuery $query, mixed $schema): ListQuery {
		/*
		 * @var string|null $search
		 */

		$search = $query->getFilter('term')?->get();
		$searchQuery = $this->buildBaseQuery(query: $query, search: $search);
		if ($schema !== null) {
			$searchQuery['@self']['schema'] = $schema;
		}

		$searchQuery = $this->window->withCreatedRange(searchQuery: $searchQuery, query: $query);
		[$limit, $offset] = $this->window->pageWindow(query: $query);

		return new ListQuery(limit: $limit, offset: $offset, filters: $searchQuery, search: $search);
	}//end requestedPage()

	/**
	 * Log the search about to run.
	 *
	 * @param ListQuery              $page         The requested page
	 * @param array<int, int[]|null> $schemaChunks The schema chunks it fans out over
	 *
	 * @return void
	 */
	private function logSearchRequested(ListQuery $page, array $schemaChunks): void {
		$this->output->logger->debug(
			message: '[ObjectsProvider] OpenRegister search requested',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'search_query' => $page->filters,
				'has_search' => empty($page->search) === false,
				'limit' => $page->limit,
				'offset' => $page->offset,
				'schema_chunks' => count($schemaChunks),
			]
		);
	}//end logSearchRequested()

	/**
	 * The page the pipeline runs: the requested page, widened to file content.
	 *
	 * Widen the match to text OpenRegister has already extracted from
	 * attached files (ZKN-CONTENT-001), so a term that appears only inside
	 * an attached PDF is found. Safe because `QueryHandler` forwards `_rbac`
	 * and `_multitenancy` into `augmentWithChunkMatches()`: a chunk hit on an
	 * object the caller may not read is filtered by the same pipeline that
	 * filters a metadata hit. The row appended is the OWNING OBJECT, which
	 * has a deep-link URL, an icon and a title; a bare chunk would not.
	 *
	 * @param ListQuery $page The requested page
	 *
	 * @return ListQuery The page window with the content-search flag, without the term.
	 */
	private function withContentSearch(ListQuery $page): ListQuery {
		$searchQuery = $page->filters;
		$searchQuery['_content_search'] = true;

		return new ListQuery(limit: $page->limit, offset: $page->offset, filters: $searchQuery);
	}//end withContentSearch()

	/**
	 * Format the pipeline rows as Nextcloud search entries.
	 *
	 * @param array<int, mixed> $results The pipeline rows
	 * @param string|null       $term    The search term
	 *
	 * @return array<int, mixed> The search entries
	 */
	private function formatEntries(array $results, ?string $term): array {
		$searchResultEntries = [];
		foreach ($results as $result) {
			$searchResultEntries[] = $this->output->resultFormatter->format(result: $result, term: $term);
		}

		return $searchResultEntries;
	}//end formatEntries()

	/**
	 * Log the finished search.
	 *
	 * @param array<int, mixed> $entries The search entries
	 * @param int               $total   The summed pipeline total
	 *
	 * @return void
	 */
	private function logSearchCompleted(array $entries, int $total): void {
		$this->output->logger->debug(
			message: '[ObjectsProvider] OpenRegister search completed',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'results_count' => count($entries),
				'total_results' => $total,
			]
		);
	}//end logSearchCompleted()

	/**
	 * The search result for one page of entries.
	 *
	 * A full page implies there may be more; hand back a paginated
	 * result carrying the next offset as the cursor. A short or empty
	 * page completes the result.
	 *
	 * @param array<int, mixed> $entries The search entries
	 * @param ListQuery         $page    The requested page
	 * @param array<int, SearchResultEntry> $fileEntries The file hits, after the object hits; they do not count toward a full page.
	 *
	 * @return SearchResult
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchResult::paginated/complete is standard Nextcloud search pattern
	 */
	private function resultPage(array $entries, ListQuery $page, array $fileEntries=[]): SearchResult {
		if (count($entries) >= $page->limit) {
			return SearchResult::paginated(
				$this->getSectionName(),
				array_merge($entries, $fileEntries),
				(($page->offset ?? 0) + $page->limit)
			);
		}

		return SearchResult::complete(
			name: $this->getSectionName(),
			entries: array_merge($entries, $fileEntries)
		);
	}//end resultPage()

	/**
	 * Mark each entry with its kind and the backend that answered it.
	 *
	 * @param array<int, SearchResultEntry> $entries The entries.
	 * @param string                        $kind    `object` or `file`.
	 *
	 * @return array<int, SearchResultEntry> The same entries.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
	 */
	private function kinded(array $entries, string $kind): array {
		foreach ($entries as $entry) {
			$entry->addAttribute('kind', $kind);
			$entry->addAttribute('backend', FileHitSearch::BACKEND);
		}

		return $entries;
	}//end kinded()

	/**
	 * The pipeline query for the search term and the register filter.
	 *
	 * The register reference travels as written, int-cast only when it is all
	 * digits: a slug cast to int is `0`, which names no register. ObjectService
	 * resolves the reference and refuses one that names no register
	 * (openregister#3990).
	 *
	 * @param ISearchQuery $query  The search query from Nextcloud
	 * @param mixed        $search The search term filter value
	 *
	 * @return array<string, mixed> The pipeline query.
	 */
	private function buildBaseQuery(ISearchQuery $query, mixed $search): array {
		$searchQuery = [];
		if (empty($search) === false) {
			$searchQuery['_search'] = $search;
			// The matched passage for the subline, under REQ-SDL-002's safety
			// rules (search-dutch-language-quality).
			$searchQuery['_snippet'] = true;
		}

		$register = $query->getFilter('register')?->get();
		if (empty($register) === false) {
			$searchQuery['@self']['register'] = self::registerReference(register: $register);
		}

		return $searchQuery;
	}//end buildBaseQuery()

	/**
	 * A register reference as written, int-cast only when it is all digits.
	 *
	 * @param mixed $register The `register` filter.
	 *
	 * @return int|string The reference.
	 */
	private static function registerReference(mixed $register): int|string {
		$registerRef = trim((string)$register);
		if (ctype_digit($registerRef) === true) {
			return (int)$registerRef;
		}

		return $registerRef;
	}//end registerReference()

	/**
	 * The schema chunks a search fans out over, and the explicit schema filter.
	 *
	 * An explicit schema filter gives a single null chunk ("the schema already in
	 * the query"); a reference that resolves to nothing travels as written, so the
	 * one refusal lives in ObjectService. Without it the search is bounded to the
	 * searchable-schema allow-list, chunked by SCHEMA_CHUNK_SIZE, because an
	 * unconstrained union over every schema table exhausts the database lock table
	 * on a many-schema instance. Null means the answer is an empty result: the
	 * filter names an opted-out schema, nothing is searchable, or the scopes
	 * narrow to nothing.
	 *
	 * @param ISearchQuery $query The search query from Nextcloud
	 *
	 * @return array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool}|null
	 *         The chunks and schema filter, the schema ids the file arm searches, the register filter (an id as int),
	 *         and whether only file hits were asked for; null when nothing is searchable.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchScopes::parse is the named constructor of a value object
	 */
	private function resolveSchemaTarget(ISearchQuery $query): ?array {
		/*
		 * @var string|null $schema
		 */

		$schema = $query->getFilter('schema')?->get();

		// Read before the schema list is built, because it is what narrows that list.
		$scopes = SearchScopes::parse(raw: $query->getFilter('scopes')?->get());

		if (empty($schema) === false) {
			return $this->explicitSchemaTarget(query: $query, scopes: $scopes);
		}

		return $this->searchableSchemasTarget(query: $query, scopes: $scopes);
	}//end resolveSchemaTarget()

	/**
	 * The target of a search that names its schema: one null chunk, or null when that schema is opted out.
	 *
	 * @param ISearchQuery $query  The search query, for its schema and provider filters.
	 * @param SearchScopes $scopes The parsed scopes.
	 *
	 * @return array|null The target.
	 *
	 * @psalm-return array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool}|null
	 */
	private function explicitSchemaTarget(ISearchQuery $query, SearchScopes $scopes): ?array {
		$schema = $query->getFilter('schema')?->get();

		// The opt-out list is numeric, so a slug is resolved before the comparison.
		$schemaId = $this->schemaIdOf(reference: $schema);
		if ($this->explicitSchemaSearched(query: $query, schemaId: $schemaId) === false) {
			return null;
		}

		$schemaIds = [];
		if ($schemaId !== null) {
			$schemaIds = [$schemaId];
		}

		return $this->target(
			arm: ['chunks' => [null], 'schema' => ($schemaId ?? $schema), 'schemaIds' => $schemaIds, 'filesOnly' => $scopes->filesOnly],
			query: $query
		);
	}//end explicitSchemaTarget()

	/**
	 * Whether a schema a search names is searched: not opted out, and kept by the provider identity.
	 *
	 * @param ISearchQuery $query    The search query, for its provider filter.
	 * @param int|null     $schemaId The named schema's id, null when it resolves to none.
	 *
	 * @return bool True when the schema is searched.
	 */
	private function explicitSchemaSearched(ISearchQuery $query, ?int $schemaId): bool {
		if ($schemaId !== null && in_array($schemaId, $this->getNonSearchableIds(), true) === true) {
			return false;
		}

		return $this->identityKeepsSchema(identity: $query->getFilter('provider')?->get(), schemaId: $schemaId);
	}//end explicitSchemaSearched()

	/**
	 * The target of a search over every searchable schema, chunked; null when none is left.
	 *
	 * @param ISearchQuery $query  The search query, for its provider filter and term.
	 * @param SearchScopes $scopes The parsed scopes.
	 *
	 * @return array|null The target.
	 *
	 * @psalm-return array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool}|null
	 */
	private function searchableSchemasTarget(ISearchQuery $query, SearchScopes $scopes): ?array {
		$searchableIds = $this->searchableIdsFor(query: $query, scopes: $scopes);
		if (empty($searchableIds) === true) {
			return null;
		}

		return $this->target(
			arm: [
				'chunks' => array_chunk($this->indexNarrowed(schemaIds: $searchableIds, query: $query), self::SCHEMA_CHUNK_SIZE),
				'schema' => null,
				'schemaIds' => array_values(array_map('intval', $searchableIds)),
				'filesOnly' => $scopes->filesOnly,
			],
			query: $query
		);
	}//end searchableSchemasTarget()

	/**
	 * The searchable schema ids, narrowed by the scopes and by the provider identity the query names.
	 *
	 * @param ISearchQuery $query  The search query, for its provider filter.
	 * @param SearchScopes $scopes The parsed scopes.
	 *
	 * @return array<int, int> The schema ids.
	 */
	private function searchableIdsFor(ISearchQuery $query, SearchScopes $scopes): array {
		return $this->narrowedToIdentity(
			schemaIds: $this->narrowedSearchableIds(scopes: $scopes),
			identity: $query->getFilter('provider')?->get()
		);
	}//end searchableIdsFor()

	/**
	 * The searchable schemas the object arm opens: the ones the search index says can hold a hit.
	 *
	 * Only the object arm is narrowed; the file arm keeps every searchable
	 * schema. Without the file arm a file match widens the object search,
	 * which the index cannot see, so nothing is narrowed then.
	 *
	 * @param array<int, int|string> $schemaIds The searchable schema ids.
	 * @param ISearchQuery           $query     The query, for its term.
	 *
	 * @return array<int, int> The schema ids to search.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-unified-search-must-ask-a-per-object-index-which-schemas-can-hold-a-hit-when-it-is-enabled
	 */
	private function indexNarrowed(array $schemaIds, ISearchQuery $query): array {
		$schemaIds = array_values(array_map('intval', $schemaIds));
		if ($this->indexNarrowing === null || $this->fileHits === null) {
			return $schemaIds;
		}

		$term = $query->getFilter('term')?->get();
		if (is_string($term) === false) {
			return $schemaIds;
		}

		return $this->indexNarrowing->narrow(schemaIds: $schemaIds, term: $term);
	}//end indexNarrowed()

	/**
	 * The search target, with the schema ids the file arm searches narrowed by a register named by slug.
	 *
	 * @param array        $arm   The object arm's schema chunks, the schema filter, the schemas searched and
	 *                            whether only files are searched.
	 * @param ISearchQuery $query The query, for its register filter.
	 *
	 * @psalm-param array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, filesOnly: bool} $arm
	 *
	 * @return array{chunks: array<int, int[]|null>, schema: mixed, schemaIds: list<int>, register: mixed, filesOnly: bool}
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
	 */
	private function target(array $arm, ISearchQuery $query): array {
		$register = trim((string)($query->getFilter('register')?->get() ?? ''));
		$registerFilter = null;
		if ($register !== '' && ctype_digit($register) === true) {
			$registerFilter = (int)$register;
		}

		return [
			'chunks' => $arm['chunks'],
			'schema' => $arm['schema'],
			'schemaIds' => $this->fileSchemaIds(schemaIds: $arm['schemaIds'], register: $register),
			'register' => $registerFilter,
			'filesOnly' => $arm['filesOnly'],
		];
	}//end target()

	/**
	 * The schema ids the file arm searches: narrowed to a register named by slug, unchanged otherwise.
	 *
	 * @param list<int> $schemaIds The schemas searched.
	 * @param string    $register  The trimmed register filter, empty when none; digits name an id.
	 *
	 * @return list<int> The schema ids.
	 */
	private function fileSchemaIds(array $schemaIds, string $register): array {
		if ($register === '' || ctype_digit($register) === true || $this->fileHits === null) {
			return $schemaIds;
		}

		return array_values(array_intersect($schemaIds, $this->schemaIdsInRegister(registerSlug: $register)));
	}//end fileSchemaIds()

	/**
	 * The searchable schema ids in the register a slug names.
	 *
	 * @param string $registerSlug The register slug, compared case-insensitively.
	 *
	 * @return list<int> The schema ids.
	 */
	private function schemaIdsInRegister(string $registerSlug): array {
		$inRegister = [];
		foreach ($this->describeSearchableSchemas() as $row) {
			if (strtolower((string)$row['register']) === strtolower($registerSlug)) {
				$inRegister[] = (int)$row['id'];
			}
		}

		return $inRegister;
	}//end schemaIdsInRegister()

	/**
	 * The searchable schema ids, narrowed by the declared scopes.
	 *
	 * 🔴 NARROWED BEFORE THE CHUNK LOOP, NEVER AFTER IT (D-4). Filtering the page
	 * afterwards would make a scoped search cost more than an unscoped one and
	 * would cut the page boundary before the unwanted rows were removed. An empty
	 * narrowing is a real answer, not a reason to widen back to everything.
	 *
	 * @param SearchScopes $scopes The scopes the caller declared
	 *
	 * @return array<int, int> The schema ids to search.
	 */
	private function narrowedSearchableIds(SearchScopes $scopes): array {
		$searchableIds = $this->getSearchableIds();
		if (empty($searchableIds) === true || $this->scopesNameTargets(scopes: $scopes) === false) {
			return $searchableIds;
		}

		$scoped = $scopes->narrowSchemas(schemas: $this->describeSearchableSchemas());
		return array_values(array_intersect($searchableIds, $scoped));
	}//end narrowedSearchableIds()

	/**
	 * Whether the scopes name apps, registers or schemas to look in. `files` alone says which
	 * hits to keep, not where to look, and no scope at all narrows nothing.
	 *
	 * @param SearchScopes $scopes The scopes the caller declared.
	 *
	 * @return bool True when the scopes narrow where to look.
	 */
	private function scopesNameTargets(SearchScopes $scopes): bool {
		return $scopes->apps !== [] || $scopes->registers !== [] || $scopes->schemas !== [];
	}//end scopesNameTargets()

	/**
	 * The schema ids narrowed to the pairs of one provider identity.
	 *
	 * No `provider` filter keeps the ids as they are, so a search of
	 * everything is unchanged. An identity id that names no identity narrows
	 * to nothing: searching an app that claimed nothing is an empty answer,
	 * never a widening back to everything. Narrowed before the chunk loop,
	 * like the scopes (D-4 of content-search-index).
	 *
	 * @param array<int, int> $schemaIds The searchable schema ids, already narrowed by the scopes.
	 * @param mixed           $identity  The `provider` filter value, or null for none.
	 *
	 * @return array<int, int> The schema ids of the identity's pairs.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	private function narrowedToIdentity(array $schemaIds, mixed $identity): array {
		if ($this->namesIdentity(identity: $identity) === false || empty($schemaIds) === true) {
			return $schemaIds;
		}

		$owned = $this->identitySchemaIds(identity: (string)$identity);
		return array_values(array_intersect($schemaIds, $owned));
	}//end narrowedToIdentity()

	/**
	 * Whether an explicitly filtered schema belongs to the requested identity.
	 *
	 * No `provider` filter keeps the schema. A schema reference this provider
	 * cannot resolve is kept too, so the search path refuses it by name.
	 *
	 * @param mixed    $identity The `provider` filter value, or null for none.
	 * @param int|null $schemaId The resolved schema id, or null when it did not resolve.
	 *
	 * @return bool True when the schema is searched.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	private function identityKeepsSchema(mixed $identity, ?int $schemaId): bool {
		if ($this->namesIdentity(identity: $identity) === false || $schemaId === null) {
			return true;
		}

		return in_array($schemaId, $this->identitySchemaIds(identity: (string)$identity), true);
	}//end identityKeepsSchema()

	/**
	 * Whether a `provider` filter value asks for one identity.
	 *
	 * @param mixed $identity The filter value.
	 *
	 * @return bool True when it is a non-empty string.
	 */
	private function namesIdentity(mixed $identity): bool {
		return is_string($identity) === true && trim($identity) !== '';
	}//end namesIdentity()

	/**
	 * The searchable schema ids whose pair belongs to an identity.
	 *
	 * A pair belongs to the app that claimed it, and an unclaimed pair to the
	 * OpenRegister identity, so the identities split the searchable schemas
	 * without overlap.
	 *
	 * @param string $identity The identity id.
	 *
	 * @return array<int, int> The schema ids; empty when the id names no identity.
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
	 */
	private function identitySchemaIds(string $identity): array {
		$wanted = $this->identities->byId(id: $identity);
		if ($wanted === null) {
			return [];
		}

		$ids = [];
		foreach ($this->describeSearchableSchemas() as $row) {
			$owner = $this->identities->forPair(registerSlug: $row['register'], schemaSlug: $row['slug']);
			if ($owner->id === $wanted->id) {
				$ids[] = $row['id'];
			}
		}

		return $ids;
	}//end identitySchemaIds()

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
	private function getSearchableIds(): array {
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
	 * The searchable schemas with the slugs and apps a scope names them by.
	 *
	 * Described by {@see SearchScopeCatalog}, the same description the OCS
	 * capability advertises the scopes from, so a chip offered there is read
	 * the same way here. Fails soft to an empty list: the caller then narrows to
	 * nothing and answers an empty page, and the catalog says so at ERROR level.
	 *
	 * @return array<int, array{
	 *     id: int, slug: string, title: string, register: string, registerTitle: string,
	 *     apps: array<int, string>, schema: \OCA\OpenRegister\Db\Schema
	 * }> The schemas.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-accepts-scopes-and-advertises-them
	 */
	private function describeSearchableSchemas(): array {
		return $this->scopeCatalog->describe();
	}//end describeSearchableSchemas()

	/**
	 * The localized provider section name shown in unified search.
	 *
	 * @return string The section title.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function getSectionName(): string {
		return $this->output->l10n->t('Open Register Objects');
	}//end getSectionName()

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
	private function schemaIdOf(string $reference): ?int {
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
	private function getNonSearchableIds(): array {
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
