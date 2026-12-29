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

use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use Psr\Container\ContainerInterface;
use OCP\IUser;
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


	/**
	 * The searchable schemas described the way a scope names them.
	 *
	 * @var SearchScopeCatalog
	 */
	private readonly SearchScopeCatalog $scopeCatalog;

	/**
	 * Resolves which schemas, registers and chunks a query searches.
	 *
	 * @var ObjectsSchemaTarget
	 */
	private readonly ObjectsSchemaTarget $schemaTarget;


	/**
	 * The file arm; null keeps the older widening, where a file match answers its owning object.
	 *
	 * @var FileHitSearch|null
	 */
	private readonly ?FileHitSearch $fileHits;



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
	 * @param RegisterSchemaCatalogInterface $catalog   Schemas for the searchable-schema opt-out, registers for resolving a register a search scope
	 *                                                  names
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
		private readonly RegisterSchemaCatalogInterface $catalog,
		private readonly ObjectsProviderOutput $output,
		?ObjectsProviderArms $arms = null,
	) {
		$this->fileHits       = $arms?->fileHits;
		$this->scopeCatalog   = ($arms->scopeCatalog ?? new SearchScopeCatalog(catalog: $catalog, logger: $output->logger));
		$this->schemaTarget   = $this->schemaTargetFor(arms: $arms);
		$this->chunkSearch    = new ObjectsChunkSearch(container: $container, output: $output);
		$this->fileArm        = new ObjectsFileArm(fileHits: $arms?->fileHits, output: $output);
		$this->window         = new ObjectsSearchWindow();
	}//end __construct()

	/**
	 * The schema target over this provider's catalogue, output and scope catalogue.
	 *
	 * Reads the scope catalogue, so it runs after that is set.
	 *
	 * @param ObjectsProviderArms|null $arms The optional arms; their identities win when given.
	 *
	 * @return ObjectsSchemaTarget The schema target.
	 */
	private function schemaTargetFor(?ObjectsProviderArms $arms): ObjectsSchemaTarget {
		return new ObjectsSchemaTarget(
			schemaIds: new SearchableSchemaIds(catalog: $this->catalog, output: $this->output),
			scopeCatalog: $this->scopeCatalog,
			identities: ($arms->identities
				?? new SearchProviderIdentities(
					l10n: $this->output->l10n,
					logger: $this->output->logger,
					claims: $this->scopeCatalog
				)),
			arms: $arms
		);
	}//end schemaTargetFor()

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
		$target = $this->schemaTarget->resolve(query: $query);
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

		return $this->resultPage(hits: ['objects' => $entries, 'files' => []], page: $page);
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

		return $this->resultPage(hits: ['objects' => $entries, 'files' => $files], page: $page);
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
	 * @param array<string, array> $hits The object hits (`objects`), and the file hits after them (`files`),
	 *                                   which do not count toward a full page.
	 * @param ListQuery            $page The requested page
	 *
	 * @psalm-param array{objects: array<int, mixed>, files: array<int, SearchResultEntry>} $hits
	 *
	 * @return SearchResult
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchResult::paginated/complete is standard Nextcloud search pattern
	 */
	private function resultPage(array $hits, ListQuery $page): SearchResult {
		$entries = array_merge($hits['objects'], $hits['files']);
		if (count($hits['objects']) >= $page->limit) {
			return SearchResult::paginated(
				$this->getSectionName(),
				$entries,
				(($page->offset ?? 0) + $page->limit)
			);
		}

		return SearchResult::complete(
			name: $this->getSectionName(),
			entries: $entries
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
	 * The localized provider section name shown in unified search.
	 *
	 * @return string The section title.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	private function getSectionName(): string {
		return $this->output->l10n->t('Open Register Objects');
	}//end getSectionName()

}//end class
