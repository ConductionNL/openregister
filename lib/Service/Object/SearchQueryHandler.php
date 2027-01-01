<?php

/**
 * SearchQueryHandler - Search and Query Operations Handler
 *
 * Handles all search query building, execution, and pagination operations.
 * This handler separates search-related business logic from the main ObjectService,
 * improving code organization and maintainability.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Objects
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-saved-searches-and-search-trails
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use Exception;
use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Service\Search\SearchFieldSchema;
use OCA\OpenRegister\Service\Search\SearchFieldTerms;
use OCA\OpenRegister\Service\SearchMeasurement;
use OCA\OpenRegister\Support\FilterParams;

/**
 * SearchQueryHandler class
 *
 * Handles search query operations including:
 * - Query building and parameter normalization
 * - View-based filtering
 * - Search execution (sync/async/database)
 * - Pagination URL generation
 * - Search trail logging
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Objects
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex search query building and optimization logic
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Query building reads views, schemas, watchers and references
 */
class SearchQueryHandler {

	/**
	 * The parameters that filter on an object's metadata, moved into `@self`.
	 *
	 * @var array<int, string>
	 */
	private const METADATA_FIELDS = [
		'register',
		'schema',
		'uuid',
		'organisation',
		'owner',
		'application',
		'created',
		'updated',
		'deleted',
	];

	/**
	 * Memoized effective search-trail recording mode for this request.
	 *
	 * The recording mode is read from settings once per request instead of
	 * twice per search (getEffectiveRecordingMode() + the enabled check in
	 * logSearchTrail()). Null until the first read. Long-running processes
	 * (CLI) keep the first value for their lifetime, which is acceptable
	 * for a best-effort analytics trail.
	 *
	 * @var string|null
	 */
	private ?string $recordingModeMemo = null;

	/**
	 * In-request buffer of search-trail entries pending persistence.
	 *
	 * Entries accumulate during the request and are flushed after the
	 * response by a shutdown function (mirrors ProcessingLogService's
	 * buffered emission), keeping the INSERT off the hot search path.
	 * The trail is best-effort: losing buffered rows on a fatal is
	 * acceptable.
	 *
	 * @var array<int, array{query: array, measured: SearchMeasurement}>
	 */
	private array $searchTrailBuffer = [];

	/**
	 * Whether the shutdown flush for the trail buffer is registered.
	 *
	 * @var boolean
	 */
	private bool $trailFlushRegistered = false;

	/**
	 * Reads the structural schema facts the parser needs.
	 *
	 * @var SearchSchemaProbe
	 */
	private readonly SearchSchemaProbe $schemaProbe;

	/**
	 * SearchQueryHandler constructor.
	 *
	 * @param SearchQueryHandlerServices $services The schema readers, lenses, term readers and trail services.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		private readonly SearchQueryHandlerServices $services,
	) {
		$this->schemaProbe = new SearchSchemaProbe(schemas: $this->services->schemas);
	}//end __construct()

	/**
	 * Build search query from request parameters
	 *
	 * Converts HTTP request parameters into a structured query array for searchObjectsPaginated.
	 * Handles PHP's dot-to-underscore parameter name conversion, extracts metadata filters,
	 * and separates object field filters from system parameters.
	 *
	 * @param array $requestParams Request parameters from HTTP request.
	 * @param int|string|array|null $register Optional register ID(s) to filter by.
	 * @param int|string|array|null $schema Optional schema ID(s) to filter by.
	 * @param array|null $ids Optional array of object IDs to filter by.
	 *
	 * @return ((int[]|mixed)[]|mixed)[]
	 *
	 * @psalm-return array{'@self': array<string, array<int>|int|mixed>|mixed, _ids?: array|mixed,...}
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function buildSearchQuery(
		array $requestParams,
		int|string|array|null $register = null,
		int|string|array|null $schema = null,
		?array $ids = null,
	): array {
		$parts = $this->scopedParts(requestParams: $requestParams, searched: new SearchedSchema(schema: $schema, register: $register));
		$query = array_merge(['@self' => $parts->self], $this->expandedFilters(filters: $parts->objectFilters, schema: $schema));

		if ($ids !== null) {
			$query['_ids'] = $ids;
		}

		return $this->lenses()->apply(query: $this->mergeSpecialParams(query: $query, special: $parts->special));
	}//end buildSearchQuery()

	/**
	 * The request parameters split into `@self` filters, object filters and special parameters.
	 *
	 * Field terms of `_search` become property filters first, and the register
	 * and schema scope is added to the `@self` filters.
	 *
	 * @param array          $requestParams Request parameters from HTTP request.
	 * @param SearchedSchema $searched      The schema and register searched.
	 *
	 * @return SearchQueryParts The split parameters.
	 */
	private function scopedParts(array $requestParams, SearchedSchema $searched): SearchQueryParts {
		$params = $this->withFieldTerms(
			params: $this->searchableParams(requestParams: $requestParams, searched: $searched),
			searched: $searched
		);
		$scope  = (new SearchScopeFilters(resolver: $this->services->schemas->referenceResolver))
			->forScope(register: $searched->register, schema: $searched->schema);

		return $this->splitSearchParams(params: $params, self: $scope);
	}//end scopedParts()

	/**
	 * Turn the field terms of `_search` (`behandelaar:me`) into property filters.
	 *
	 * Only for a search over one schema: the field names are that schema's. A
	 * name resolves through the technical name and the property's name in the
	 * active language; `me` stands for the caller. A filter given as a
	 * parameter is not overridden: naming it twice is refused.
	 *
	 * @param array<string, mixed> $params   The searchable parameters.
	 * @param SearchedSchema       $searched The schema and register searched.
	 *
	 * @throws SearchTermSyntaxException When a field name is ambiguous or misplaced.
	 *
	 * @return array<string, mixed> The parameters.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function withFieldTerms(array $params, SearchedSchema $searched): array {
		$search = self::fieldSearch(search: ($params['_search'] ?? null));
		if ($search === null || self::searchesOneSchema(schema: $searched->schema) === false) {
			return $params;
		}

		$split  = (new SearchFieldTerms())->split(search: trim($search), schema: $this->fieldSchema(params: $params, searched: $searched));
		$params = $this->withTermFilters(params: $params, filters: $split->filters, search: $search);

		return self::withRemainingSearch(params: $params, remaining: $split->remaining);
	}//end withFieldTerms()

	/**
	 * Add the property filters a search names; a filter also given as a parameter is refused.
	 *
	 * The value `me` stands for the caller (a placeholder no object carries
	 * when nobody is signed in).
	 *
	 * @param array<string, mixed> $params  The searchable parameters.
	 * @param array<string, mixed> $filters The property filters named in the search.
	 * @param string               $search  The search, for the error.
	 *
	 * @throws SearchTermSyntaxException When a filter is named twice.
	 *
	 * @return array<string, mixed> The parameters with the filters.
	 */
	private function withTermFilters(array $params, array $filters, string $search): array {
		$caller = ($this->services->lenses->userSession?->getUser()?->getUID() ?? '__no-field-term-caller__');
		foreach ($filters as $property => $value) {
			if (array_key_exists($property, $params) === true) {
				throw new SearchTermSyntaxException(
					reason: "The field '$property' is named twice",
					position: 1,
					term: $search
				);
			}

			$params[$property] = match (mb_strtolower($value)) { 'me' => $caller, default => $value };
		}

		return $params;
	}//end withTermFilters()

	/**
	 * The searched schema's properties and the active language, for resolving field terms.
	 *
	 * @param array<string, mixed> $params   The search parameters.
	 * @param SearchedSchema       $searched The searched schema and register.
	 *
	 * @return SearchFieldSchema
	 */
	private function fieldSchema(array $params, SearchedSchema $searched): SearchFieldSchema {
		$properties = ($this->schemaProbe->schemaOrNull(reference: $searched->schema, register: $searched->register)?->getProperties() ?? []);

		return new SearchFieldSchema(properties: $properties, language: $this->activeLanguage(params: $params));
	}//end fieldSchema()

	/**
	 * A free-text search that names a field: a string holding a colon.
	 *
	 * @param mixed $search The `_search` parameter.
	 *
	 * @return string|null The search, or null when it names no field.
	 */
	private static function fieldSearch(mixed $search): ?string {
		if (is_string($search) === false || str_contains($search, ':') === false) {
			return null;
		}

		return $search;
	}//end fieldSearch()

	/**
	 * Whether a search targets exactly one schema.
	 *
	 * @param int|string|array|null $schema The schema searched.
	 *
	 * @return bool True for one schema id or slug.
	 */
	private static function searchesOneSchema(int|string|array|null $schema): bool {
		return $schema !== null && is_array($schema) === false;
	}//end searchesOneSchema()

	/**
	 * The parameters with `_search` set to what the field terms left, or without it when nothing is left.
	 *
	 * @param array<string, mixed> $params    The parameters.
	 * @param string               $remaining The free text left.
	 *
	 * @return array<string, mixed> The parameters.
	 */
	private static function withRemainingSearch(array $params, string $remaining): array {
		unset($params['_search']);
		if ($remaining !== '') {
			$params['_search'] = $remaining;
		}

		return $params;
	}//end withRemainingSearch()

	/**
	 * The language field names are read in: `_lang`, else the language the
	 * request asked for (its query or its Accept-Language header), else the
	 * caller's account language.
	 *
	 * @param array<string, mixed> $params The searchable parameters.
	 *
	 * @return string|null The language tag, or null when none is known.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-query-resolves-field-names-through-the-propertys-own-label-req-sqf-005
	 */
	private function activeLanguage(array $params): ?string {
		$lang = ($params['_lang'] ?? null);
		if (is_string($lang) === true && trim($lang) !== '') {
			return trim($lang);
		}

		$requested = $this->requestedLanguage();
		if ($requested !== null) {
			return $requested;
		}

		return $this->services->terms->l10nFactory?->findLanguage(appId: 'openregister');
	}//end activeLanguage()

	/**
	 * The language this request asked for, null when it named none.
	 *
	 * @return string|null The language tag.
	 */
	private function requestedLanguage(): ?string {
		if ($this->services->terms->requestLanguages === null
			|| in_array($this->services->terms->requestLanguages->getRequestedLanguageSource(), ['query', 'header'], true) === false
		) {
			return null;
		}

		$preferred = trim($this->services->terms->requestLanguages->getPreferredLanguage());
		if ($preferred === '') {
			return null;
		}

		return $preferred;
	}//end requestedLanguage()

	/**
	 * The lenses of this request.
	 *
	 * @return SearchLenses The lenses.
	 */
	private function lenses(): SearchLenses {
		return new SearchLenses(userSession: $this->services->lenses->userSession, readHistory: $this->services->lenses->readHistory);
	}//end lenses()

	/**
	 * The request parameters a search can filter on, under their real names.
	 *
	 * @param array          $requestParams The request parameters.
	 * @param SearchedSchema $searched      The schema and register searched.
	 *
	 * @return array The parameters.
	 */
	private function searchableParams(array $requestParams, SearchedSchema $searched): array {
		return $this->filterableParams(
			params: $this->liftBracketFilterUnlessDeclared(
				params: $this->restoreDottedParams(requestParams: $requestParams, searched: $searched),
				searched: $searched
			)
		);
	}//end searchableParams()

	/**
	 * Expand a branch filter into the concepts it stands for.
	 *
	 * `?categorie[branch]=<uri>` becomes `categorie` IN (the branch root plus
	 * every narrower concept under it), walked at query time and bounded by
	 * depth, so moving a concept in the scheme changes what the filter matches
	 * with no reindex anywhere.
	 *
	 * @param array                 $filters The object filters.
	 * @param int|string|array|null $schema  The schema, or schemas, searched.
	 *
	 * @return array The filters.
	 */
	private function expandedFilters(array $filters, int|string|array|null $schema): array {
		if ($this->services->terms->codedFilters === null) {
			return $filters;
		}

		return $this->services->terms->codedFilters->expand(filters: $filters, schemaRef: $schema);
	}//end expandedFilters()

	/**
	 * Undo PHP's dot-to-underscore mangling of parameter names (`@self_register` back to `@self.register`).
	 *
	 * Underscore-prefixed system parameters (`_limit`, `_offset`) stay as they are. A schema served
	 * from an external object source has FLAT, snake_case columns (`product_line`), so for it only
	 * `@…` metadata keys are un-mangled; splitting its column names would silently drop the filter.
	 *
	 * @param array          $requestParams The request parameters.
	 * @param SearchedSchema $searched      The schema and register searched.
	 *
	 * @return array<string, mixed> The parameters with nested paths rebuilt.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function restoreDottedParams(array $requestParams, SearchedSchema $searched): array {
		$keepsUnderscores = $this->schemaProbe->schemaHasObjectSource(schema: $searched->schema, register: $searched->register);

		$tree = new DottedParamTree();
		foreach ($requestParams as $key => $value) {
			if ($this->nestsAtUnderscores(key: $key, keepsUnderscores: $keepsUnderscores) === true) {
				$tree->nest(key: $key, value: $value);
				continue;
			}

			$tree->set(key: $key, value: $value);
		}

		return $tree->params;
	}//end restoreDottedParams()

	/**
	 * Whether the underscores in a parameter name stand for dots PHP mangled.
	 *
	 * @param string $key              The parameter name.
	 * @param bool   $keepsUnderscores Whether the schema's columns are flat snake_case.
	 *
	 * @return bool True when the name nests.
	 */
	private function nestsAtUnderscores(string $key, bool $keepsUnderscores): bool {
		if (str_starts_with(haystack: $key, needle: '_') === true || str_contains($key, '_') === false) {
			return false;
		}

		return ($keepsUnderscores === false || str_starts_with(haystack: $key, needle: '@') === true);
	}//end nestsAtUnderscores()

	/**
	 * Read the bracket spelling `filter[x]=v` as `x=v`, as the aggregation endpoints do (openregister#3611).
	 *
	 * Not for a schema that really declares a `filter` property: there the property filter is meant.
	 *
	 * @param array<string, mixed> $params   The parameters.
	 * @param SearchedSchema       $searched The schema and register searched.
	 *
	 * @return array<string, mixed> The parameters.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function liftBracketFilterUnlessDeclared(array $params, SearchedSchema $searched): array {
		if (is_array($params[FilterParams::FILTER_KEY] ?? null) === true
			&& $this->schemaProbe->schemaDeclaresFilterProperty(schema: $searched->schema, register: $searched->register) === false
		) {
			return FilterParams::liftBracketFilter(params: $params);
		}

		return $params;
	}//end liftBracketFilterUnlessDeclared()

	/**
	 * The parameters without the route and the system parameters that are never filters.
	 *
	 * The access posture goes too: it is the caller's to set, never the request's.
	 *
	 * @param array<string, mixed> $params The parameters.
	 *
	 * @return array<string, mixed> The remaining parameters.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function filterableParams(array $params): array {
		unset($params['_route']);
		foreach ([...FilterParams::OBJECT_SYSTEM_PARAMS, ...FilterParams::ACCESS_POSTURE_PARAMS] as $systemParam) {
			unset($params[$systemParam]);
		}

		return $params;
	}//end filterableParams()

	/**
	 * Sort the parameters into `@self` metadata filters, underscore parameters and object field filters.
	 *
	 * A metadata parameter never overrides the call's own register or schema. An underscore
	 * parameter is kept both as a special parameter and among the object field filters.
	 *
	 * @param array<string, mixed> $params The parameters.
	 * @param array<string, mixed> $self   The call's `@self` filters.
	 *
	 * @return SearchQueryParts The sorted parameters.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function splitSearchParams(array $params, array $self): SearchQueryParts {
		$metadata = array_flip(self::METADATA_FIELDS);

		return new SearchQueryParts(
			self: ($self + array_intersect_key($params, $metadata)),
			special: array_filter($params, static fn (string $key): bool => str_starts_with($key, '_'), ARRAY_FILTER_USE_KEY),
			objectFilters: array_diff_key($params, $metadata)
		);
	}//end splitSearchParams()

	/**
	 * Add the underscore parameters to the query, with `_ids` normalised to an array.
	 *
	 * URL parameters like `_ids=uuid1,uuid2` arrive as one string, but MagicMapper expects an array.
	 *
	 * @param array<string, mixed> $query   The query.
	 * @param array<string, mixed> $special The underscore parameters.
	 *
	 * @return array<string, mixed> The query.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function mergeSpecialParams(array $query, array $special): array {
		if (isset($special['ids']) === true) {
			$query['_ids'] = $special['ids'];
			unset($special['ids']);
		}

		$query = array_merge($query, $special);

		if (isset($query['_ids']) === true && is_string($query['_ids']) === true) {
			$query['_ids'] = array_filter(array_map('trim', explode(',', $query['_ids'])));
		}

		return $query;
	}//end mergeSpecialParams()

	/**
	 * Apply view filters to a query.
	 *
	 * The merge itself lives in {@see ViewScopeApplier}, which owns the
	 * ViewMapper and the fail-closed contract around `$_viewScopeRequired`.
	 * This handler keeps the entry point its callers already use.
	 *
	 * @param array<string, mixed> $query Base query parameters.
	 * @param array<int|string> $viewIds View IDs to apply (can be int or string IDs).
	 * @param bool $_viewScopeRequired Whether the view filter is load-bearing for this
	 *                                 caller, making any failure to apply it fatal.
	 *
	 * @return array<string, mixed> Query with view filters applied
	 *
	 * @throws Exception When `$_viewScopeRequired` is true and a view cannot be applied.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the fail-closed contract, not a mode switch
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function applyViewsToQuery(array $query, array $viewIds, bool $_viewScopeRequired = false): array {
		if ($_viewScopeRequired === true) {
			return $this->services->lenses->viewScope->applyRequired(query: $query, viewIds: $viewIds);
		}

		return $this->services->lenses->viewScope->apply(query: $query, viewIds: $viewIds);
	}//end applyViewsToQuery()

	/**
	 * Buffer a search trail entry for deferred persistence
	 *
	 * Records a search trail entry if search trails are enabled in settings.
	 * The entry is buffered in-request and persisted after the response by a
	 * shutdown function (see flushSearchTrails()), so the trail INSERT never
	 * adds latency to the search itself. The trail is best-effort by
	 * contract: buffered rows lost on a fatal are acceptable.
	 *
	 * @param array<string, mixed> $_query    Search query array.
	 * @param SearchMeasurement    $_measured The result count, total, execution time (ms) and execution type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/search-trail-recording/spec.md
	 */
	public function logSearchTrail(array $_query, SearchMeasurement $_measured): void {
		// Only record when trails are enabled. Reuses the memoized recording
		// mode so the settings are read at most once per request instead of a
		// second time here.
		if ($this->getEffectiveRecordingMode() === 'none') {
			return;
		}

		$this->searchTrailBuffer[] = ['query' => $_query, 'measured' => $_measured];

		$this->deferTrailFlush();
	}//end logSearchTrail()

	/**
	 * Register the deferred flush once per request.
	 *
	 * It runs after the response has been generated, so the write cost is off
	 * the hot path. The callback is a closure because a string method name is
	 * invisible to every static tool: renaming the flush would stop the trails
	 * with no error anywhere.
	 *
	 * @return void
	 */
	private function deferTrailFlush(): void {
		if ($this->trailFlushRegistered === true) {
			return;
		}

		$this->trailFlushRegistered = true;
		register_shutdown_function(
			function (): void {
				$this->flushSearchTrails();
			}
		);
	}//end deferTrailFlush()

	/**
	 * Flush buffered search-trail entries to storage
	 *
	 * Runs as a shutdown function after the response, and may be called
	 * directly (tests, CLI) to force persistence. Fail-soft per entry: a
	 * failed insert is logged and dropped — the trail is best-effort and
	 * must never surface an error to the request.
	 *
	 * @return int Number of entries persisted.
	 *
	 * @spec openspec/specs/search-trail-recording/spec.md
	 */
	public function flushSearchTrails(): int {
		$entries = $this->searchTrailBuffer;

		// Clear the buffer up front so re-entrant calls never double-write.
		$this->searchTrailBuffer = [];

		return count(array_filter($entries, fn (array $entry): bool => $this->persistedTrail(entry: $entry)));
	}//end flushSearchTrails()

	/**
	 * Write one buffered trail, never failing: the trail is best-effort.
	 *
	 * The mapper extracts the search term from query['_search'] into the
	 * search_term column that the popular-terms stats aggregate.
	 *
	 * @param array<string, mixed> $entry The buffered trail.
	 *
	 * @return bool Whether it was written.
	 */
	private function persistedTrail(array $entry): bool {
		try {
			$this->services->trail->searchTrailService->createSearchTrail(
				query: $entry['query'],
				measured: $entry['measured']
			);
			return true;
		} catch (\Throwable $e) {
			$this->warn(message: '[SearchQueryHandler] Failed to record search trail', failure: $e);
			return false;
		}
	}//end persistedTrail()

	/**
	 * Log a failure the search carries on from.
	 *
	 * @param string     $message The log message.
	 * @param \Throwable $failure What went wrong.
	 *
	 * @return void
	 */
	private function warn(string $message, \Throwable $failure): void {
		$this->services->trail->logger->warning(
			message: $message,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'error' => $failure->getMessage(),
			]
		);
	}//end warn()

	/**
	 * Resolve the effective search-trail recording mode.
	 *
	 * Returns 'none' when search trails are disabled (master switch /
	 * back-compat), otherwise the configured `searchTrailRecordingMode`
	 * ('all', '_search', or 'none'; default '_search'). Falls back to
	 * '_search' if settings cannot be read. The resolved mode is memoized
	 * per request so repeated calls (mode gate + logSearchTrail) read the
	 * settings once.
	 *
	 * @return string One of 'all', '_search', 'none'.
	 *
	 * @spec openspec/specs/search-trail-recording/spec.md
	 */
	public function getEffectiveRecordingMode(): string {
		if ($this->recordingModeMemo !== null) {
			return $this->recordingModeMemo;
		}

		$this->recordingModeMemo = $this->resolveRecordingMode();

		return $this->recordingModeMemo;
	}//end getEffectiveRecordingMode()

	/**
	 * Read the recording mode from settings (uncached).
	 *
	 * @return string One of 'all', '_search', 'none'.
	 */
	private function resolveRecordingMode(): string {
		try {
			return $this->recordingModeIn(settings: $this->services->trail->settingsService->getRetentionSettingsOnly());
		} catch (Exception $e) {
			$this->warn(message: '[SearchQueryHandler] Failed to read recording mode, defaulting to _search', failure: $e);
			return '_search';
		}
	}//end resolveRecordingMode()

	/**
	 * The recording mode the retention settings name.
	 *
	 * @param array<string, mixed> $settings The retention settings.
	 *
	 * @return string `all`, `_search` or `none`.
	 */
	private function recordingModeIn(array $settings): string {
		if (($settings['searchTrailsEnabled'] ?? true) === false) {
			return 'none';
		}

		$mode = ($settings['searchTrailRecordingMode'] ?? '_search');
		if (in_array($mode, ['all', '_search', 'none'], true) === true) {
			return $mode;
		}

		return '_search';
	}//end recordingModeIn()
}//end class
