<?php

/**
 * OpenRegister AggregationRunner
 *
 * Loads a schema's `x-openregister-aggregations` annotation, fetches the
 * matched objects via the existing findAll path (RBAC + multi-tenancy
 * still applied), and computes the metric in PHP.
 *
 * v1 trades performance for simplicity: Postgres-native aggregation
 * (GROUP BY) is the fast path; PHP fallback covers non-Postgres setups.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/aggregations-backend-native/spec.md
 * @spec openspec/specs/aggregations-backend-native/spec.md
 * @spec openspec/specs/aggregations-backend-native/spec.md
 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-18
 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Aggregation;

use OCA\OpenRegister\Kernel\Contracts\Core\AdhocAggregationInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnNameTrait;
use OCA\OpenRegister\Db\MagicMapper\ScanAccessResolver;
use OCA\OpenRegister\Db\MagicMapper\ScanListLenses;
use OCA\OpenRegister\Db\MagicMapper\ScanRules;
use OCA\OpenRegister\Db\MagicMapper\ScanSource;
use OCA\OpenRegister\Db\MagicMapper\ScanSubject;
use OCA\OpenRegister\Db\MagicMapper\ScanTable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\AggregateVisibility;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
<<<<<<< HEAD
use OCA\OpenRegister\Service\Object\PreservedListing;
use OCA\OpenRegister\Service\Object\PreservedListLens;
use OCA\OpenRegister\Service\Object\TranslationHandlerInterface;
=======
use OCA\OpenRegister\Service\Object\TranslationHandler;
>>>>>>> origin/main
use OCA\OpenRegister\Service\ObjectSource\DbalAggregationShape;
use OCA\OpenRegister\Service\ObjectSource\DbalMetricRequest;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectRef;
use OCA\OpenRegister\Service\ObjectSource\DbalObjectSourceProvider;
use OCA\OpenRegister\Service\RegisterScopedSchemaResolver;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use OCA\OpenRegister\Db\MagicMapper\NullFilter;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Core\AggregationCacheInterface;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationSlot;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Search\Service\Aggregation\CrossSchemaTarget;
use OCA\OpenRegister\Support\NumericValue;

/**
 * Runs a named aggregation against a schema.
 *
 * `AggValues` exists only to keep the multi-metric `@return` inside the
 * 150-character limit. php-cs-fixer aligns a wrapped `@return` continuation to
 * the column after the type on the first line, so a long shape pushes its own
 * continuation past the limit; naming the repeated inner shape shortens both.
 * The union is deliberately left wrapped rather than joined onto one line —
 * joining it changes what PHPStan resolves and surfaces unrelated pre-existing
 * type debt, which is not this commit's business.
 *
 * @phpstan-type AggValues array<string, int|float|null>
 * @psalm-type AggValues = array<string, int|float|null>
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 *   The runner orchestrates four execution paths (named / cross-schema /
 *   ad-hoc / cached) across three backends (Postgres / MySQL / SQLite +
 *   PHP fallback). The method count rises with each platform-specific
 *   helper; extracting them into a separate class would require passing
 *   the full constructor dependency graph through.
 *
 * @spec openspec/specs/aggregation-api/spec.md
 */
class AggregationRunner implements AggregationRunnerInterface, AdhocAggregationInterface {
	use MagicColumnNameTrait;

	/**
<<<<<<< HEAD
	 * An organisation scope the native SQL cannot render: the boundary has a
	 * branch for the caller's conditional `crossOrganisation` rules.
	 *
	 * @var string
	 */
	private const SCOPE_CROSS_ORGANISATION_BRANCH = 'cross-organisation-branch';
=======
	 * Metrics a `join.select` entry may reduce the joined column with.
	 * Deliberately the same closed vocabulary the rest of the engine
	 * accepts — a join is an aggregation over a second schema, not a new
	 * metric surface. `count_distinct` has no native SQL translation and
	 * bails the whole join to the PHP fallback (see aggregateJoinedSchema()).
	 */
	private const JOIN_SELECT_METRICS = ['count', 'sum', 'avg', 'min', 'max', 'count_distinct'];
>>>>>>> origin/main

	/**
	 * The operators of an operator-map filter the native SQL renders.
	 */
	private const NATIVE_FILTER_OPERATORS = ['in', 'notIn', 'gt', 'gte', 'lt', 'lte', 'ne', NullFilter::ISNULL_OPERATOR];

	/**
	 * Magic-table mapper used for the PHP fallback path.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $magicMapper;

	/**
	 * Register loader.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Schema loader.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * The shared register-scoped schema resolver.
	 *
	 * Built here rather than injected: it is a stateless collaborator over the
	 * `RegisterMapper` + `SchemaMapper` this class already holds, so constructing
	 * it directly keeps every existing unit test — all of which mock those two
	 * mappers — exercising the REAL resolution path instead of a mock of the very
	 * thing under test.
	 *
	 * @var RegisterScopedSchemaResolver
	 */
	private readonly RegisterScopedSchemaResolver $scopedResolver;

	/**
	 * Evaluates derived (`metric: expression`) metrics over the aliases of the
	 * metrics computed alongside them.
	 *
	 * Constructed here rather than injected: it is a pure evaluator with no
	 * collaborators, and adding a required constructor argument would change
	 * the signature every existing caller and test already builds.
	 *
	 * @var MetricExpressionEvaluator
	 */
	private readonly MetricExpressionEvaluator $expressions;

	/**
	 * The operator checks of the PHP filter, built on first use.
	 *
	 * @var array<string, \Closure(mixed, mixed): bool>|null
	 */
	private ?array $operatorChecks = null;

	/**
	 * Permission, organisation-scope, property-RBAC and explicit-reveal checks.
	 *
	 * @var AggregationAccess
	 */
	private readonly AggregationAccess $access;

	/**
	 * The caller: session, active organisation and filter placeholders.
	 *
	 * @var AggregationCaller
	 */
	private readonly AggregationCaller $caller;

	/**
	 * Database connection for the Postgres-native fast path.
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * 60s aggregation result cache.
	 *
	 * @var AggregationCacheInterface
	 */
	private readonly AggregationCacheInterface $cache;

	/**
	 * Resolves translatable group keys to the negotiated language.
	 *
	 * @var TranslationHandlerInterface
	 */
	private readonly TranslationHandlerInterface $translationHandler;

	/**
	 * Request-scoped language negotiation (Accept-Language / _lang).
	 *
	 * @var RequestLanguagesInterface
	 */
	private readonly RequestLanguagesInterface $languageService;

	/**
	 * Optional logger for diagnostics.
	 *
	 * @var LoggerInterface|null
	 */
	private readonly ?LoggerInterface $logger;

	/**
	 * Computes aggregations against an external DBAL register; null disables that path.
	 *
	 * @var DbalObjectSourceProvider|null
	 */
	private readonly ?DbalObjectSourceProvider $dbalSourceProvider;

	/**
	 * The most rows one PHP fallback read hydrates; the native SQL paths are not capped.
	 *
	 * @var integer
	 */
	private readonly int $fallbackRowCap;

	/**
	 * Constructor.
	 *
	 * @param AggregationSources      $sources      The schema catalogue, native SQL connection and DBAL provider.
	 * @param AggregationCacheInterface $cache      60s aggregation result cache.
	 * @param AggregationAccess       $access       Schema RBAC, the organisation boundary, property RBAC and explicit reveal.
	 * @param AggregationCaller       $caller       The session, the active organisation and the placeholder resolver.
	 * @param AggregationPresentation $presentation Group-key translation, language negotiation and the logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-18
	 */
	public function __construct(
		AggregationSources $sources,
		AggregationCacheInterface $cache,
		AggregationAccess $access,
		AggregationCaller $caller,
		AggregationPresentation $presentation,
	) {
		$catalog = $sources->catalog;
		$this->access = $access;
		$this->caller = $caller;
		$this->db = $sources->db;
		$this->cache = $cache;
		$this->translationHandler = $presentation->translationHandler;
		$this->languageService = $presentation->languageService;
		$this->logger = $presentation->logger;
		$this->dbalSourceProvider = $sources->dbalSourceProvider;
		$this->fallbackRowCap = $sources->fallbackRowCap();
		$this->magicMapper    = $catalog->tables();
		$this->registerMapper = $catalog->registers();
		$this->schemaMapper   = $catalog->schemas();
		$this->scopedResolver = new RegisterScopedSchemaResolver(
			registerMapper: $this->registerMapper,
			schemaMapper: $this->schemaMapper
		);
		$this->expressions = new MetricExpressionEvaluator();
	}//end __construct()


	/**
	 * Run the named aggregation on the given (register, schema).
	 *
	 * When the aggregation spec declares a `from` key the call is
	 * transparently delegated to {@see runCrossSchema()}: the named
	 * schema is the aggregation *source*, the current schema supplies
	 * the optional `@self.*` parent-reference values via `$parentRow`.
	 *
	 * @param NamedAggregationRef          $ref     Register, schema and aggregation name, as the request names them.
	 * @param NamedAggregationOptions|null $options The read-gate mode, parent row and narrowing filter; null runs
	 *                                              gated, without a parent row or extra filter. bypassRbac is
	 *                                              true ONLY from non-controller callers that already hold an
	 *                                              authoritative reason to compute the aggregation (report
	 *                                              rendering for a viewer with dashboard read, threshold
	 *                                              listeners reacting to a write event). The extra filter can
	 *                                              add a constraint but never relax a declared scoping one:
	 *                                              see mergeNarrowingFilter().
	 *
	 * @return array{
	 *   name: string,
	 *   metric: string,
	 *   field: ?string,
	 *   value?: int|float|null,
	 *   groups?: array<int, array{key: mixed, value: int|float|null}>
	 * }
	 *
	 * @throws RuntimeException When the schema/aggregation is missing.
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 * @SuppressWarnings(PHPMD.NPathComplexity)
	 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 */
	#[\Override]
	public function run(NamedAggregationRef $ref, ?NamedAggregationOptions $options=null): array {
		$options ??= new NamedAggregationOptions(bypassRbac: false);
		$run = $this->namedRun(ref: $ref->registerSchema(), name: $ref->name);
		$run->bypassRbac  = $options->bypassRbac;
		$run->extraFilter = $options->extraFilter;
		return $this->runNamed(run: $run, parentRow: $options->parentRow);
	}//end run()

	/**
	 * Start a named aggregation run on the schema the register carries.
	 *
	 * REGISTER-SCOPED RESOLUTION. The register is the boundary and is
	 * resolved FIRST; the schema ref is then matched only among the schemas
	 * that register carries. See loadSchemaInRegister().
	 *
	 * @param RegisterSchemaRef $ref  Register and schema slug/uuid/id.
	 * @param string            $name Aggregation name (key in the annotation).
	 *
	 * @return NamedAggregationRun
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function namedRun(RegisterSchemaRef $ref, string $name): NamedAggregationRun {
		$schemaRef = (string) $ref->schema;
		$pair      = $this->loadSchemaInRegister(schemaRef: $schemaRef, registerRef: (string) $ref->register);
		$run       = new NamedAggregationRun(register: $pair['register'], schema: $pair['schema'], name: $name);
		$run->schemaRef = $schemaRef;
		return $run;
	}//end namedRun()

	/**
	 * Gate the run, then compute it intra-schema or, with a `from` key, cross-schema.
	 *
	 * @param NamedAggregationRun  $run       The run, with its bypassRbac and extra filter set.
	 * @param array<string, mixed> $parentRow Parent object's field values for `@self.<field>` references.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function runNamed(NamedAggregationRun $run, array $parentRow): array {
		$run->spec = $this->authorisedSpec(run: $run);
		if ($run->getFromSchema() !== null) {
			return $this->runNamedCrossSchema(run: $run, parentRow: $parentRow);
		}

		return $this->runIntraSchema(run: $run);
	}//end runNamed()

	/**
	 * Gate the run behind READ on the schema, then return the declared spec.
	 *
	 * SECURITY: the gate runs before any native or fallback path (see
	 * mayAggregate(): read, or a declared `list`, or a conditional read rule
	 * the caller qualifies for). NotAuthorizedException maps to HTTP 403 in
	 * AggregationController; a RuntimeException would mask it as 404. The
	 * gate decides WHETHER the caller may aggregate; WHICH rows are counted is
	 * the read rule's row predicate. Internal callers pass `bypassRbac`.
	 *
	 * @param NamedAggregationRun $run The run; its userId is set here.
	 *
	 * @return array<string, mixed> The declared aggregation spec.
	 *
	 * @throws NotAuthorizedException When the caller may not aggregate the schema.
	 * @throws RuntimeException When the schema/aggregation is missing.
	 */
	private function authorisedSpec(NamedAggregationRun $run): array {
		$run->userId = $this->caller->userSession->getUser()?->getUID();
		if ($run->bypassRbac === false && $this->mayAggregate(schema: $run->schema, userId: $run->userId) === false) {
			throw new NotAuthorizedException(
				message: sprintf('You do not have permission to aggregate schema "%s".', $run->schemaRef)
			);
		}

		return $this->declaredSpec(run: $run);
	}//end authorisedSpec()

	/**
	 * The spec the schema declares under the run's name.
	 *
	 * @param NamedAggregationRun $run The run.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws RuntimeException When the schema/aggregation is missing.
	 */
	private function declaredSpec(NamedAggregationRun $run): array {
		$annotation = $this->getAnnotation(schema: $run->schema);
		if ($annotation === null) {
			throw new RuntimeException(
				sprintf('Schema "%s" does not declare x-openregister-aggregations.', $run->schemaRef)
			);
		}

		if (isset($annotation[$run->name]) === false || is_array($annotation[$run->name]) === false) {
			throw new RuntimeException(sprintf('Aggregation "%s" is not declared on this schema.', $run->name));
		}

		// A `schema` key naming another schema counts that schema, as `from`
		// does; one naming this schema stays intra-schema. The validator reads
		// it the same way (aggregation-dialect-repair, Fix 1).
		return (new CrossSchemaTarget())->resolve(
			spec: $annotation[$run->name],
			ownNames: [$run->schema->getSlug(), $run->schema->getTitle()]
		);
	}//end declaredSpec()

	/**
	 * Delegate a spec that declares `from` to runCrossSchema(), after the gates of run().
	 *
	 * @param NamedAggregationRun  $run       The run.
	 * @param array<string, mixed> $parentRow Parent values for `@self.<field>` references.
	 *
	 * @return array<string, mixed>
	 */
	private function runNamedCrossSchema(NamedAggregationRun $run, array $parentRow): array {
		return $this->runCrossSchema(run: $run, parentRow: $parentRow);
	}//end runNamedCrossSchema()

	/**
	 * Run an intra-schema spec: guards, filter, cache, then native or PHP fallback.
	 *
	 * @param NamedAggregationRun $run The run.
	 *
	 * @return array<string, mixed>
	 */
	private function runIntraSchema(NamedAggregationRun $run): array {
		$this->guardTouchedFields(run: $run);
		$this->resolveRunFilter(run: $run);
		$run->cacheKey = $this->namedCacheKey(run: $run);
		$cached = $this->cachedNamedResult(run: $run);
		if ($cached !== null) {
			return $cached;
		}

		return ($this->nativeNamedResult(run: $run) ?? $this->fallbackNamedResult(run: $run));
	}//end runIntraSchema()

	/**
	 * Refuse a run that touches a property the caller may not see.
	 *
	 * The schema gate is row access; a SUM over a property nobody may read IS
	 * that property's total, and groupBy keys are its distinct values. The
	 * explicit-reveal guards hold with `bypassRbac` too: a bypassing caller
	 * stores or shows the figure for somebody else. A narrowing filter on an
	 * explicit-reveal property is an oracle.
	 *
	 * @param NamedAggregationRun $run The run.
	 *
	 * @return void
	 */
	private function guardTouchedFields(NamedAggregationRun $run): void {
		$touched = array_merge(
			$run->getFieldNames(),
			$this->groupByFields(groupBy: $run->getGroupBy()),
			$this->metricFields(metrics: $run->getMetrics())
		);
		$this->assertNoExplicitValues(schema: $run->schema, fields: $touched);
		$this->assertNoExplicitFilter(schema: $run->schema, filter: $run->extraFilter);
		if ($run->bypassRbac === false) {
			$this->assertFieldsAreReadable(schema: $run->schema, fields: $touched);
		}
	}//end guardTouchedFields()

	/**
	 * Resolve the declared filter and merge the caller's narrowing into it.
	 *
	 * A caller may ADD constraints and never relax one (see
	 * mergeNarrowingFilter()). The applied extra filter is taken from the
	 * merge result, not the request, so a dropped key is not forwarded to
	 * the join.
	 *
	 * @param NamedAggregationRun $run The run; filter and appliedExtraFilter are set here.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-a-boolean-filter-counts-what-the-list-endpoint-counts
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BooleanFilterValues is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function resolveRunFilter(NamedAggregationRun $run): void {
		$declared = $this->caller->placeholders->resolveArray($run->getDeclaredFilter());
		$run->filter = BooleanFilterValues::read(
			filter: $this->mergeNarrowingFilter(
				declared: $declared,
				narrowing: new RequestedNarrowing(constraints: $run->extraFilter, aggregation: $run->name)
			),
			schema: $run->schema
		);
		$run->appliedExtraFilter = array_diff_key($run->filter, $declared);
	}//end resolveRunFilter()

	/**
	 * The cache key of a run.
	 *
	 * SECURITY: the key MUST include userId and the active organisation, or two
	 * callers with different RBAC verdicts read each other's results. `metrics`,
	 * `groupBy` and `join` change which figures and which rows the result holds.
	 *
	 * @param NamedAggregationRun $run The run.
	 *
	 * @return array<string, mixed>
	 */
	private function namedCacheKey(NamedAggregationRun $run): array {
		$activeOrg = $this->caller->organisationService->getActiveOrganisation();
		return [
			'metric' => $run->getMetric(),
			'metrics' => $run->getMetrics(),
			'field' => $run->getField(),
			'filter' => $run->filter,
			'groupBy' => $run->getGroupBy(),
			'join' => $run->getJoin(),
			'userId' => $run->userId,
			'org' => $activeOrg?->getUuid(),
		];
	}//end namedCacheKey()

	/**
	 * The cached result of a run, projected, or null on a miss.
	 *
	 * @param NamedAggregationRun $run The run.
	 *
	 * @return array<string, mixed>|null
	 */
	private function cachedNamedResult(NamedAggregationRun $run): ?array {
		$cached = $this->cache->get(
			slot: new AggregationSlot(
				registerSlug: (string)$run->register->getSlug(),
				schemaSlug: (string)$run->schema->getSlug(),
				name: $run->name,
				filter: $run->cacheKey
			)
		);
		if ($cached === null) {
			return null;
		}

		$cached['cached'] = true;
		return $this->projectNamedGroupKeys(run: $run, envelope: $cached);
	}//end cachedNamedResult()

	/**
	 * Store a run's result and return it with translatable group keys projected.
	 *
	 * The cache holds the raw, language-agnostic group keys.
	 *
	 * @param NamedAggregationRun  $run    The run.
	 * @param array<string, mixed> $result The computed envelope.
	 *
	 * @return array<string, mixed>
	 */
	private function storeNamedResult(NamedAggregationRun $run, array $result): array {
		$this->cache->set(
			slot: new AggregationSlot(
				registerSlug: (string)$run->register->getSlug(),
				schemaSlug: (string)$run->schema->getSlug(),
				name: $run->name,
				filter: $run->cacheKey
			),
			result: $result
		);
		return $this->projectNamedGroupKeys(run: $run, envelope: $result);
	}//end storeNamedResult()

	/**
	 * Project translatable group keys of a run's envelope.
	 *
	 * @param NamedAggregationRun  $run      The run.
	 * @param array<string, mixed> $envelope The envelope.
	 *
	 * @return array<string, mixed>
	 */
	private function projectNamedGroupKeys(NamedAggregationRun $run, array $envelope): array {
		return $this->projectTranslatableGroupKeys(
			envelope: $envelope,
			grouping: new ResultGrouping(
				table: new RegisterSchema(register: $run->register, schema: $run->schema),
				groupBy: $run->getGroupByArg()
			)
		);
	}//end projectNamedGroupKeys()

	/**
	 * The native result of a run, or null when the query shape has no native path.
	 *
	 * Native aggregates run over the full set, so `truncated` is always false.
	 *
	 * @param NamedAggregationRun $run The run.
	 *
	 * @return array<string, mixed>|null
	 */
	private function nativeNamedResult(NamedAggregationRun $run): ?array {
		$native = $this->tryNamedNative(run: $run);
		if ($native === null) {
			return null;
		}

		$run->groupFields = $this->resolveGroupFields(groupBy: $run->getGroupBy());
		$result = $this->applyNamedJoin(run: $run, envelope: $run->envelope(backend: 'postgres') + $native);
		return $this->storeNamedResult(run: $run, result: $result);
	}//end nativeNamedResult()

	/**
	 * Try the native fast path for a run.
	 *
	 * @param NamedAggregationRun $run The run.
	 *
	 * @return array<string, mixed>|null
	 */
	private function tryNamedNative(NamedAggregationRun $run): ?array {
		return $this->tryNativeWithSpec(
			request: new NativeAggregationRequest(
				register: $run->register,
				schema: $run->schema,
				spec: $this->namedNativeSpec(run: $run)
			)
		);
	}//end tryNamedNative()

	/**
	 * The native-path spec of a named run: its metric, field, filter,
	 * grouping and metrics, and whether row RBAC applies.
	 *
	 * @param NamedAggregationRun $run The run.
	 *
	 * @return array<string, mixed>
	 */
	private function namedNativeSpec(NamedAggregationRun $run): array {
		return [
			'metric'  => $run->getMetric(),
			'field'   => $run->getStringField(),
			'filter'  => $run->filter,
			'groupBy' => $run->getGroupByArg(),
			'metrics' => $run->getMetrics(),
			'rowRbac' => $run->bypassRbac === false,
		];
	}//end namedNativeSpec()

	/**
	 * Attach the run's join to an envelope.
	 *
	 * @param NamedAggregationRun  $run      The run.
	 * @param array<string, mixed> $envelope The envelope.
	 *
	 * @return array<string, mixed>
	 */
	private function applyNamedJoin(NamedAggregationRun $run, array $envelope): array {
		return $this->applyJoin(run: $run, envelope: $envelope);
	}//end applyNamedJoin()

	/**
	 * Compute a run in PHP over the capped table read.
	 *
	 * A groupBy on a joined-schema field is projected onto each row first (see
	 * projectJoinedGroupFields()); applyJoin() runs after grouping and cannot.
	 *
	 * @param NamedAggregationRun $run The run.
	 *
	 * @return array<string, mixed>
	 */
	private function fallbackNamedResult(NamedAggregationRun $run): array {
		$rows = $this->fallbackNamedRows(run: $run);
		$result = $run->envelope(backend: 'php-fallback');
		$rows = $this->projectJoinedGroupFields(run: $run, rows: $rows);
		$result += $this->namedFigures(run: $run, rows: $rows);
		return $this->storeNamedResult(run: $run, result: $this->finishNamedJoin(run: $run, result: $result));
	}//end fallbackNamedResult()

	/**
	 * Read the run's rows, capped at the administered fallback row cap, and post-filter them.
	 *
	 * The cap bounds the per-request memory a caller can force by varying a
	 * filter; a capped read marks the run `truncated`.
	 *
	 * @param NamedAggregationRun $run The run; truncated is set here.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function fallbackNamedRows(NamedAggregationRun $run): array {
		$objects = $this->magicMapper->findAllInRegisterSchemaTable(
			table: new RegisterSchema(register: $run->register, schema: $run->schema),
			listing: new ListQuery(limit: $this->fallbackRowCap)
		);
		$run->truncated = count($objects) >= $this->fallbackRowCap;
		$values = new FallbackRowValues();
		$rows   = [];
		foreach ($objects as $entity) {
			$rows[] = $values->row(entity: $entity, filter: $run->filter);
		}

		return $this->applyFilter(rows: $rows, filter: $run->filter);
	}//end fallbackNamedRows()

	/**
	 * The figures of a run over its rows: `groups`, `values` or `value`.
	 *
	 * Ungrouped multi-metric yields `values` (a map), single-metric `value`.
	 *
	 * @param NamedAggregationRun              $run  The run.
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, mixed>
	 */
	private function namedFigures(NamedAggregationRun $run, array $rows): array {
		$metrics = $run->getMetrics();
		if (count($run->groupFields) > 0) {
			return ['groups' => $this->namedGroupedFigures(run: $run, rows: $rows)];
		}

		if ($metrics !== null && count($metrics) > 1) {
			return ['values' => $this->computeMetrics(rows: $rows, metrics: $metrics)];
		}

		return ['value' => $this->computeMetric(rows: $rows, aggregation: new RowAggregation(metric: $run->getMetric(), field: $run->getField()))];
	}//end namedFigures()

	/**
	 * The groups of a grouped named run: its metric (or metrics) per group.
	 *
	 * @param NamedAggregationRun              $run  The run, with group fields.
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function namedGroupedFigures(NamedAggregationRun $run, array $rows): array {
		return $this->computeGrouped(
			rows: $rows,
			aggregation: new RowAggregation(
				metric: $run->getMetric(),
				field: $run->getField(),
				groupFields: $run->groupFields,
				metrics: $run->getMetrics()
			)
		);
	}//end namedGroupedFigures()

	/**
	 * Attach the join, or mark it spent when the grouping consumed it.
	 *
	 * After projection the group key IS the joined dimension, so
	 * mergeJoinedValues() would hang a map of nulls on every group.
	 *
	 * @param NamedAggregationRun  $run    The run.
	 * @param array<string, mixed> $result The envelope with its figures.
	 *
	 * @return array<string, mixed>
	 */
	private function finishNamedJoin(NamedAggregationRun $run, array $result): array {
		if ($run->joinConsumed === false) {
			return $this->applyNamedJoin(run: $run, envelope: $result);
		}

		$result['join'] = [
			'through' => (string)($run->getJoinArg()['through'] ?? ''),
			'consumedForGrouping' => true,
		];
		return $result;
	}//end finishNamedJoin()

	/**
	 * Execute an ad-hoc aggregation query — REST + GraphQL entry point.
	 *
	 * Where {@see run()} loads a named aggregation from the schema's
	 * `x-openregister-aggregations` annotation and executes it, this
	 * method takes a fully-built `AggregationQuery` value object from
	 * the caller (the REST `/aggregate/timeseries` controller or the
	 * GraphQL `groupBy` resolver) and runs it directly against the
	 * register/schema's magic table.
	 *
	 * The execution pipeline is the same as `run()`:
	 *
	 * 1. RBAC gate via mayAggregate() (read, a declared list, or a
	 *    conditional read rule), then the read rule's row predicate.
	 * 2. Read-through cache lookup via `AggregationCache::get()` on the ad-hoc slot —
	 *    cache key derives from `sha1(json_encode($query->toArray()))`
	 *    prefixed with `adhoc:`. 60 s TTL. Invalidated on every
	 *    object lifecycle event by `AggregationCacheInvalidationListener`.
	 * 3. Postgres / MySQL / SQLite native fast path via
	 *    `tryNativeWithSpec()` — picks the matching bucketing
	 *    expression (`date_trunc` / `DATE_FORMAT` / `strftime`).
	 * 4. PHP fallback bucketing when the native path returns null
	 *    (unrecognised engine, table miss, etc).
	 *
	 * Field allow-listing (only declared schema properties + the
	 * `_created/_updated/_deleted_at` magic-table metadata cols) is
	 * the caller's responsibility (REST controller / GraphQL resolver)
	 * because the relevant 400-error message lives at that layer.
	 *
	 * @param Register $register The register the schema belongs to.
	 * @param Schema $schema The schema being aggregated.
	 * @param AggregationQuery $query The fully-validated query value object.
	 * @param bool $bypassRbac Internal-system mode, as run() has it: skip the read gate.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Internal-mode toggle, as on run().
	 *
	 * @return array<string, mixed> Either `{value, backend, cached}` (ungrouped)
	 *                              or `{groups, backend, cached}` (grouped /
	 *                              time-bucketed). `cached` flips to `true`
	 *                              on the second identical request within
	 *                              the 60 s TTL window.
	 *
	 * @throws NotAuthorizedException When the caller may not read the schema.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)
	 *   `AggregationQuery::create()` is a fail-fast static factory.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 */
	public function runAdhoc(
		Register $register,
		Schema $schema,
		AggregationQuery $query,
		bool $bypassRbac=false,
	): array {
		$this->gateAdhoc(schema: $schema, bypassRbac: $bypassRbac);
		$this->assertAdhocRevealsNothing(schema: $schema, query: $query);
		if ($bypassRbac === false) {
			$this->assertFieldsAreReadable(schema: $schema, fields: $this->adhocFields(query: $query));
		}

		$run = new AdhocAggregationRun(
			register: $register,
			schema: $schema,
			query: $query,
			resolvedQuery: $this->resolveAdhocQuery(query: $query, schema: $schema),
			bypassRbac: $bypassRbac
		);

		// The cache stores RAW group keys (the cache key is language-
		// agnostic), so translatable keys must be projected on every
		// read, including cache hits.
		return $this->projectTranslatableGroupKeys(
			envelope: $this->adhocEnvelope(run: $run),
			grouping: new ResultGrouping(
				table: new RegisterSchema(register: $register, schema: $schema),
				groupBy: $query->groupBy
			)
		);
	}//end runAdhoc()

	/**
	 * The raw envelope of an ad-hoc run: cached for a caller, computed afresh for the system.
	 *
	 * Not cached for an internal-system call: the cache key is scoped by the
	 * caller (uid + organisation), not by bypassRbac, so a figure over every
	 * row would be served to the same caller's narrower question, and a
	 * narrower cached figure to the system's.
	 *
	 * @param AdhocAggregationRun $run The resolved ad-hoc run.
	 *
	 * @return array<string, mixed> The envelope, with raw group keys.
	 */
	private function adhocEnvelope(AdhocAggregationRun $run): array {
		if ($run->bypassRbac === true) {
			return $this->computeAdhocEnvelope(run: $run);
		}

		$envelope = $this->cachedAdhocEnvelope(run: $run);
		if ($envelope !== null) {
			return $envelope;
		}

		return $this->storeAdhocEnvelope(run: $run, envelope: $this->computeAdhocEnvelope(run: $run));
	}//end adhocEnvelope()

	/**
	 * RBAC gate of runAdhoc() — identical predicate to run().
	 *
	 * Including run()'s internal-system mode (a materialised
	 * aggregate-reference is the schema author's derived value, resolved
	 * whoever saves).
	 *
	 * @param Schema $schema     The schema being aggregated.
	 * @param bool   $bypassRbac Internal-system mode: skip the read gate.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the caller may not read the schema.
	 */
	private function gateAdhoc(Schema $schema, bool $bypassRbac): void {
		$userId = $this->caller->userSession->getUser()?->getUID();
		if ($bypassRbac === false && $this->mayAggregate(schema: $schema, userId: $userId) === false) {
			throw new NotAuthorizedException(
				message: sprintf(
					'You do not have permission to aggregate schema "%s".',
					(string)$schema->getSlug()
				)
			);
		}
	}//end gateAdhoc()

	/**
	 * Refuse an ad-hoc query that would expose an explicit-reveal value.
	 *
	 * An explicit-reveal value leaves only as its mask, so the ad-hoc path
	 * may neither group on it (a bucket key is the value), take a min or max
	 * of it, nor filter on it. With `$bypassRbac` too: a materialised
	 * aggregate (AggregateReferenceResolver) stores the figure on another
	 * object, in clear.
	 *
	 * @param Schema           $schema The schema being aggregated.
	 * @param AggregationQuery $query  The caller's query.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the query reads an explicit-reveal property.
	 */
	private function assertAdhocRevealsNothing(Schema $schema, AggregationQuery $query): void {
		$this->assertNoExplicitValues(schema: $schema, fields: $this->adhocFields(query: $query));
		$this->assertNoExplicitFilter(schema: $schema, filter: $query->filter);
	}//end assertAdhocRevealsNothing()

	/**
	 * Every property an ad-hoc query reads: its field, its group-by fields and its metric fields.
	 *
	 * @param AggregationQuery $query The caller's query.
	 *
	 * @return array<int, string>
	 */
	private function adhocFields(AggregationQuery $query): array {
		return array_merge(
			[(string)$query->field],
			$this->groupByFields(groupBy: $query->groupBy),
			$this->metricFields(metrics: $query->metrics)
		);
	}//end adhocFields()

	/**
	 * The query with placeholders inside its filter resolved.
	 *
	 * Resolves e.g. $now, $startOfMonth so the native SQL path can bind
	 * concrete values, and reads the query-string spellings of a boolean
	 * property's value as booleans (BooleanFilterValues). The resolved filter
	 * feeds both the cache key and the SQL bindings.
	 *
	 * @param AggregationQuery $query  The caller's query.
	 * @param Schema           $schema The schema the query runs over.
	 *
	 * @return AggregationQuery
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-a-boolean-filter-counts-what-the-list-endpoint-counts
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BooleanFilterValues is a stateless helper over its arguments; there is nothing to inject.
	 * AggregationQuery is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function resolveAdhocQuery(AggregationQuery $query, Schema $schema): AggregationQuery {
		return AggregationQuery::create(
			metric: $query->metric,
			field: $query->field,
			filter: BooleanFilterValues::read(filter: $this->caller->placeholders->resolveArray($query->filter), schema: $schema),
			layout: $query->layout()
		);
	}//end resolveAdhocQuery()

	/**
	 * The cached envelope for this query, flagged as cached, or null on a miss.
	 *
	 * Read-through cache. Identical query + filter + RBAC scope → same cache
	 * key → 60 s TTL hit. Invalidation is event-driven via
	 * AggregationCacheInvalidationListener which evicts the entire
	 * `openregister_aggregations` cache on every object-write event.
	 *
	 * @param AdhocAggregationRun $run The ad-hoc run.
	 *
	 * @return array<string, mixed>|null
	 */
	private function cachedAdhocEnvelope(AdhocAggregationRun $run): ?array {
		$cached = $this->cache->get(slot: $this->adhocSlot(run: $run));
		if ($cached !== null) {
			$cached['cached'] = true;
		}

		return $cached;
	}//end cachedAdhocEnvelope()

	/**
	 * Store the envelope under this query's cache key and return it.
	 *
	 * The RAW (un-projected) group keys are cached — the cache key does not
	 * encode the negotiated language, so language projection must happen
	 * after the cache boundary on every read.
	 *
	 * @param AdhocAggregationRun  $run      The ad-hoc run.
	 * @param array<string, mixed> $envelope The computed envelope.
	 *
	 * @return array<string, mixed>
	 */
	private function storeAdhocEnvelope(AdhocAggregationRun $run, array $envelope): array {
		$this->cache->set(slot: $this->adhocSlot(run: $run), result: $envelope);
		return $envelope;
	}//end storeAdhocEnvelope()

	/**
	 * The cache slot of an ad-hoc run: its register and schema slugs and a hash of its resolved query.
	 *
	 * @param AdhocAggregationRun $run The ad-hoc run.
	 *
	 * @return AggregationSlot
	 */
	private function adhocSlot(AdhocAggregationRun $run): AggregationSlot {
		$table = new RegisterSchemaRef(
			register: (string)$run->register->getSlug(),
			schema: (string)$run->schema->getSlug()
		);
		return AggregationSlot::fromAdhocQuery(table: $table, query: $run->resolvedQuery);
	}//end adhocSlot()

	/**
	 * Compute the envelope: DBAL source, then native SQL, then the PHP bucketer.
	 *
	 * @param AdhocAggregationRun $run The ad-hoc run.
	 *
	 * @return array<string, mixed>
	 */
	private function computeAdhocEnvelope(AdhocAggregationRun $run): array {
		// External (DBAL virtual) register: the object rows live in an
		// external database, not the magic table, so the native + PHP paths
		// below would aggregate an empty magic table and return 0.
		$envelope = $this->dbalAdhocEnvelope(run: $run);
		if ($envelope === null) {
			$envelope = $this->nativeAdhocEnvelope(run: $run);
		}

		// PHP fallback path. Pull the RBAC-filtered row set + bucket in
		// PHP. Correctness path; the native paths are the production target.
		if ($envelope === null) {
			$envelope = $this->bucketInPhp(run: $run);
		}

		return $envelope;
	}//end computeAdhocEnvelope()

	/**
	 * The DBAL object-source envelope, or null when the schema is not DBAL-sourced.
	 *
	 * Delegates to the DBAL object-source provider, which computes the metric
	 * live in the external DB with the same table/column resolution the reads
	 * use. Null also when the query shape is unsupported.
	 *
	 * @param AdhocAggregationRun $run The ad-hoc run.
	 *
	 * @return array<string, mixed>|null
	 */
	private function dbalAdhocEnvelope(AdhocAggregationRun $run): ?array {
		$dbal = $this->tryDbalAggregation(run: $run);
		if ($dbal === null) {
			return null;
		}

		return [
			'backend' => 'dbal-source',
			'cached' => false,
		] + $dbal;
	}//end dbalAdhocEnvelope()

	/**
	 * The native SQL envelope, or null to fall through to the PHP bucketer.
	 *
	 * The runner detects the database platform and emits the matching native
	 * bucketing expression (date_trunc / DATE_FORMAT / strftime). Null on
	 * unsupported query shapes or unrecognised engines.
	 *
	 * @param AdhocAggregationRun $run The ad-hoc run.
	 *
	 * @return array<string, mixed>|null
	 */
	private function nativeAdhocEnvelope(AdhocAggregationRun $run): ?array {
		$native = $this->tryNativeWithSpec(request: $this->adhocNativeRequest(run: $run));
		if ($native === null) {
			return null;
		}

		return [
			'backend' => $this->detectDatabasePlatform(),
			'cached' => false,
		] + $native;
	}//end nativeAdhocEnvelope()

	/**
	 * The native-path request of an ad-hoc run: its register and schema with
	 * the run's native spec.
	 *
	 * @param AdhocAggregationRun $run The resolved ad-hoc run.
	 *
	 * @return NativeAggregationRequest
	 */
	private function adhocNativeRequest(AdhocAggregationRun $run): NativeAggregationRequest {
		return new NativeAggregationRequest(
			register: $run->register,
			schema: $run->schema,
			spec: $this->adhocNativeSpec(run: $run)
		);
	}//end adhocNativeRequest()

	/**
	 * The native-path spec of an ad-hoc run: its query's metric, field,
	 * grouping and bucketing, the resolved filter, and whether row RBAC
	 * applies.
	 *
	 * @param AdhocAggregationRun $run The ad-hoc run.
	 *
	 * @return array<string, mixed>
	 */
	private function adhocNativeSpec(AdhocAggregationRun $run): array {
		$query = $run->query;

		return [
			'metric'     => $query->metric,
			'field'      => $query->field,
			'filter'     => $run->resolvedQuery->filter,
			'groupBy'    => $query->groupBy,
			'dateBucket' => $query->dateBucket,
			'metrics'    => $query->getMetrics(),
			'cumulative' => $query->cumulative,
			'rowRbac'    => $run->bypassRbac === false,
		];
	}//end adhocNativeSpec()

	/**
	 * Delegate an ad-hoc aggregation to the DBAL object-source provider when
	 * the schema is backed by an external database (`x-openregister-object-source`
	 * provider `dbal-source`). Returns the `{value}` / `{groups}` fragment, or
	 * null when the schema is not DBAL-sourced, the provider is unavailable, or
	 * the provider cannot serve the query shape (→ caller falls through to the
	 * magic-table native / PHP paths).
	 *
	 * A provider-side failure (unreachable DB / query error) is swallowed to
	 * null here rather than propagated: the aggregation endpoints should
	 * degrade to an empty widget, never 500 the dashboard.
	 *
	 * @param AdhocAggregationRun $run The ad-hoc run; its resolved query is sent.
	 *
	 * @return array<string, mixed>|null The result fragment, or null to fall through.
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function tryDbalAggregation(AdhocAggregationRun $run): ?array {
		if ($this->dbalSourceProvider === null) {
			return null;
		}

		// Multi-metric requests aren't supported by the DBAL provider's
		// single-metric aggregateMetric() signature. Fall through to the
		// magic-table native / PHP paths below, which do support it.
		$query = $run->resolvedQuery;
		if ($query->isMultiMetric() === true) {
			return null;
		}

		$config = $this->dbalSourceConfig(schema: $run->schema);
		if ($config === null) {
			return null;
		}

		return $this->dbalAggregate(run: $run, config: $config);
	}//end tryDbalAggregation()

	/**
	 * Aggregate through the DBAL provider; a provider failure is logged and answers null.
	 *
	 * @param AdhocAggregationRun $run    The ad-hoc run; its resolved query is sent.
	 * @param array<mixed>        $config The schema's `dbal-source` config.
	 *
	 * @return array<string, mixed>|null The result fragment, or null to fall through.
	 */
	private function dbalAggregate(AdhocAggregationRun $run, array $config): ?array {
		try {
			return $this->dbalProviderAggregate(run: $run, config: $config);
		} catch (\Throwable $e) {
			$this->logger?->warning(
				'[AggregationRunner] DBAL aggregation failed for schema "' . ((string)$run->schema->getSlug()) . '": ' . $e->getMessage()
			);
			return null;
		}
	}//end dbalAggregate()

	/**
	 * The DBAL provider's aggregate of the run's resolved query.
	 *
	 * @param AdhocAggregationRun $run    The ad-hoc run; its resolved query is sent.
	 * @param array<mixed>        $config The schema's `dbal-source` config.
	 *
	 * @return array<string, mixed>|null The result fragment.
	 */
	private function dbalProviderAggregate(AdhocAggregationRun $run, array $config): ?array {
		$query = $run->resolvedQuery;
		return $this->dbalSourceProvider->aggregateMetric(
			ref: new DbalObjectRef(register: $run->register, schema: $run->schema, config: $config),
			request: new DbalMetricRequest(
				metric: $query->metric,
				field: $query->field,
				filter: $query->filter,
				shape: new DbalAggregationShape(groupBy: $query->groupBy, dateBucket: $query->dateBucket)
			)
		);
	}//end dbalProviderAggregate()

	/**
	 * The `dbal-source` object-source config of a schema, or null when it has none.
	 *
	 * @param Schema $schema The schema being aggregated.
	 *
	 * @return array<mixed>|null
	 *
	 * @spec openspec/specs/dbal-virtual-registers/spec.md
	 */
	private function dbalSourceConfig(Schema $schema): ?array {
		$objectSource = self::declaredObjectSource(schema: $schema);
		if ($objectSource === null
			|| (string)($objectSource['provider'] ?? '') !== 'dbal-source'
		) {
			return null;
		}

		$config = ($objectSource['config'] ?? []);
		if (is_array($config) === false) {
			return null;
		}

		return $config;
	}//end dbalSourceConfig()

	/**
	 * The `x-openregister-object-source` block of a schema's configuration, when it is a map.
	 *
	 * @param Schema $schema The schema being aggregated.
	 *
	 * @return array<mixed>|null
	 */
	private static function declaredObjectSource(Schema $schema): ?array {
		$configuration = $schema->getConfiguration();
		if (is_array($configuration) === false) {
			return null;
		}

		$objectSource = ($configuration['x-openregister-object-source'] ?? null);
		if (is_array($objectSource) === false) {
			return null;
		}

		return $objectSource;
	}//end declaredObjectSource()

	/**
	 * Project translatable group keys in a grouped-aggregation envelope to
	 * the negotiated display language.
	 *
	 * `GET /api/objects/aggregations/{register}/{schema}/grouped` groups on
	 * one or more fields via SQL `GROUP BY` (native path) or PHP bucketing
	 * (fallback). When a grouped field is `translatable: true`, the stored
	 * value is a language-keyed map (e.g. `{"nl":"Foo","en":"Bar"}`), so the
	 * group key comes back as the raw map (native: a JSON string; PHP: an
	 * associative array) instead of the single projected string a normal
	 * read returns.
	 *
	 * This projects each such key to the caller's negotiated language,
	 * reusing {@see TranslationHandlerInterface::resolveTranslationsForRender()} for
	 * the language chain / fallback logic rather than reimplementing it.
	 *
	 * Both group-row shapes are handled, and BOTH must be — a composite
	 * groupBy emits `keys: {fieldA: ..., fieldB: ...}` and never a scalar
	 * `key`, so a guard written for the single-field shape alone silently
	 * skips projection for every multi-field aggregation and hands the
	 * caller raw language maps:
	 * - single-field: the scalar `key` is projected;
	 * - multi-field: EVERY translatable member of the `keys` map is
	 *   projected, each against its own field name; non-translatable
	 *   members are left byte-for-byte unchanged.
	 *
	 * No-op when:
	 * - the envelope carries no `groups`;
	 * - the groupBy spec names no fields;
	 * - NO grouped field is translatable on the schema;
	 * - `?_translations=all` is requested (keys are returned verbatim).
	 *
	 * @param array<string, mixed> $envelope The aggregation result envelope.
	 * @param ResultGrouping       $grouping The register (language config), schema and group spec.
	 *
	 * @return array<string, mixed> The envelope with translatable group keys projected.
	 *
	 * The method is a chain of cheap short-circuit guards (no groups /
	 * no groupBy field / nothing translatable / _translations=all) before
	 * the projection, which TranslatableGroupKeyProjection carries out.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function projectTranslatableGroupKeys(array $envelope, ResultGrouping $grouping): array {
		if (isset($envelope['groups']) === false || is_array($envelope['groups']) === false) {
			return $envelope;
		}

		$translatableGroups = $this->translatableGroupFields(schema: $grouping->table->schema, groupBy: $grouping->groupBy);
		if (count($translatableGroups) === 0) {
			return $envelope;
		}

		// `?_translations=all` returns keys verbatim.
		if ($this->languageService->shouldReturnAllTranslations() === true) {
			return $envelope;
		}

		$projection = $this->translatableProjection(table: $grouping->table, translatableFields: $translatableGroups);
		$envelope['groups'] = $projection->projectGroups(groups: $envelope['groups']);
		return $envelope;
	}//end projectTranslatableGroupKeys()

	/**
	 * The projection that rewrites a table's translatable group keys into the
	 * caller's language.
	 *
	 * @param RegisterSchema     $table              The register and schema grouped over.
	 * @param array<int, string> $translatableFields The grouped fields that are translatable.
	 *
	 * @return TranslatableGroupKeyProjection
	 */
	private function translatableProjection(RegisterSchema $table, array $translatableFields): TranslatableGroupKeyProjection {
		return new TranslatableGroupKeyProjection(
			translations: $this->translationHandler,
			schema: $table->schema,
			register: $table->register,
			translatableFields: $translatableFields
		);
	}//end translatableProjection()

	/**
	 * The grouped fields that are translatable on the schema, in group order.
	 *
	 * Only project when at least one grouped field is actually translatable.
	 * getTranslatableProperties() is cheap, is not asked when nothing is
	 * grouped, and this keeps NON-translatable grouped fields byte-for-byte
	 * unchanged.
	 *
	 * @param Schema                    $schema  The schema being aggregated.
	 * @param array<string, mixed>|null $groupBy The group spec, in any accepted spelling.
	 *
	 * @return array<int, string>
	 */
	private function translatableGroupFields(Schema $schema, ?array $groupBy): array {
		$groupFields = $this->resolveGroupFields(groupBy: $groupBy);
		if (count($groupFields) === 0) {
			return [];
		}

		$translatableProps = $this->translationHandler->getTranslatableProperties(schema: $schema);
		return array_values(
			array_filter(
				$groupFields,
				static fn (string $groupField): bool => in_array($groupField, $translatableProps, true)
			)
		);
	}//end translatableGroupFields()

	/**
	 * Convenience: run an ad-hoc aggregation by register/schema ref.
	 *
	 * Mirrors {@see run()}'s ref-based call shape but for the ad-hoc
	 * path. Lets the REST controller call without re-implementing the
	 * mapper-lookup glue.
	 *
	 * @param string $registerRef Register slug/uuid/id.
	 * @param string $schemaRef Schema slug/uuid/id.
	 * @param AggregationQuery $query The fully-validated query.
	 * @param bool $bypassRbac Internal-system mode, as run() has it: skip the read gate.
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Internal-mode toggle, as on run().
	 *
	 * @return array<string, mixed> Result envelope (see runAdhoc()).
	 *
	 * @throws RuntimeException When the register or schema cannot be resolved.
	 * @throws NotAuthorizedException When the caller may not read the schema.
	 *
	 * @spec openspec/specs/aggregations-backend-native/spec.md
	 */
	#[\Override]
	public function runAdhocByRef(
		string $registerRef,
		string $schemaRef,
		AggregationQuery $query,
		bool $bypassRbac=false,
	): array {
		// REGISTER-SCOPED RESOLUTION — see run() and loadSchemaInRegister().
		// `value`, `grouped` and `timeseries` all land here, and all three are
		// the surfaces the dashboard `stat`/`chart` widgets call.
		$pair = $this->loadSchemaInRegister(schemaRef: $schemaRef, registerRef: $registerRef);

		return $this->runAdhoc(register: $pair['register'], schema: $pair['schema'], query: $query, bypassRbac: $bypassRbac);
	}//end runAdhocByRef()

	/**
	 * Convenience: load a schema by ref. Public surface to let the
	 * REST controller validate field allow-lists against
	 * `Schema::getProperties()` before constructing the AggregationQuery
	 * (we want a 400 from the validation layer, not a 404 from inside
	 * runAdhocByRef()).
	 *
	 * When `$registerRef` is supplied the lookup is REGISTER-SCOPED and must
	 * resolve to the same schema `runAdhocByRef()` will subsequently resolve —
	 * `timeseries()` calls both, and a validator that validated the field
	 * allow-list of one schema while the aggregate ran against another would be
	 * worse than no validation at all. Callers with no register boundary in hand
	 * omit it and keep global resolution.
	 *
	 * @param string      $schemaRef   Schema slug/uuid/id.
	 * @param string|null $registerRef Optional register slug/uuid/id — when given, the boundary.
	 *
	 * @return Schema The loaded schema.
	 *
	 * @throws RuntimeException When the schema can't be found, or is not carried by the register.
	 *
	 * @spec exclude Thin public convenience wrapper over the private schema lookups; exposed only so
	 *              the REST controller can validate field allow-lists before building an AggregationQuery.
	 *              No business logic of its own.
	 */
	#[\Override]
	public function findSchema(string $schemaRef, ?string $registerRef = null): Schema {
		if ($registerRef !== null && $registerRef !== '') {
			return $this->loadSchemaInRegister(schemaRef: $schemaRef, registerRef: $registerRef)['schema'];
		}

		return $this->loadSchema(schemaRef: $schemaRef);
	}//end findSchema()

	/**
	 * PHP fallback bucketer for non-Postgres databases (SQLite tests,
	 * MySQL dev boxes).
	 *
	 * Pulls the RBAC-filtered row set via MagicMapper, applies the
	 * filter clauses the native path would emit as SQL, then groups in
	 * PHP using either the categorical groupBy field OR the dateBucket
	 * gap polyfill (`strtotime` + `gmdate`).
	 *
	 * Marked `backend: "php-fallback"` in the response so callers know
	 * the query did not hit a native engine.
	 *
	 * @param AdhocAggregationRun $run The ad-hoc run.
	 *
	 * @return array<string, mixed> Either `{value, backend, cached}` or
	 *                              `{groups, backend, cached}` mirroring the
	 *                              Postgres native-path shape. Multi-metric
	 *                              requests carry `values` instead of
	 *                              `value`/per-group `value`.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function bucketInPhp(AdhocAggregationRun $run): array {
		$rows = $this->adhocPhpRows(run: $run);

		if ($run->query->dateBucket !== null) {
			return [
				'groups' => $this->dateBucketGroups(query: $run->query, rows: $rows),
				'backend' => 'php-fallback',
				'cached' => false,
			];
		}

		return $this->adhocPhpFigures(query: $run->query, rows: $rows) + [
			'backend' => 'php-fallback',
			'cached' => false,
		];
	}//end bucketInPhp()

	/**
	 * The schema's rows, capped, with the resolved filter applied in PHP.
	 *
	 * Same operator vocabulary (in / gt / gte / lt / lte / ne) as the SQL path.
	 *
	 * @param AdhocAggregationRun $run The ad-hoc run.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function adhocPhpRows(AdhocAggregationRun $run): array {
		$objects = $this->magicMapper->findAllInRegisterSchemaTable(
			table: new RegisterSchema(register: $run->register, schema: $run->schema),
			listing: new ListQuery(limit: $this->fallbackRowCap)
		);

		// The mapper returns ObjectEntity[]; each row is the object's data plus the
		// metadata columns (such as a report period's `_created`) the filter names.
		$filter = $run->resolvedQuery->filter;
		$values = new FallbackRowValues();
		$rows   = [];
		foreach ($objects as $entity) {
			$rows[] = $values->row(entity: $entity, filter: $filter);
		}

		return $this->applyFilter(rows: $rows, filter: $filter);
	}//end adhocPhpRows()

	/**
	 * The metric per date bucket, chronologically ascending, with the running total when asked.
	 *
	 * Sorting the ISO-8601-UTC bucket keys with ksort() orders them chronologically
	 * ascending (string ordering matches time ordering for this key format),
	 * which is the ordering addCumulativeColumn() assumes.
	 *
	 * @param AggregationQuery                 $query The caller's query; it carries a dateBucket.
	 * @param array<int, array<string, mixed>> $rows  The filtered rows.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function dateBucketGroups(AggregationQuery $query, array $rows): array {
		$buckets = $this->bucketRowsByDate(rows: $rows, dateBucket: (array)$query->dateBucket);

		$groups = [];
		ksort($buckets);
		foreach ($buckets as $key => $bucketRows) {
			$groups[] = [
				'key' => $key,
				'value' => $this->computeMetric(rows: $bucketRows, aggregation: new RowAggregation(metric: $query->metric, field: $query->field)),
			];
		}

		if ($query->cumulative === true) {
			$groups = $this->addCumulativeColumn(groups: $groups);
		}

		return $groups;
	}//end dateBucketGroups()

	/**
	 * The rows whose bucket field falls in [start, end), keyed by truncated bucket.
	 *
	 * @param array<int, array<string, mixed>> $rows       The filtered rows.
	 * @param array<string, mixed>             $dateBucket The time-bucket spec: field, start, end, gap.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function bucketRowsByDate(array $rows, array $dateBucket): array {
		$bucketField = (string)$dateBucket['field'];
		$window = $this->dateBucketWindow(dateBucket: $dateBucket);
		$gap = (string)$dateBucket['gap'];
		$buckets = [];

		foreach ($rows as $row) {
			$stamp = $this->rowBucketStamp(row: $row, field: $bucketField);
			if ($this->stampInWindow(stamp: $stamp, window: $window) === false) {
				continue;
			}

			$key = $this->truncateTimestamp(timestamp: (int)$stamp, gap: $gap);
			$buckets[$key][] = $row;
		}

		return $buckets;
	}//end bucketRowsByDate()

	/**
	 * The start and end of a time-bucket spec as Unix timestamps (false when
	 * a bound does not parse, as strtotime() returns it).
	 *
	 * @param array<string, mixed> $dateBucket The time-bucket spec: start, end.
	 *
	 * @return array{start: int|false, end: int|false}
	 */
	private function dateBucketWindow(array $dateBucket): array {
		return [
			'start' => strtotime((string)$dateBucket['start']),
			'end' => strtotime((string)$dateBucket['end']),
		];
	}//end dateBucketWindow()

	/**
	 * A row's bucket timestamp: null when the field is absent, false when unparseable.
	 *
	 * A numeric value is taken as a unix timestamp.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param string               $field The bucket field.
	 *
	 * @return int|false|null
	 */
	private function rowBucketStamp(array $row, string $field): int|false|null {
		$raw = ($row[$field] ?? null);
		if ($raw === null) {
			return null;
		}

		$stamp = strtotime((string)$raw);
		if (is_numeric($raw) === true) {
			$stamp = (int)$raw;
		}

		return $stamp;
	}//end rowBucketStamp()

	/**
	 * Whether a bucket timestamp falls in the window [start, end).
	 *
	 * @param int|false|null                          $stamp  The row's timestamp.
	 * @param array{start: int|false, end: int|false} $window The window bounds.
	 *
	 * @return bool
	 */
	private function stampInWindow(int|false|null $stamp, array $window): bool {
		return ($stamp === null || $stamp === false || $stamp < $window['start'] || $stamp >= $window['end']) === false;
	}//end stampInWindow()

	/**
	 * The figures of an un-bucketed fallback query: `groups`, `values` or `value`.
	 *
	 * @param AggregationQuery                 $query The caller's query.
	 * @param array<int, array<string, mixed>> $rows  The filtered rows.
	 *
	 * @return array<string, mixed>
	 */
	private function adhocPhpFigures(AggregationQuery $query, array $rows): array {
		$metrics = $query->getMetrics();
		$groups  = $this->adhocGroupedFigures(query: $query, rows: $rows);
		if ($groups !== null) {
			return ['groups' => $groups];
		}

		if (count($metrics) > 1) {
			return ['values' => $this->computeMetrics(rows: $rows, metrics: $metrics)];
		}

		return ['value' => $this->computeMetric(rows: $rows, aggregation: new RowAggregation(metric: $query->metric, field: $query->field))];
	}//end adhocPhpFigures()

	/**
	 * The groups of a grouped ad-hoc query, or null when it groups by
	 * nothing.
	 *
	 * @param AggregationQuery                 $query The caller's query.
	 * @param array<int, array<string, mixed>> $rows  The filtered rows.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function adhocGroupedFigures(AggregationQuery $query, array $rows): ?array {
		$groupFields = $this->resolveGroupFields(groupBy: $query->groupBy);
		if (count($groupFields) === 0) {
			return null;
		}

		return $this->computeGrouped(
			rows: $rows,
			aggregation: new RowAggregation(
				metric: $query->metric,
				field: $query->field,
				groupFields: $groupFields,
				metrics: $query->getMetrics()
			)
		);
	}//end adhocGroupedFigures()

	/**
	 * Add a `cumulative` (running-total) key to each already-ordered
	 * time-bucket group (REQ-AGG-103 / design D3).
	 *
	 * Assumes `$groups` is already sorted ascending by bucket start — the
	 * native SQL paths `ORDER BY bucket` and the PHP fallback `ksort()`s
	 * the bucket map before building `$groups` — and simply accumulates
	 * `value` left-to-right. This is the PHP-post-pass half of the
	 * SQL-window / PHP-post-pass parity pair: MySQL, SQLite and the PHP
	 * fallback path call this helper; the Postgres native path instead
	 * computes the identical running total in SQL via
	 * `SUM(...) OVER (ORDER BY bucket)` (see {@see tryNativeWithSpec()}).
	 * The two MUST agree bucket-for-bucket on the same input — pinned by
	 * `AggregationRunnerCumulativeTest::testSqlWindowAndPhpPostPassAgreeOnTheSameData()`.
	 *
	 * A `null` per-bucket value (an empty bucket) contributes `0` to the
	 * running total rather than propagating `null`, matching Postgres
	 * `SUM(...) OVER (...)` semantics (SQL `SUM` ignores `NULL` inputs).
	 *
	 * @param array<int, array{key: mixed, value: int|float|null}> $groups Ordered buckets, ascending by bucket start.
	 *
	 * @return array<int, array{key: mixed, value: int|float|null, cumulative: int|float}>
	 *                                                                                     The same groups with a running-total `cumulative` key added.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function addCumulativeColumn(array $groups): array {
		$running = 0;
		foreach ($groups as $index => $group) {
			$value = ($group['value'] ?? null);
			if ($value !== null) {
				$running = NumericValue::add(left: $running, right: $value);
			}

			$groups[$index]['cumulative'] = $running;
		}

		return $groups;
	}//end addCumulativeColumn()

	/**
	 * Polyfill for Postgres `date_trunc($gap, ts)::text` over a Unix
	 * timestamp. Returns an ISO-8601-UTC `Y-m-d\TH:i:s\Z` bucket label
	 * keyed at the start of the gap.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @param string $gap One of AggregationQuery::DATE_BUCKET_GAPS.
	 *
	 * @return string ISO-8601-UTC bucket label at the gap-start.
	 */
	private function truncateTimestamp(int $timestamp, string $gap): string {
		// `week` and `quarter` need bespoke handling — the rest map
		// directly to a gmdate format string.
		if ($gap === 'week') {
			return $this->isoWeekStartLabel(timestamp: $timestamp);
		}

		if ($gap === 'quarter') {
			return $this->quarterStartLabel(timestamp: $timestamp);
		}

		return gmdate(self::bucketFormat(engine: 'gmdate', gap: $gap), $timestamp);
	}//end truncateTimestamp()

	/**
	 * The ISO-8601-UTC label of the Monday that starts the ISO week of a
	 * Unix timestamp.
	 *
	 * @param int $timestamp Unix timestamp.
	 *
	 * @return string `Y-m-d\T00:00:00\Z` of that week's Monday.
	 */
	private function isoWeekStartLabel(int $timestamp): string {
		// ISO week starts Monday: gmdate('N') gives the day of the week.
		$dayOfWeek = (int) gmdate('N', $timestamp);

		return gmdate('Y-m-d\T00:00:00\Z', ($timestamp - (($dayOfWeek - 1) * 86400)));
	}//end isoWeekStartLabel()

	/**
	 * The ISO-8601-UTC label of the first day of the quarter of a Unix
	 * timestamp.
	 *
	 * @param int $timestamp Unix timestamp.
	 *
	 * @return string `Y-MM-01T00:00:00Z` of that quarter's first month.
	 */
	private function quarterStartLabel(int $timestamp): string {
		$month  = (int) gmdate('n', $timestamp);
		$qStart = ((int) (($month - 1) / 3) * 3) + 1;

		return sprintf('%04d-%02d-01T00:00:00Z', (int) gmdate('Y', $timestamp), $qStart);
	}//end quarterStartLabel()

	/**
	 * Compute a single scalar metric over the given rows.
	 *
	 * @param array<int, array<string, mixed>> $rows        Already-filtered rows.
	 * @param RowAggregation                   $aggregation The metric (count/sum/avg/min/max/count_distinct) and the
	 *                                                      field it aggregates over (ignored for count).
	 *
	 * @return int|float|string|null The metric result (min/max over a date column answer the date as stored), or null when no rows match.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 */
	private function computeMetric(array $rows, RowAggregation $aggregation): int|float|string|null {
		$field = (string) $aggregation->field;
		return match ($aggregation->metric) {
			'count' => count($rows),
			'sum' => array_reduce($this->numericValues(rows: $rows, field: $field), fn (float $a, float $b) => $a + $b, 0.0),
			'avg' => $this->avg(rows: $rows, field: $field),
			'min' => $this->extremum(rows: $rows, field: $field, wantMax: false),
			'max' => $this->extremum(rows: $rows, field: $field, wantMax: true),
			'count_distinct' => $this->countDistinct(rows: $rows, field: $field),
			default => null,
		};
	}//end computeMetric()

	/**
	 * The number of distinct non-null values of a column.
	 *
	 * @param array<int, array<string, mixed>> $rows  Rows to read.
	 * @param string                           $field Column to read.
	 *
	 * @return int
	 */
	private function countDistinct(array $rows, string $field): int {
		$values = array_filter(array_map(fn (array $r) => $r[$field] ?? null, $rows), fn ($v) => $v !== null);
		return count(array_unique($values, SORT_REGULAR));
	}//end countDistinct()

	/**
	 * Compute every metric in a multi-metric request over the same row set.
	 *
	 * Companion to {@see computeMetric()} for REQ-AGG-102 — each entry's
	 * result is keyed by {@see AggregationQuery::metricResponseKey()} (e.g.
	 * `count`, `sum_price`) into a single `values` map so a caller can read
	 * `count` and `sum_price` from one grouped row / one ungrouped envelope.
	 *
	 * @param array<int, array<string, mixed>> $rows Already-filtered rows.
	 * @param array<int, array{metric: string, field: ?string}> $metrics Requested metric entries.
	 *
	 * @return array<string, int|float|null> Metric results keyed by response key.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	/**
	 * Whether a metrics list uses anything the native SQL path cannot express.
	 *
	 * `condition` and `as` are both honoured only by {@see computeMetrics()}.
	 * The native path aggregates every entry over the same filtered row set and
	 * derives its response key from metric+field, so it would drop a condition
	 * silently and collide two aliases into one key. Both failures return a
	 * plausible number rather than an error, which is why this is a hard
	 * bail-out rather than a best-effort.
	 *
	 * @param array<int, array<string, mixed>> $metrics The metrics list.
	 *
	 * @return bool True when the PHP path must be used.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	/**
	 * Project joined-schema group fields onto the parent rows.
	 *
	 * A `groupBy` entry spelled `<JoinedSchema>.<field>` names a column the
	 * parent rows do not carry — it exists only on the other side of the join.
	 * Grouping on it directly puts every row in one null bucket, which reads as
	 * a working total rather than a mistake.
	 *
	 * This resolves it the only way the semantics allow: build a
	 * joinKey => value map from the joined schema, stamp each parent row with
	 * the value its join key maps to, and hand back a rewritten group-field
	 * list that points at the stamped column. Grouping then proceeds normally,
	 * and the result is a roll-up to the joined dimension — a cost-centre
	 * hierarchy summing its children, which is the shape this exists for.
	 *
	 * A parent row whose join key matches nothing keeps a NULL group value
	 * rather than being dropped. Dropping it would quietly shrink the totals;
	 * a null bucket is visible and is the honest answer for "belongs to no
	 * dimension".
	 *
	 * Leaves everything untouched when no group field is join-qualified, so the
	 * ordinary path pays only an array scan.
	 *
	 * Sets the run's group fields (the requested ones; the projected column
	 * is named after the qualified field) and whether the join was consumed
	 * by the grouping.
	 *
	 * @param NamedAggregationRun              $run  The run: its groupBy, join and internal-system mode.
	 * @param array<int, array<string, mixed>> $rows The parent rows.
	 *
	 * @return array<int, array<string, mixed>> The rows, carrying any projected columns.
	 *
	 * @throws RuntimeException When a join-qualified group field has no usable join spec.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function projectJoinedGroupFields(NamedAggregationRun $run, array $rows): array {
		$run->groupFields = $this->resolveGroupFields(groupBy: $run->getGroupBy());
		$run->joinConsumed = false;

		$qualified = $this->joinQualifiedGroupFields(groupFields: $run->groupFields, through: (string)(($run->getJoinArg() ?? [])['through'] ?? ''));
		if ($qualified === []) {
			return $rows;
		}

		$projections = $this->joinedColumnProjections(joinSpec: ($run->getJoinArg() ?? []), qualified: $qualified);
		$joinedRows = $this->loadJoinedRowsForProjection(joinSpec: ($run->getJoinArg() ?? []), bypassRbac: $run->bypassRbac);
		foreach ($projections as $projection) {
			$rows = $projection->stamp(rows: $rows, joinedRows: $joinedRows);
		}

		$run->joinConsumed = true;
		return $rows;
	}//end projectJoinedGroupFields()

	/**
	 * One projection per join-qualified group field: the joined field it reads, stamped under the qualified name.
	 *
	 * @param array<string, mixed> $joinSpec  The join spec (`through`, `on`, ...).
	 * @param array<int, string>   $qualified The join-qualified group fields, at least one.
	 *
	 * @return array<int, JoinedColumnProjection> The projections, in group-field order.
	 *
	 * @throws RuntimeException When the join spec has no usable key map.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function joinedColumnProjections(array $joinSpec, array $qualified): array {
		$prefix = strlen((string)($joinSpec['through'] ?? '')) + 1;
		$onMap = $this->joinedProjectionKeyMap(joinSpec: $joinSpec, qualified: $qualified[0]);
		$parentKey = (string)array_key_first($onMap);

		$projections = [];
		foreach ($qualified as $groupField) {
			$projections[] = new JoinedColumnProjection(
				parentKey: $parentKey,
				joinedKey: (string)$onMap[$parentKey],
				sourceField: substr($groupField, $prefix),
				column: $groupField
			);
		}

		return $projections;
	}//end joinedColumnProjections()

	/**
	 * The group fields qualified by the join's `through` schema (`Through.field`).
	 *
	 * @param array<int, string> $groupFields The requested group fields.
	 * @param string             $through     The joined schema ref; empty when there is no join.
	 *
	 * @return list<string>
	 */
	private function joinQualifiedGroupFields(array $groupFields, string $through): array {
		$qualified = [];
		foreach ($groupFields as $groupField) {
			if ($through !== '' && str_starts_with($groupField, $through . '.') === true) {
				$qualified[] = $groupField;
			}
		}

		return $qualified;
	}//end joinQualifiedGroupFields()

	/**
	 * Resolve the parent=>joined key map for a group-field projection.
	 *
	 * THE `on` SHORTHAND CANNOT BE USED HERE, and saying so is the point.
	 * `"on": "Schema.column"` infers the parent-side field FROM THE GROUP
	 * FIELDS — the same-named one if present, otherwise the first. When the
	 * group field is the join-qualified one, that inference picks the JOINED
	 * field as the parent key, reads it off parent rows that do not have it,
	 * and lands every row in a single null bucket reported as a working total.
	 * Measured on the shorthand: a fixture summing 350 + 7 came back as one
	 * bucket of 357 keyed ''. The explicit map names both sides, so nothing is
	 * inferred.
	 *
	 * The map is read DIRECTLY rather than through resolveJoinKey(). That
	 * helper enforces "every parent-side field must be one of the groupBy
	 * fields", which is right for the post-grouping merge — it reads the key
	 * out of a group row — but false here by construction: before projection
	 * the group field is the joined one and the parent key is not grouped.
	 *
	 * @param array<string, mixed> $joinSpec  The join spec.
	 * @param string               $qualified The join-qualified group field, for messages.
	 *
	 * @return array<string, string> Single-entry parentField => joinedField map.
	 *
	 * @throws RuntimeException When `on` is the shorthand, absent, or composite.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function joinedProjectionKeyMap(array $joinSpec, string $qualified): array {
		if (is_string($joinSpec['on'] ?? null) === true) {
			throw self::joinShorthandRefusal(qualified: $qualified);
		}

		$onMap = $this->explicitJoinOnMap(onClause: ($joinSpec['on'] ?? null));
		if ($onMap === []) {
			throw self::joinWithoutOnRefusal(qualified: $qualified);
		}

		// Single-key joins only. A composite key would need a tuple lookup per
		// row, and no declaration uses one — refusing beats silently matching
		// on the first key alone, which would over-merge groups and inflate
		// every total.
		if (count($onMap) > 1) {
			throw self::compositeJoinRefusal(qualified: $qualified, keys: count($onMap));
		}

		return $onMap;
	}//end joinedProjectionKeyMap()

	/**
	 * The explicit `on` map of a join, `{parentField: joinedField}` with the
	 * schema prefix stripped; entries that are not string to string are skipped.
	 *
	 * @param mixed $onClause The join's `on` clause
	 *
	 * @return array<string, string> The parent field to joined field map; empty without one.
	 */
	private function explicitJoinOnMap(mixed $onClause): array {
		$onMap = [];
		if (is_array($onClause) === false) {
			return $onMap;
		}

		foreach ($onClause as $parentField => $joinedField) {
			if (is_string($parentField) === true && is_string($joinedField) === true) {
				$onMap[$parentField] = $this->stripSchemaPrefix(ref: $joinedField);
			}
		}

		return $onMap;
	}//end explicitJoinOnMap()

	/**
	 * The refusal of a joined group field whose join uses the `Schema.column` shorthand.
	 *
	 * @param string $qualified The joined group field
	 *
	 * @return RuntimeException
	 */
	private static function joinShorthandRefusal(string $qualified): RuntimeException {
		return new RuntimeException(
			'Grouping by "' . $qualified . '" requires the explicit join.on map '
			. '({parentField: joinedField}); the "Schema.column" shorthand infers the parent key '
			. 'from the group fields, which are the joined ones here.'
		);
	}//end joinShorthandRefusal()

	/**
	 * The refusal of a joined group field whose join has no usable `on` map.
	 *
	 * @param string $qualified The joined group field
	 *
	 * @return RuntimeException
	 */
	private static function joinWithoutOnRefusal(string $qualified): RuntimeException {
		return new RuntimeException(
			'Grouping by "' . $qualified . '" needs the join\'s `on` mapping to locate the parent key.'
		);
	}//end joinWithoutOnRefusal()

	/**
	 * The refusal of a joined group field on a composite-key join.
	 *
	 * @param string $qualified The joined group field
	 * @param int    $keys      How many keys the join has
	 *
	 * @return RuntimeException
	 */
	private static function compositeJoinRefusal(string $qualified, int $keys): RuntimeException {
		return new RuntimeException(
			'Grouping by a joined field is supported for single-key joins only; "'
			. $qualified . '" joins on ' . $keys . ' keys.'
		);
	}//end compositeJoinRefusal()

	/**
	 * Hydrate and filter the joined schema's rows for a group-field projection.
	 *
	 * The declared `join.filter` applies here too: if the join only considers
	 * active dimensions, the projection must not map a parent row onto a
	 * retired one, or the roll-up would credit amounts to a dimension the join
	 * itself excludes.
	 *
	 * @param array<string, mixed> $joinSpec   The join spec; its `through` names the joined schema.
	 * @param bool                 $bypassRbac Internal-system mode.
	 *
	 * @return array<int, array<string, mixed>> The joined rows.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function loadJoinedRowsForProjection(array $joinSpec, bool $bypassRbac): array {
		[$joinedSchema, $joinedRegister] = $this->resolveJoinTarget(
			through: (string)($joinSpec['through'] ?? ''),
			bypassRbac: $bypassRbac
		);

		$joinedRows = $this->cappedRows(table: new RegisterSchema(register: $joinedRegister, schema: $joinedSchema));

		$joinedFilter = $this->caller->placeholders->resolveArray(
			(array)($joinSpec['filter'] ?? $joinSpec['where'] ?? [])
		);
		if ($joinedFilter === []) {
			return $joinedRows;
		}

		return $this->applyFilter(rows: $joinedRows, filter: $joinedFilter);
	}//end loadJoinedRowsForProjection()

	/**
	 * Whether a metrics list uses anything the native SQL path cannot express.
	 *
	 * `condition` and `as` are honoured only by {@see computeMetrics()}. The
	 * native path aggregates every entry over the same filtered row set and
	 * derives its response key from metric+field, so it would drop a condition
	 * silently and collide two aliases into one key. Both failures return a
	 * plausible number rather than an error, which is why this is a hard
	 * bail-out rather than a best-effort.
	 *
	 * @param array<int, array<string, mixed>> $metrics The metrics list.
	 *
	 * @return bool True when the PHP path must be used.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function metricsNeedPhpPath(array $metrics): bool {
		foreach ($metrics as $entry) {
			if ($this->metricEntryNeedsPhpPath(entry: $entry) === true) {
				return true;
			}
		}

		return false;
	}//end metricsNeedPhpPath()

	/**
	 * Whether one metric entry is a derived metric, or carries a `condition` or an `as` alias.
	 *
	 * @param mixed $entry The metric entry; a non-array entry needs nothing.
	 *
	 * @return bool
	 */
	private function metricEntryNeedsPhpPath(mixed $entry): bool {
		if (is_array($entry) === false) {
			return false;
		}

		if (($entry['metric'] ?? null) === 'expression') {
			return true;
		}

		return $this->declaresConditionOrAlias(entry: $entry);
	}//end metricEntryNeedsPhpPath()

	/**
	 * Whether a metric entry declares a non-empty `condition` or a non-empty `as` alias.
	 *
	 * @param array<string, mixed> $entry The metric entry.
	 *
	 * @return bool
	 */
	private function declaresConditionOrAlias(array $entry): bool {
		$condition = ($entry['condition'] ?? null);
		$alias     = ($entry['as'] ?? null);
		return (is_array($condition) === true && $condition !== [])
			|| (is_string($alias) === true && $alias !== '');
	}//end declaresConditionOrAlias()

	/**
	 * Compute every requested metric over one row set.
	 *
	 * Each entry may carry an optional `condition` (a filter object scoping
	 * that figure to a subset of the rows) and an optional `as` (its response
	 * key). See the inline notes for why both exist.
	 *
	 * @param array<int, array<string, mixed>> $rows    The rows to reduce.
	 * @param array<int, array<string, mixed>> $metrics The metrics list.
	 *
	 * @return array<string, int|float|null> Value per response key.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function computeMetrics(array $rows, array $metrics): array {
		$values = [];
		foreach ($metrics as $entry) {
			if (($entry['metric'] ?? null) === 'expression') {
				$derivedAlias = $this->derivedMetricAlias(entry: $entry);
				$values[$derivedAlias] = $this->expressions->evaluate(
					expression: (string)($entry['expression'] ?? ''),
					scope: $values
				);
				continue;
			}

			$values[$this->metricEntryKey(entry: $entry)] = $this->entryMetricValue(rows: $rows, entry: $entry);
		}

		return $values;
	}//end computeMetrics()

	/**
	 * The value of one plain metrics entry over the rows its condition
	 * keeps.
	 *
	 * @param array<int, array<string, mixed>> $rows  The rows.
	 * @param array<string, mixed>             $entry The metric entry (metric, field, condition).
	 *
	 * @return int|float|string|null
	 */
	private function entryMetricValue(array $rows, array $entry): int|float|string|null {
		return $this->computeMetric(
			rows: $this->metricEntryRows(rows: $rows, entry: $entry),
			aggregation: new RowAggregation(metric: $entry['metric'], field: ($entry['field'] ?? null))
		);
	}//end entryMetricValue()

	/**
	 * The `as` alias of a derived (expression) metric, which it must declare.
	 *
	 * @param array<string, mixed> $entry The metric entry.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the derived metric has no `as`.
	 */
	private function derivedMetricAlias(array $entry): string {
		$derivedAlias = ($entry['as'] ?? null);
		if (is_string($derivedAlias) === false || $derivedAlias === '') {
			throw new RuntimeException(
				'A derived metric must declare `as`: it has no field or metric name to '
				.'derive a response key from.'
			);
		}

		return $derivedAlias;
	}//end derivedMetricAlias()

	/**
	 * The rows a metric entry counts: all of them, or those its `condition` matches.
	 *
	 * @param array<int, array<string, mixed>> $rows  The rows.
	 * @param array<string, mixed>             $entry The metric entry.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function metricEntryRows(array $rows, array $entry): array {
		$condition = ($entry['condition'] ?? null);
		if (is_array($condition) === true && $condition !== []) {
			return $this->applyFilter(rows: $rows, filter: $condition);
		}

		return $rows;
	}//end metricEntryRows()

	/**
	 * The response key of a metric entry: its `as` alias, else the metric/field key.
	 *
	 * @param array<string, mixed> $entry The metric entry.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function metricEntryKey(array $entry): string {
		$alias = ($entry['as'] ?? null);
		$key = AggregationQuery::metricResponseKey(
			metric: $entry['metric'],
			field: ($entry['field'] ?? null)
		);
		if (is_string($alias) === true && $alias !== '') {
			$key = $alias;
		}

		return $key;
	}//end metricEntryKey()

	/**
	 * Resolve a raw groupBy spec to an ordered list of non-empty group field
	 * names, honouring every accepted shape (single `{field}`, multi
	 * `{fields:[...]}`, plain list `[...]`).
	 *
	 * Invalid members (non-string / empty) are dropped defensively for the
	 * named-annotation path where the spec is not pre-validated by
	 * {@see AggregationQuery::create()}. Returns an empty list for an
	 * ungrouped request, which the callers treat as "compute a scalar".
	 *
	 * @param mixed $groupBy Raw groupBy spec from the annotation or query.
	 *
	 * @return array<int, string> Ordered, de-duplicated group field names.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function resolveGroupFields(mixed $groupBy): array {
		$fields = [];
		foreach (AggregationQuery::normaliseGroupByFields(groupBy: $groupBy) as $field) {
			if (is_string($field) === false || $field === '') {
				continue;
			}

			if (in_array($field, $fields, true) === true) {
				continue;
			}

			$fields[] = $field;
		}

		return $fields;
	}//end resolveGroupFields()

	/**
	 * Compute a grouped metric, bucketing rows by one or more group fields.
	 *
	 * Single-field groupBy yields the backward-compatible `{key, value}`
	 * row shape. Multi-field (cross-tab) groupBy yields a composite
	 * `{keys: {fieldA: ..., fieldB: ...}, value}` row per distinct tuple so
	 * a consumer can pivot the result into a cross-tab. The bucket order is
	 * the first-seen order of each distinct tuple.
	 *
	 * @param array<int, array<string, mixed>> $rows        Already-filtered rows.
	 * @param RowAggregation                   $aggregation The metric over its field, the group fields and the optional
	 *                                                      multi-metric list (with more than one entry each group row
	 *                                                      carries a `values` map instead of a single scalar `value`).
	 *
	 * @return array<int, array{key?: mixed, keys?: array<string, mixed>, value?: int|float|string|null, values?: array<string, int|float|string|null>}>
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 * @spec openspec/specs/aggregation-api/spec.md
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function computeGrouped(array $rows, RowAggregation $aggregation): array {
		$metrics       = $aggregation->metrics;
		$isMulti       = (count($aggregation->groupFields) > 1);
		$isMultiMetric = (is_array($metrics) === true && count($metrics) > 1);

		$out = [];
		foreach ($this->groupBuckets(rows: $rows, groupFields: $aggregation->groupFields) as $bucket) {
			$key = $this->groupKeyOf(tuple: $bucket['tuple'], isMulti: $isMulti);
			if ($isMultiMetric === true) {
				$out[] = $key + ['values' => $this->computeMetrics(rows: $bucket['rows'], metrics: $metrics)];
				continue;
			}

			$out[] = $key + ['value' => $this->computeMetric(rows: $bucket['rows'], aggregation: $aggregation)];
		}

		return $out;
	}//end computeGrouped()

	/**
	 * The rows bucketed by their group-field tuple, in first-seen order.
	 *
	 * @param array<int, array<string, mixed>> $rows        The rows.
	 * @param array<int, string>               $groupFields The group fields.
	 *
	 * @return array<string, array{tuple: array<string, mixed>, rows: array<int, array<string, mixed>>}>
	 */
	private function groupBuckets(array $rows, array $groupFields): array {
		$buckets = [];
		foreach ($rows as $row) {
			foreach ($this->groupTuples(row: $row, groupFields: $groupFields) as $tuple) {
				$key = json_encode($tuple);
				$buckets[$key] ??= ['tuple' => $tuple, 'rows' => []];
				$buckets[$key]['rows'][] = $row;
			}
		}

		return $buckets;
	}//end groupBuckets()

	/**
	 * The group tuples one row falls in.
	 *
	 * A list value (an array-type property) puts the row in one group per
	 * distinct element, so `items: [a, b]` counts once for `a` and once for
	 * `b`; an empty list counts in the null group. Several list fields give
	 * every combination.
	 *
	 * @param array<string, mixed> $row         The row.
	 * @param array<int, string>   $groupFields The group fields.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-grouping-on-an-array-property-counts-each-element
	 */
	private function groupTuples(array $row, array $groupFields): array {
		$tuples = [[]];
		foreach ($groupFields as $groupField) {
			$next = [];
			foreach (self::groupValuesOf(value: ($row[$groupField] ?? null)) as $value) {
				foreach ($tuples as $tuple) {
					$next[] = $tuple + [$groupField => $value];
				}
			}

			$tuples = $next;
		}

		return $tuples;
	}//end groupTuples()

	/**
	 * The group values of one field: each distinct element of a list, else the value itself.
	 *
	 * An element that is an object counts by its `uuid` or `id` when it has one.
	 *
	 * @param mixed $value The row's value.
	 *
	 * @return array<int, mixed>
	 */
	private static function groupValuesOf(mixed $value): array {
		if (is_array($value) === false || array_is_list($value) === false) {
			return [$value];
		}

		$values = self::distinctGroupElements(list: $value);
		if ($values === []) {
			return [null];
		}

		return $values;
	}//end groupValuesOf()

	/**
	 * The distinct group values of a list, in first-seen order; an object element counts by its `uuid` or `id`.
	 *
	 * @param array<int, mixed> $list The list.
	 *
	 * @return array<int, mixed>
	 */
	private static function distinctGroupElements(array $list): array {
		$values = [];
		foreach ($list as $element) {
			$element = self::groupElementOf(element: $element);
			if (in_array($element, $values, true) === false) {
				$values[] = $element;
			}
		}

		return $values;
	}//end distinctGroupElements()

	/**
	 * The group value of one list element: an object by its `uuid`, `id` or JSON, anything else as is.
	 *
	 * @param mixed $element The element.
	 *
	 * @return mixed
	 */
	private static function groupElementOf(mixed $element): mixed {
		if (is_array($element) === false) {
			return $element;
		}

		return ($element['uuid'] ?? $element['id'] ?? json_encode($element));
	}//end groupElementOf()

	/**
	 * A group's key: the whole tuple as `keys` for several fields, else its one value as `key`.
	 *
	 * @param array<string, mixed> $tuple   The group-field tuple.
	 * @param bool                 $isMulti Whether there are several group fields.
	 *
	 * @return array<string, mixed>
	 */
	private function groupKeyOf(array $tuple, bool $isMulti): array {
		if ($isMulti === true) {
			return ['keys' => $tuple];
		}

		return ['key' => reset($tuple)];
	}//end groupKeyOf()

	/**
	 * The numeric values of a column, as floats, in row order; non-numeric values are skipped.
	 *
	 * @param array<int, array<string, mixed>> $rows  Rows to read.
	 * @param string                           $field Column to read.
	 *
	 * @return array<int, float>
	 */
	private function numericValues(array $rows, string $field): array {
		$values = [];
		foreach ($rows as $row) {
			$value = $row[$field] ?? null;
			if (is_numeric($value) === true) {
				$values[] = (float) $value;
			}
		}

		return $values;
	}//end numericValues()

	/**
	 * The smallest or largest value of a column.
	 *
	 * Numeric values compare as numbers, as before. A column without any
	 * numeric value whose values are dates (a `format: date` or `date-time`
	 * property, e.g. a supplier's last delivery) compares them as points in
	 * time and answers the winning value as stored, so `max` of a date column
	 * is its latest date instead of null. Values that are neither are skipped.
	 *
	 * @param array<int, array<string, mixed>> $rows    Rows to read.
	 * @param string                           $field   Column to read.
	 * @param bool                             $wantMax True for max, false for min.
	 *
	 * @return float|string|null
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function extremum(array $rows, string $field, bool $wantMax): float|string|null {
		$numbers = $this->numericValues(rows: $rows, field: $field);
		if (count($numbers) > 0) {
			if ($wantMax === true) {
				return self::reduceFromFirst(values: $numbers, reducer: fn (float $a, float $b) => max($a, $b));
			}

			return self::reduceFromFirst(values: $numbers, reducer: fn (float $a, float $b) => min($a, $b));
		}

		return $this->dateExtremum(rows: $rows, field: $field, wantMax: $wantMax);
	}//end extremum()

	/**
	 * The latest (max) or earliest (min) date in a column, as an ISO-8601 string when it is a DateTimeInterface.
	 *
	 * @param array<int, array<string, mixed>> $rows    Rows to read.
	 * @param string                           $field   Column to read.
	 * @param bool                             $wantMax True for the latest, false for the earliest.
	 *
	 * @return string|null The winning value as stored, or null when no value is a date.
	 */
	private function dateExtremum(array $rows, string $field, bool $wantMax): ?string {
		$direction = self::direction(wantMax: $wantMax);
		$best      = null;
		// Start beyond every date (-INF for the latest, INF for the earliest), so the first date wins.
		$bestStamp = ((float) -$direction * INF);
		// A row without the column holds no date, so only the rows that have it are read.
		foreach (array_column($rows, $field) as $value) {
			$stamp = self::dateStamp(value: $value);
			if ($stamp !== null && ($stamp <=> $bestStamp) === $direction) {
				$best      = $value;
				$bestStamp = $stamp;
			}
		}

		return self::storedDate(value: $best);
	}//end dateExtremum()

	/**
	 * The comparison result a better value gives: 1 when the largest wins, -1 when the smallest wins.
	 *
	 * @param bool $wantMax True for the largest, false for the smallest.
	 *
	 * @return int 1 or -1.
	 */
	private static function direction(bool $wantMax): int {
		if ($wantMax === true) {
			return 1;
		}

		return -1;
	}//end direction()

	/**
	 * A winning date value as answered: a DateTimeInterface as ISO-8601, a string as stored.
	 *
	 * @param mixed $value The winning value, or null.
	 *
	 * @return string|null
	 */
	private static function storedDate(mixed $value): ?string {
		if ($value instanceof \DateTimeInterface) {
			return $value->format(DATE_ATOM);
		}

		return $value;
	}//end storedDate()

	/**
	 * A value's point in time in seconds (with fraction), when it is a date; null otherwise.
	 *
	 * Accepts a DateTimeInterface and an ISO-8601 date or date-time string
	 * (`2026-11-27`, `2026-11-27T10:00:00+01:00`); anything else is not a date.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return float|null
	 */
	private static function dateStamp(mixed $value): ?float {
		if ($value instanceof \DateTimeInterface) {
			return (float) $value->format('U.u');
		}

		if (self::isIsoDateString(value: $value) === false) {
			return null;
		}

		try {
			$date = new DateTimeImmutable(trim($value), new DateTimeZone('UTC'));
		} catch (\Exception $e) {
			return null;
		}

		return (float) $date->format('U.u');
	}//end dateStamp()

	/**
	 * Whether a value is an ISO-8601 date or date-time string.
	 *
	 * @param mixed $value The column value.
	 *
	 * @return bool
	 */
	private static function isIsoDateString(mixed $value): bool {
		return is_string($value) === true && preg_match('/^\d{4}-\d{2}-\d{2}([T ][0-9:.]+(Z|[+-]\d{2}:?\d{2})?)?$/', trim($value)) === 1;
	}//end isIsoDateString()

	/**
	 * Reduce values with a binary reducer seeded by the first value; null when there are none.
	 *
	 * @param array<int, float>              $values  The values, in order.
	 * @param callable(float, float): float  $reducer Binary reducer applied to (acc, value).
	 *
	 * @return float|null
	 */
	private static function reduceFromFirst(array $values, callable $reducer): ?float {
		if (count($values) === 0) {
			return null;
		}

		$acc = array_shift($values);
		foreach ($values as $value) {
			$acc = $reducer($acc, $value);
		}

		return $acc;
	}//end reduceFromFirst()

	/**
	 * Compute the arithmetic mean of a numeric column.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows to average.
	 * @param string $field Column to read.
	 *
	 * @return float|null The mean, or null when no numeric rows were seen.
	 */
	private function avg(array $rows, string $field): ?float {
		$values = $this->numericValues(rows: $rows, field: $field);
		if ($values === []) {
			return null;
		}

		$sum = array_reduce($values, fn (float $a, float $b) => $a + $b, 0.0);
		return ($sum / (float) count($values));
	}//end avg()

	/**
	 * Apply operator-style filters (gte/lte/gt/lt/in/ne) in PHP.
	 *
	 * REQ-AGG-106 / bug #2027: a bare array criterion (a plain list, not an
	 * operator map such as `{in: [...]}`) is treated as an implicit `in`
	 * (any-of) match rather than being silently ignored — previously
	 * `is_array($criterion) === true` routed a bare list into the operator
	 * loop below, where its numeric keys (`0`, `1`, …) matched no known
	 * operator and `checkOp()`'s `default => true` let every row through
	 * unfiltered. Scalar equality and every wrapped operator additionally
	 * honour a multi-value (array) ROW value (e.g. a `tags` property stored
	 * as a JSON array) via {@see valueMatchesAnyOf()}'s any-overlap test,
	 * instead of the whole-array identity compare that never matched.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows to filter.
	 * @param array<string, mixed> $filter Filter map (scalar = eq, plain list = implicit `in`,
	 *                                     assoc array = operator map).
	 *
	 * @return array<int, array<string, mixed>> Filtered rows.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function applyFilter(array $rows, array $filter): array {
		$result = [];
		foreach ($rows as $row) {
			if ($this->rowMatchesFilter(row: $row, filter: $filter) === true) {
				$result[] = $row;
			}
		}

		return $result;
	}//end applyFilter()

	/**
	 * Whether one row satisfies every criterion of an operator-style filter.
	 *
	 * @param array<string, mixed> $row    The row to test.
	 * @param array<string, mixed> $filter Field => criterion.
	 *
	 * @return bool
	 */
	private function rowMatchesFilter(array $row, array $filter): bool {
		foreach ($filter as $field => $criterion) {
			if ($this->criterionMatches(value: ($row[$field] ?? null), criterion: $criterion) === false) {
				return false;
			}
		}

		return true;
	}//end rowMatchesFilter()

	/**
	 * Whether one row value satisfies one filter criterion.
	 *
	 * @param mixed $value     The value extracted from the row.
	 * @param mixed $criterion Scalar = eq, plain list = implicit `in`, assoc array = operator map,
	 *                         or the list endpoint's `IS NULL` / `IS NOT NULL` / `{isnull: bool}`.
	 *
	 * @return bool True when the value matches.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 * @spec openspec/specs/aggregation-api/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function criterionMatches(mixed $value, mixed $criterion): bool {
		// `IS NULL` / `IS NOT NULL` / `{isnull: bool}`, the list endpoint's
		// spelling of "empty" and "filled". As a scalar it would otherwise be
		// compared as the literal text.
		$wantsNull = NullFilter::nullCheck(criterion: $criterion);
		if ($wantsNull !== null) {
			return ($value === null) === $wantsNull;
		}

		// Bare array criterion (a plain, non-associative list) is an
		// implicit `in` — any-of match against the candidate list.
		if (is_array($criterion) === true && array_is_list($criterion) === true) {
			return $this->valueMatchesAnyOf(rowValue: $value, candidates: $criterion);
		}

		if (is_array($criterion) === false) {
			// Scalar equality. valueMatchesAnyOf() folds in the
			// BUG-SVC-9 string-cast coercion (magic-table columns
			// come back as strings while the criterion may be
			// int/bool/float) AND the multi-value row-overlap test.
			return $this->valueMatchesAnyOf(rowValue: $value, candidates: [$criterion]);
		}

		return $this->operatorMapMatches(value: $value, operators: $criterion);
	}//end criterionMatches()

	/**
	 * Whether a value passes every operator of an operator map, in map order.
	 *
	 * @param mixed $value     The row value
	 * @param array $operators The operator map, such as `{gte: 1, lt: 5}`
	 *
	 * @return bool True when every operator passes.
	 */
	private function operatorMapMatches(mixed $value, array $operators): bool {
		foreach ($operators as $op => $onValue) {
			if ($this->operatorCheck(op: (string)$op)($value, $onValue) === false) {
				return false;
			}
		}

		return true;
	}//end operatorMapMatches()

	/**
	 * The check of a single operator, applied as `$check($value, $onValue)`.
	 *
	 * `eq`/`ne`/`in`/`notIn` all route through {@see valueMatchesAnyOf()} —
	 * REQ-AGG-106 / bug #2027 — so a multi-value (array) row value (a
	 * property stored as a JSON array) is tested via any-overlap against
	 * the operand rather than a whole-array identity compare that never
	 * matched, AND a scalar row value gets the same BUG-SVC-9 string-cast
	 * coercion `eq` already had (magic-table columns come back as strings).
	 * `gt`/`gte`/`lt`/`lte` are unaffected — range comparisons over a
	 * multi-value row aren't part of this fix's scope.
	 *
	 * @param string $op Operator name ('eq','ne','gt','gte','lt','lte','in','notIn','isnull').
	 *
	 * @return \Closure(mixed, mixed): bool True when the row value satisfies the operator against the operand.
	 *
	 * @throws RuntimeException When the operator is not one of the nine implemented
	 *                          spellings. It previously matched every row instead,
	 *                          silently widening the filter.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function operatorCheck(string $op): \Closure {
		$check = ($this->operatorChecks()[$op] ?? null);
		if ($check !== null) {
			return $check;
		}

		// AN UNRECOGNISED OPERATOR IS REFUSED, NOT IGNORED.
		//
		// This arm used to be `default => true`, which let an unknown operator
		// match EVERY row. The filter then silently widened instead of
		// narrowing, and the caller got a bigger answer rather than an error.
		//
		// Measured in shillinq: `"lifecycleState": {"not-in": ["paid",
		// "written-off"]}` — the implemented spelling is `notIn`, so `not-in`
		// fell through here and the AR-ageing figures silently INCLUDED settled
		// invoices. A wrong total in a finance report is far worse than a 500,
		// and it is the same failure family as a string `groupBy` quietly
		// collapsing a breakdown into a grand total.
		//
		// Refusing also makes the unimplemented operators visible rather than
		// inert: `equals`, `not`, `between`, `gteOrNull`, `notStartsWith` and
		// `not_in` all appear in declarations today and none of them do
		// anything. They should fail loudly until they are either implemented
		// or rewritten.
		throw new RuntimeException(
			'Unsupported aggregation filter operator "' . $op . '". Supported: '
			. 'eq, ne, gt, gte, lt, lte, in, notIn, isnull. An unknown operator used to match every '
			. 'row, which silently widened the filter instead of narrowing it.'
		);
	}//end operatorCheck()

	/**
	 * The implemented operators, each as a check of (row value, operand).
	 *
	 * @return array<string, \Closure(mixed, mixed): bool>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function operatorChecks(): array {
		return $this->operatorChecks ??= [
			NullFilter::ISNULL_OPERATOR => static fn (mixed $value, mixed $onValue): bool =>
				($value === null) === NullFilter::isNullOperatorAsksForNull(value: $onValue),
			'eq' => fn (mixed $value, mixed $onValue): bool =>
				$this->valueMatchesAnyOf(rowValue: $value, candidates: [$onValue]),
			'ne' => fn (mixed $value, mixed $onValue): bool =>
				($this->valueMatchesAnyOf(rowValue: $value, candidates: [$onValue]) === false),
			'in' => fn (mixed $value, mixed $onValue): bool => $this->valueInList(value: $value, onValue: $onValue),
			'notIn' => fn (mixed $value, mixed $onValue): bool => $this->valueNotInList(value: $value, onValue: $onValue),
			'gt' => fn (mixed $value, mixed $onValue): bool =>
				($pair = $this->normalisedPair(value: $value, onValue: $onValue)) !== null && $pair[0] > $pair[1],
			'gte' => fn (mixed $value, mixed $onValue): bool =>
				($pair = $this->normalisedPair(value: $value, onValue: $onValue)) !== null && $pair[0] >= $pair[1],
			'lt' => fn (mixed $value, mixed $onValue): bool =>
				($pair = $this->normalisedPair(value: $value, onValue: $onValue)) !== null && $pair[0] < $pair[1],
			'lte' => fn (mixed $value, mixed $onValue): bool =>
				($pair = $this->normalisedPair(value: $value, onValue: $onValue)) !== null && $pair[0] <= $pair[1],
		];
	}//end operatorChecks()

	/**
	 * Whether the operand is a list and the row value matches any of it (`in`).
	 *
	 * @param mixed $value   The value extracted from the row.
	 * @param mixed $onValue The operand.
	 *
	 * @return bool
	 */
	private function valueInList(mixed $value, mixed $onValue): bool {
		return (is_array($onValue) === true
			&& $this->valueMatchesAnyOf(rowValue: $value, candidates: $onValue) === true);
	}//end valueInList()

	/**
	 * Whether the operand is not a list or the row value matches none of it (`notIn`).
	 *
	 * @param mixed $value   The value extracted from the row.
	 * @param mixed $onValue The operand.
	 *
	 * @return bool
	 */
	private function valueNotInList(mixed $value, mixed $onValue): bool {
		return (is_array($onValue) === false
			|| $this->valueMatchesAnyOf(rowValue: $value, candidates: $onValue) === false);
	}//end valueNotInList()

	/**
	 * Both sides normalised for a range check, or null when either side is null.
	 *
	 * Dates compare as timestamps (see normaliseForCompare()); a null on
	 * either side never satisfies a range check.
	 *
	 * @param mixed $value   The value extracted from the row.
	 * @param mixed $onValue The operand.
	 *
	 * @return array{0: mixed, 1: mixed}|null
	 */
	private function normalisedPair(mixed $value, mixed $onValue): ?array {
		$cmp = $this->normaliseForCompare(v: $value);
		$rhs = $this->normaliseForCompare(v: $onValue);
		if ($cmp === null || $rhs === null) {
			return null;
		}

		return [$cmp, $rhs];
	}//end normalisedPair()

	/**
	 * The SQL that asks for an empty or a filled column.
	 *
	 * @param bool $wantsNull True for an empty column.
	 *
	 * @return string ` IS NULL` or ` IS NOT NULL`.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function nullPredicate(bool $wantsNull): string {
		if ($wantsNull === true) {
			return ' IS NULL';
		}

		return ' IS NOT NULL';
	}//end nullPredicate()

	/**
	 * Test whether a row value matches any of the given candidates.
	 *
	 * Handles both shapes uniformly (REQ-AGG-106 / bug #2027):
	 *  - a scalar row value matches when it loosely (string-cast) equals
	 *    ANY candidate — e.g. magic-table `"1"` against candidate `1`;
	 *  - a multi-value (array) row value — a property stored as a JSON
	 *    array — matches when ANY of its members loosely equals ANY
	 *    candidate (any-overlap), instead of comparing the whole array as
	 *    a single opaque value (which never matches a scalar candidate).
	 *
	 * @param mixed $rowValue The value extracted from the row (scalar, array, or null).
	 * @param array<int|string, mixed> $candidates One or more candidate values to match against.
	 *
	 * @return bool True when the row value overlaps any candidate.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function valueMatchesAnyOf(mixed $rowValue, array $candidates): bool {
		$haystack = $rowValue;
		if (is_array($haystack) === false) {
			$haystack = [$haystack];
		}

		foreach ($haystack as $item) {
			foreach ($candidates as $candidate) {
				if ($this->scalarLooseEquals(a: $item, b: $candidate) === true) {
					return true;
				}
			}
		}

		return false;
	}//end valueMatchesAnyOf()

	/**
	 * Loose scalar equality: string-cast comparison when both sides are
	 * scalar (BUG-SVC-9 — magic-table columns come back as strings while
	 * the criterion may be int/bool/float), strict identity otherwise
	 * (null / array / object members are never coerced). When one side is a
	 * boolean the other is read as one (`'0'`/`'1'` from a TINYINT column,
	 * `'true'`/`'false'` text), because a cast `false` is `''`.
	 *
	 * @param mixed $a First value.
	 * @param mixed $b Second value.
	 *
	 * @return bool True when the two values are considered equal.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-a-boolean-filter-counts-what-the-list-endpoint-counts
	 */
	private function scalarLooseEquals(mixed $a, mixed $b): bool {
		if (is_scalar($a) === false || is_scalar($b) === false) {
			return ($a === $b);
		}

		if (is_bool($a) === true || is_bool($b) === true) {
			return self::asBoolean(value: $a) === self::asBoolean(value: $b);
		}

		return ((string)$a === (string)$b);
	}//end scalarLooseEquals()

	/**
	 * A scalar read as a boolean, or null when it spells none.
	 *
	 * @param bool|int|float|string $value The value.
	 *
	 * @return bool|null
	 */
	private static function asBoolean(bool|int|float|string $value): ?bool {
		if (is_bool($value) === true) {
			return $value;
		}

		return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
	}//end asBoolean()

	/**
	 * Coerce date-like scalars to integer timestamps for ordered comparisons.
	 *
	 * @param mixed $v The value to normalise.
	 *
	 * @return mixed Integer timestamp for date-like values, original otherwise.
	 */
	private function normaliseForCompare(mixed $v): mixed {
		if ($v instanceof DateTimeInterface) {
			return $v->getTimestamp();
		}

		if (is_string($v) === true && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) === 1) {
			try {
				return (new DateTimeImmutable($v))->getTimestamp();
			} catch (\Throwable) {
				return $v;
			}
		}

		return $v;
	}//end normaliseForCompare()

	/**
	 * Try to compute the aggregation directly in SQL on the magic table.
	 *
	 * Supports: count/sum/avg/min/max + simple equality/operator filters
	 * + optional categorical groupBy on ONE OR MORE fields (`GROUP BY a, b`
	 * → one row per distinct tuple) + optional time-bucketing. The
	 * categorical groupBy and time-bucket paths run natively on Postgres,
	 * MySQL and SQLite; the ungrouped scalar path is Postgres-only (the
	 * others fall through to the PHP fallback). A request whose `metrics`
	 * list has more than one entry goes to {@see tryNativeMultiMetric()}.
	 * With `cumulative` and a `dateBucket`, Postgres adds a
	 * `SUM(...) OVER (ORDER BY bucket)` window column; MySQL and SQLite fall
	 * through to the {@see addCumulativeColumn()} PHP post-pass, and the two
	 * MUST agree bucket for bucket (design D3).
	 *
	 * Multi-field groupBy returns each group row as
	 * `{keys: {fieldA: ..., fieldB: ...}, value}`; single-field groupBy
	 * keeps the backward-compatible `{key, value}` shape.
	 *
	 * @param NativeAggregationRequest $request The register, schema and aggregation asked.
	 *
	 * @return array|null The result fragment ('value', 'values' or 'groups'); null sends the caller to the PHP path
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function tryNativeWithSpec(NativeAggregationRequest $request): ?array {
		$spec = $request->spec;
		if ($this->nativePathDeclines(request: $request) === true) {
			return null;
		}

		if (is_array($spec['metrics']) === true && count($spec['metrics']) > 1) {
			return $this->tryNativeMultiMetric(request: $request);
		}

		return $this->tryNativeSingleMetric(request: $request);
	}//end tryNativeWithSpec()

	/**
	 * Whether the native path declines a request: SQL cannot express its metrics or grouping, or it groups on a list property.
	 *
	 * @param NativeAggregationRequest $request The register, schema and aggregation asked.
	 *
	 * @return bool True to send the caller to the PHP path.
	 */
	private function nativePathDeclines(NativeAggregationRequest $request): bool {
		$spec = $request->spec;

		return $this->nativePathCannotExpress(metrics: $spec['metrics'], groupBy: $spec['groupBy']) === true
			|| $this->groupsOnArrayProperty(groupBy: $spec['groupBy'], schema: $request->schema) === true;
	}//end nativePathDeclines()

	/**
	 * Run one metric natively, or answer null to send the caller to the PHP path.
	 *
	 * @param NativeAggregationRequest $request The register, schema and aggregation asked.
	 *
	 * @return array|null
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function tryNativeSingleMetric(NativeAggregationRequest $request): ?array {
		$spec         = $request->spec;
		$platformName = $this->detectDatabasePlatform();
		if ($this->nativeRequestSupported(request: $request, platform: $platformName) === false) {
			return null;
		}

		$query = $this->nativeQueryFor(request: $request, platform: $platformName);
		if ($query === null) {
			return null;
		}

		return $this->runNativeQuery(statement: $this->nativeStatementFor(query: $query, spec: $spec), spec: $spec);
	}//end tryNativeSingleMetric()

	/**
	 * The statement of a single-metric native query: its aggregate SQL over the
	 * spec's field, and whether the spec asks for a cumulative series.
	 *
	 * @param NativeAggregationQuery $query The query with its WHERE built.
	 * @param array<string, mixed>   $spec  The native spec (field, cumulative).
	 *
	 * @return NativeAggregationStatement
	 */
	private function nativeStatementFor(NativeAggregationQuery $query, array $spec): NativeAggregationStatement {
		return new NativeAggregationStatement(
			query: $query,
			aggSql: $this->nativeAggregateSql(query: $query, field: $spec['field']),
			cumulative: $spec['cumulative']
		);
	}//end nativeStatementFor()

	/**
	 * The native query over the schema's table with its WHERE built, or null when it cannot run.
	 *
	 * Null when the schema has no table, or when the row predicate or
	 * organisation scope cannot be expressed natively.
	 *
	 * @param NativeAggregationRequest $request  The register, schema and aggregation asked.
	 * @param string                   $platform The detected database platform.
	 *
	 * @return NativeAggregationQuery|null
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function nativeQueryFor(NativeAggregationRequest $request, string $platform): ?NativeAggregationQuery {
		$query = $this->nativeQueryShell(request: $request, platform: $platform);
		if ($query === null || $this->buildNativeWhere(query: $query, request: $request) === false) {
			return null;
		}

		$this->addNativeFilterPredicates(query: $query, filter: $request->spec['filter']);
		return $query;
	}//end nativeQueryFor()

	/**
	 * The native query over the schema's table, before its WHERE is built, or
	 * null when the schema has no table.
	 *
	 * @param NativeAggregationRequest $request  The register, schema and spec.
	 * @param string                   $platform The database platform name.
	 *
	 * @return NativeAggregationQuery|null
	 */
	private function nativeQueryShell(NativeAggregationRequest $request, string $platform): ?NativeAggregationQuery {
		$tableName = $this->magicMapper->getTableNameForRegisterSchema(register: $request->register, schema: $request->schema);
		if ($tableName === '') {
			return null;
		}

		return new NativeAggregationQuery(
			platform: $platform,
			quote: $this->identifierQuote(platform: $platform),
			tableName: $tableName,
			metric: $request->spec['metric']
		);
	}//end nativeQueryShell()

	/**
	 * Whether the native SQL supports the request's shape, metric and filter on this platform.
	 *
	 * @param NativeAggregationRequest $request  The register, schema and aggregation asked.
	 * @param string                   $platform The detected database platform.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function nativeRequestSupported(NativeAggregationRequest $request, string $platform): bool {
		$spec = $request->spec;
		return self::nativeShapeSupported(platform: $platform) === true
			&& self::nativeMetricSupported(metric: $spec['metric'], field: $spec['field']) === true
			&& self::nativeMetricFitsField(metric: $spec['metric'], field: $spec['field'], schema: $request->schema) === true
			&& self::nativeFilterSupported(filter: $spec['filter'], schema: $request->schema) === true;
	}//end nativeRequestSupported()

	/**
	 * Whether the request holds something the native SQL cannot express.
	 *
	 * A per-metric `condition` (or an `as` alias) cannot run natively:
	 * tryNativeMultiMetric() emits one aggregate per entry over the same row set,
	 * so a condition would be silently ignored. A join-qualified group field
	 * cannot either: the SQL runs against the parent table alone, so every row
	 * would land in one null bucket. The PHP path honours both.
	 *
	 * @param array|null $metrics The multi-metric list
	 * @param array|null $groupBy The group spec
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function nativePathCannotExpress(?array $metrics, ?array $groupBy): bool {
		if (is_array($metrics) === true && $this->metricsNeedPhpPath(metrics: $metrics) === true) {
			return true;
		}

		return $this->groupsOnJoinedField(groupBy: $groupBy);
	}//end nativePathCannotExpress()

	/**
	 * Whether a group field reaches into a joined schema (`parent.code`).
	 *
	 * @param array|null $groupBy The group spec
	 *
	 * @return bool
	 */
	private function groupsOnJoinedField(?array $groupBy): bool {
		foreach ($this->resolveGroupFields(groupBy: $groupBy) as $groupField) {
			if (str_contains($groupField, '.') === true) {
				return true;
			}
		}

		return false;
	}//end groupsOnJoinedField()

	/**
	 * Whether a group field is an array-type property.
	 *
	 * Its column holds the whole JSON array, so SQL `GROUP BY` would make one
	 * group per distinct array instead of one per element. The PHP path
	 * buckets each element (see groupBuckets()).
	 *
	 * @param array|null $groupBy The group spec
	 * @param Schema     $schema  The schema
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-grouping-on-an-array-property-counts-each-element
	 */
	private function groupsOnArrayProperty(?array $groupBy, Schema $schema): bool {
		$properties = $schema->getProperties();
		foreach ($this->resolveGroupFields(groupBy: $groupBy) as $groupField) {
			if (($properties[$groupField]['type'] ?? null) === 'array') {
				return true;
			}
		}

		return false;
	}//end groupsOnArrayProperty()

	/**
	 * Whether the platform runs this query shape natively.
	 *
	 * Postgres, MySQL and SQLite run every shape: the time bucket, the groups
	 * and the ungrouped scalar. The scalar used to fall through to the PHP
	 * path outside Postgres, which read up to the fallback row cap of whole
	 * objects per figure (a stat tile over 4,900 cases: ~900 ms) and
	 * truncated beyond it, though nativeAggregateSql() has had a MySQL and
	 * SQLite expression for every metric all along.
	 *
	 * @param string $platform The platform short name
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-an-ungrouped-figure-runs-as-sql-on-every-supported-database
	 */
	private static function nativeShapeSupported(string $platform): bool {
		return $platform !== 'unknown';
	}//end nativeShapeSupported()

	/**
	 * Whether the metric runs natively.
	 *
	 * A value metric (sum/avg/min/max) needs a field: without one the SQL
	 * would be malformed (BUG-SVC-7). Only `count` runs without a field.
	 *
	 * @param string      $metric The metric
	 * @param string|null $field  The field the metric aggregates
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function nativeMetricSupported(string $metric, ?string $field): bool {
		if (in_array($metric, ['count', 'sum', 'avg', 'min', 'max'], true) === false) {
			return false;
		}

		return $metric === 'count' || ($field !== null && $field !== '');
	}//end nativeMetricSupported()

	/**
	 * Whether the native SQL computes the metric right for the field's type.
	 *
	 * The native aggregate casts the column to a number (`::numeric` on
	 * PostgreSQL, `+ 0` on MySQL and SQLite). For min/max over a string
	 * property (a date, a date-time) that cast fails or yields the year, so
	 * those go to the PHP path, which compares dates as dates.
	 *
	 * @param string      $metric The metric
	 * @param string|null $field  The field the metric aggregates
	 * @param Schema      $schema The schema
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function nativeMetricFitsField(string $metric, ?string $field, Schema $schema): bool {
		if (in_array($metric, ['min', 'max'], true) === false || $field === null) {
			return true;
		}

		$properties = $schema->getProperties();
		return (($properties[$field]['type'] ?? null) !== 'string');
	}//end nativeMetricFitsField()

	/**
	 * Whether every filter translates to native SQL.
	 *
	 * Supported: a scalar, a list (implicit `in`, REQ-AGG-106 / #2027), and an
	 * operator map of in, notIn, gt, gte, lt, lte, ne and isnull. A filter on an
	 * array-type property is refused: its column holds the whole JSON array, so
	 * `=` or `IN` would compare serialised text instead of testing membership;
	 * the PHP path implements the any-overlap semantics.
	 *
	 * @param array  $filter The placeholder-resolved filter map
	 * @param Schema $schema The schema
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function nativeFilterSupported(array $filter, Schema $schema): bool {
		foreach ($filter as $value) {
			if (self::isUnsupportedOperatorMap(value: $value) === true) {
				return false;
			}
		}

		return self::filtersNoArrayProperty(filter: $filter, schema: $schema);
	}//end nativeFilterSupported()

	/**
	 * Whether a filter value is an operator map with an operator the native SQL does not render.
	 *
	 * @param mixed $value A filter value
	 *
	 * @return bool
	 */
	private static function isUnsupportedOperatorMap(mixed $value): bool {
		return is_array($value) === true && array_is_list($value) === false
			&& array_diff(array_map('strval', array_keys($value)), self::NATIVE_FILTER_OPERATORS) !== [];
	}//end isUnsupportedOperatorMap()

	/**
	 * Whether no filter is on an array-type property.
	 *
	 * @param array  $filter The placeholder-resolved filter map
	 * @param Schema $schema The schema
	 *
	 * @return bool
	 */
	private static function filtersNoArrayProperty(array $filter, Schema $schema): bool {
		$properties = $schema->getProperties();
		foreach (array_keys($filter) as $filterField) {
			if (($properties[(string) $filterField]['type'] ?? null) === 'array') {
				return false;
			}
		}

		return true;
	}//end filtersNoArrayProperty()

	/**
	 * Add the predicates every native aggregation applies before the caller's filters.
	 *
	 * This fast path bypasses MagicMapper, so it applies the list path's own
	 * rules through the shared ScanRules: the soft-delete and archive defaults,
	 * the draft and preserved lenses, the organisation boundary and the
	 * row-level read rule.
	 *
	 * @param NativeAggregationQuery   $query   The query being built
	 * @param NativeAggregationRequest $request The register, the schema and whether the caller's read rule applies (`rowRbac`)
	 *
	 * @return bool False when the organisation scope cannot be expressed in SQL
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function buildNativeWhere(NativeAggregationQuery $query, NativeAggregationRequest $request): bool {
		$table      = new ScanTable(name: $query->tableName, platform: $query->platform);
		$access     = (new ScanAccessResolver(tables: $this->magicMapper, scopes: $this->access->organizationHandler))->access(
			source: new ScanSource(register: $request->register, schema: $request->schema),
			rowRbac: $request->spec['rowRbac'] === true
		);
		$predicates = $this->scanRules()->predicates(subject: new ScanSubject(schema: $request->schema, table: $table), access: $access);
		if ($predicates === null) {
			return false;
		}

		foreach ($predicates as $predicate) {
			$query->where(predicate: $predicate->sql, bindings: $predicate->bindings);
		}

		return true;
	}//end buildNativeWhere()

	/**
	 * The shared scan rules for the current caller.
	 *
	 * @return ScanRules
	 */
<<<<<<< HEAD
	private function addLifecyclePredicates(NativeAggregationQuery $query, Schema $schema): void {
		foreach (['_deleted', '_archived'] as $column) {
			if ($query->isPostgres() === true) {
				$query->where(predicate: "({$column} IS NULL OR {$column} = 'null'::jsonb)");
				continue;
			}

			$query->where(predicate: "({$column} IS NULL OR {$column} = 'null' OR {$column} = '')");
		}

		$this->addDraftPredicate(query: $query, schema: $schema);
		$this->addPreservedPredicate(query: $query, schema: $schema);
	}//end addLifecyclePredicates()

	/**
	 * Add PreservedListLens's clause for the working set, as a list with no
	 * query has it: a preserved object stays out, on a schema that offers the
	 * regime (archiving-as-a-process-with-sign-off).
	 *
	 * @param NativeAggregationQuery $query  The query being built
	 * @param Schema                 $schema The schema
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-preservation-regime-sits-between-active-and-transferred-req-aps-006
	 */
	private function addPreservedPredicate(NativeAggregationQuery $query, Schema $schema): void {
		if ($schema->isPreservationEnabled() === false) {
			return;
		}

		$predicate = (new PreservedListLens())->clauseFor(
			listing: $this->preservedListing(query: $query, schema: $schema),
			columnPrefix: ''
		);
		if ($predicate !== null) {
			$query->where(predicate: $predicate);
		}
	}//end addPreservedPredicate()

	/**
	 * The listing that excludes preserved objects from a native query, noting
	 * whether the table still lacks the preservation column.
	 *
	 * @param NativeAggregationQuery $query  The query being built.
	 * @param Schema                 $schema The schema.
	 *
	 * @return PreservedListing
	 */
	private function preservedListing(NativeAggregationQuery $query, Schema $schema): PreservedListing {
		$missing = $this->magicMapper->getMetadataColumnHealer()->missingFor(tableName: $query->tableName);
		return new PreservedListing(
			mode: PreservedListLens::EXCLUDE,
			schema: $schema,
			platform: $query->platform,
			columnMissing: in_array(PreservedListLens::COLUMN, $missing, true)
		);
	}//end preservedListing()

	/**
	 * Add DraftListLens's clause for the mode a list with no query uses.
	 *
	 * Left out of a table that has no `_status` column (REQ-MTH-002).
	 *
	 * @param NativeAggregationQuery $query  The query being built
	 * @param Schema                 $schema The schema
	 *
	 * @return void
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function addDraftPredicate(NativeAggregationQuery $query, Schema $schema): void {
		$draftLens = new DraftListLens();
		if ($this->statusColumnMissing(query: $query) === true) {
			return;
		}

		$draftOwner     = $this->caller->userSession->getUser()?->getUID();
		$draftPredicate = $draftLens->clauseFor(
			listing: new DraftListing(mode: $draftLens->modeFor(query: [], schema: $schema), owner: self::draftOwnerBinding(owner: $draftOwner)),
			columnPrefix: ''
		);
		if ($draftPredicate === null) {
			return;
		}

		$query->where(predicate: $draftPredicate, bindings: self::draftBindings(predicate: $draftPredicate, owner: $draftOwner));
	}//end addDraftPredicate()

	/**
	 * Whether the magic table lacks the `_status` column the draft lens reads.
	 *
	 * @param NativeAggregationQuery $query The query being built
	 *
	 * @return bool
	 */
	private function statusColumnMissing(NativeAggregationQuery $query): bool {
		return in_array('_status', $this->magicMapper->getMetadataColumnHealer()->missingFor(tableName: $query->tableName), true);
	}//end statusColumnMissing()

	/**
	 * The owner placeholder of the draft lens: `?` for a signed-in caller with an id, else null.
	 *
	 * @param string|null $owner The caller's id
	 *
	 * @return string|null
	 */
	private static function draftOwnerBinding(?string $owner): ?string {
		if ($owner !== null && $owner !== '') {
			return '?';
		}

		return null;
	}//end draftOwnerBinding()

	/**
	 * The bindings of the draft predicate: the owner when the predicate carries its placeholder.
	 *
	 * @param string      $predicate The draft predicate
	 * @param string|null $owner     The caller's id
	 *
	 * @return array<int, string>
	 */
	private static function draftBindings(string $predicate, ?string $owner): array {
		if (self::draftOwnerBinding(owner: $owner) !== null && str_contains($predicate, '?') === true) {
			return [$owner];
		}

		return [];
	}//end draftBindings()

	/**
	 * The organisation scope the list path would apply to this register and schema.
	 *
	 * MagicOrganizationHandler decides; both paths render that decision. The
	 * register+schema pair goes with the question because a shared master-data
	 * declaration (REQ-SLE-001) widens the readable set for exactly that pair.
	 * Like the list (MagicSearchHandler::multitenancyApplies()), the boundary is
	 * waived when the caller reaches the rows through an RBAC rule, and widened
	 * by the org-less rows for a grant from the register cascade; both only
	 * together with the row predicate.
	 *
	 * @param NativeAggregationRequest $request The register, the schema and whether the caller's read rule applies (`rowRbac`)
	 *
	 * @return array{mode: string, uuids: array<int, string>}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess)        admitOrganisationless is a pure scope transformation
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function nativeOrganisationScope(NativeAggregationRequest $request): array {
		$schema   = $request->schema;
		$orgScope = $this->access->organizationHandler->resolveOrganizationScope(
			registerId: $request->register->getId(),
			schemaId: $schema->getId()
		);
		if ($request->spec['rowRbac'] === false) {
			return $orgScope;
		}

		return $this->rbacOrganisationScope(schema: $schema, orgScope: $orgScope);
	}//end nativeOrganisationScope()

	/**
	 * The organisation scope of a native query under row RBAC: the resolved
	 * scope as the schema's RBAC rules widen it.
	 *
	 * @param Schema                                         $schema   The schema.
	 * @param array{mode: string, uuids: array<int, string>} $orgScope The resolved organisation scope.
	 *
	 * @return array{mode: string, uuids: array<int, string>}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) admitOrganisationless is a pure scope transformation
	 */
	private function rbacOrganisationScope(Schema $schema, array $orgScope): array {
		// The list widens the boundary by the rows of the caller's conditional
		// `crossOrganisation` rules; this SQL cannot, so a mode it does not know sends the
		// aggregation to the PHP path, which reads through the list.
		if ($this->magicMapper->organisationBoundaryHasCrossOrganisationBranch(schema: $schema) === true) {
			return ['mode' => self::SCOPE_CROSS_ORGANISATION_BRANCH, 'uuids' => []];
		}

		if ($this->magicMapper->organisationBoundaryWaivedByRbac(schema: $schema) === true) {
			return ['mode' => OrganisationScopeResolverInterface::SCOPE_ALL, 'uuids' => []];
		}

		if ($this->magicMapper->organisationlessRowsAdmittedByRbac(schema: $schema) === true) {
			return OrganisationlessAdmission::admit(scope: $orgScope);
		}

		return $orgScope;
	}//end rbacOrganisationScope()

	/**
	 * Add the organisation boundary on the `_organisation` column.
	 *
	 * SQL `=` never matches NULL, so the org-less modes are spelled out rather
	 * than flattened into an equality.
	 *
	 * @param NativeAggregationQuery                     $query    The query being built
	 * @param array{mode: string, uuids: array<int, string>} $orgScope The organisation scope
	 *
	 * @return bool False for a mode this SQL cannot express, which the caller refuses
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function addOrganisationPredicate(NativeAggregationQuery $query, array $orgScope): bool {
		$orgColumn = $query->quoted(column: '_organisation');
		return match ($orgScope['mode']) {
			OrganisationScopeResolverInterface::SCOPE_ALL => true,
			OrganisationScopeResolverInterface::SCOPE_NONE => self::addOrganisationWhere(query: $query, predicate: '1 = 0'),
			OrganisationScopeResolverInterface::SCOPE_NULL_ONLY => self::addOrganisationWhere(query: $query, predicate: $orgColumn.' IS NULL'),
			OrganisationScopeResolverInterface::SCOPE_IN,
			OrganisationScopeResolverInterface::SCOPE_IN_OR_NULL => self::addOrganisationInPredicate(query: $query, orgScope: $orgScope),
			default => false,
		};
	}//end addOrganisationPredicate()

	/**
	 * Add an organisation predicate without bindings.
	 *
	 * @param NativeAggregationQuery $query     The query being built
	 * @param string                 $predicate The predicate
	 *
	 * @return bool Always true: the mode is expressed
	 */
	private static function addOrganisationWhere(NativeAggregationQuery $query, string $predicate): bool {
		$query->where(predicate: $predicate);
		return true;
	}//end addOrganisationWhere()

	/**
	 * Add the `IN` organisation predicate, with the org-less rows for SCOPE_IN_OR_NULL.
	 *
	 * @param NativeAggregationQuery                         $query    The query being built
	 * @param array{mode: string, uuids: array<int, string>} $orgScope The organisation scope
	 *
	 * @return bool Always true: the mode is expressed
	 */
	private static function addOrganisationInPredicate(NativeAggregationQuery $query, array $orgScope): bool {
		$orgColumn = $query->quoted(column: '_organisation');
		$inClause  = $orgColumn.' IN ('.self::placeholders(count: count($orgScope['uuids'])).')';
		if ($orgScope['mode'] === OrganisationScopeResolverInterface::SCOPE_IN_OR_NULL) {
			$inClause = '('.$inClause.' OR '.$orgColumn.' IS NULL)';
		}

		$query->where(predicate: $inClause, bindings: array_values($orgScope['uuids']));
		return true;
	}//end addOrganisationInPredicate()
=======
	private function scanRules(): ScanRules {
		return new ScanRules(
			lenses: new ScanListLenses(
				healer: $this->magicMapper->getMetadataColumnHealer(),
				owner: $this->caller->userSession->getUser()?->getUID()
			)
		);
	}//end scanRules()
>>>>>>> origin/main

	/**
	 * A comma-separated list of `count` placeholders.
	 *
	 * @param int $count The number of placeholders
	 *
	 * @return string
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function placeholders(int $count): string {
		return implode(', ', array_fill(0, $count, '?'));
	}//end placeholders()

	/**
	 * Add one predicate per filter, in filter order.
	 *
	 * @param NativeAggregationQuery $query  The query being built
	 * @param array                  $filter The filter map, already checked by nativeFilterSupported()
	 *
	 * @return void
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function addNativeFilterPredicates(NativeAggregationQuery $query, array $filter): void {
		foreach ($filter as $name => $value) {
			$column = $query->quoted(column: $this->sanitizeColumnName(name: (string) $name));
			$this->addNativeFilterPredicate(target: new NativeFilterColumn(query: $query, column: $column), value: $value);
		}
	}//end addNativeFilterPredicates()

	/**
	 * Add the predicate of one filter entry: a null check, a scalar
	 * equality, an implicit `in` for a list, or the operators of a map.
	 *
	 * @param NativeFilterColumn $target The query being built and the quoted column.
	 * @param mixed              $value  The entry's criterion.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function addNativeFilterPredicate(NativeFilterColumn $target, mixed $value): void {
		$query     = $target->query;
		$wantsNull = NullFilter::nullCheck(criterion: $value);
		if ($wantsNull !== null) {
			$query->where(predicate: $target->column.$this->nullPredicate(wantsNull: $wantsNull));
			return;
		}

		if (is_array($value) === false) {
			$query->where(predicate: $target->column.' = ?', bindings: [$this->bindValue(value: $value, query: $query)]);
			return;
		}

		$this->addArrayFilterPredicate(target: $target, value: $value);
	}//end addNativeFilterPredicate()

	/**
	 * Add the predicate of an array filter entry: an implicit `in` for a
	 * plain list, otherwise one predicate per operator of the map.
	 *
	 * @param NativeFilterColumn  $target The query being built and the quoted column.
	 * @param array<mixed, mixed> $value  The entry's criterion.
	 *
	 * @return void
	 */
	private function addArrayFilterPredicate(NativeFilterColumn $target, array $value): void {
		if (array_is_list($value) === true) {
			$this->addInPredicate(target: $target, list: $value);
			return;
		}

		$this->addOperatorPredicates(target: $target, operators: $value);
	}//end addArrayFilterPredicate()

	/**
	 * Add an `IN` predicate over a list; an empty list matches nothing.
	 *
	 * @param NativeFilterColumn $target The query being built and the quoted column
	 * @param array              $list   The values
	 *
	 * @return void
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function addInPredicate(NativeFilterColumn $target, array $list): void {
		if (count($list) === 0) {
			$target->query->where(predicate: '1 = 0');
			return;
		}

		$target->query->where(
			predicate: $target->column.' IN ('.self::placeholders(count: count($list)).')',
			bindings: $this->listBindings(list: $list, query: $target->query)
		);
	}//end addInPredicate()

	/**
	 * Add a `NOT IN` predicate over a list; an empty list excludes nothing.
	 *
	 * @param NativeFilterColumn $target The query being built and the quoted column
	 * @param array              $list   The values
	 *
	 * @return void
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function addNotInPredicate(NativeFilterColumn $target, array $list): void {
		if (count($list) === 0) {
			$target->query->where(predicate: '1 = 1');
			return;
		}

		$target->query->where(
			predicate: $target->column.' NOT IN ('.self::placeholders(count: count($list)).')',
			bindings: $this->listBindings(list: $list, query: $target->query)
		);
	}//end addNotInPredicate()

	/**
	 * The bindings of a list predicate, in list order.
	 *
	 * @param array                  $list  The values
	 * @param NativeAggregationQuery $query The query they bind into
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function listBindings(array $list, NativeAggregationQuery $query): array {
		return array_map(fn (mixed $item): string => $this->bindValue(value: $item, query: $query), array_values($list));
	}//end listBindings()

	/**
	 * Add the predicates of an operator map such as `{gte: 1, lt: 5}`, in map order.
	 *
	 * @param NativeFilterColumn $target    The query being built and the quoted column
	 * @param array              $operators The operator map
	 *
	 * @return void
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function addOperatorPredicates(NativeFilterColumn $target, array $operators): void {
		foreach ($operators as $op => $operand) {
			$this->addOperatorPredicate(target: $target, term: new NativeOperatorTerm(operator: (string) $op, operand: $operand));
		}
	}//end addOperatorPredicates()

	/**
	 * Add the predicate of one operator-map term; an operator the SQL does not know adds none.
	 *
	 * @param NativeFilterColumn $target The query being built and the quoted column
	 * @param NativeOperatorTerm $term   The operator and its operand
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) NullFilter is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function addOperatorPredicate(NativeFilterColumn $target, NativeOperatorTerm $term): void {
		if ($term->operator === 'in' || $term->operator === 'notIn') {
			$this->addListOperatorPredicate(target: $target, term: $term);
			return;
		}

		if ($term->operator === NullFilter::ISNULL_OPERATOR) {
			$target->query->where(
				predicate: $target->column.$this->nullPredicate(wantsNull: NullFilter::isNullOperatorAsksForNull(value: $term->operand))
			);
			return;
		}

		$this->addComparisonPredicate(target: $target, term: $term);
	}//end addOperatorPredicate()

	/**
	 * Add an `in` or `notIn` term; an operand that is not a list counts as an empty list.
	 *
	 * @param NativeFilterColumn $target The query being built and the quoted column
	 * @param NativeOperatorTerm $term   The `in` or `notIn` term
	 *
	 * @return void
	 */
	private function addListOperatorPredicate(NativeFilterColumn $target, NativeOperatorTerm $term): void {
		$list = [];
		if (is_array($term->operand) === true) {
			$list = $term->operand;
		}

		if ($term->operator === 'notIn') {
			$this->addNotInPredicate(target: $target, list: $list);
			return;
		}

		$this->addInPredicate(target: $target, list: $list);
	}//end addListOperatorPredicate()

	/**
	 * Add a comparison term (`gt`, `gte`, `lt`, `lte`, `ne`); any other operator adds nothing.
	 *
	 * @param NativeFilterColumn $target The query being built and the quoted column
	 * @param NativeOperatorTerm $term   The term
	 *
	 * @return void
	 */
	private function addComparisonPredicate(NativeFilterColumn $target, NativeOperatorTerm $term): void {
		$comparison = (self::tables()['nativeComparisons'][$term->operator] ?? null);
		if ($comparison !== null) {
			$target->query->where(
				predicate: $target->column.' '.$comparison.' ?',
				bindings: [$this->bindValue(value: $term->operand, query: $target->query)]
			);
		}
	}//end addComparisonPredicate()

	/**
	 * The aggregate expression of the query's metric over a field.
	 *
	 * Postgres needs explicit `::numeric` casts because magic-table data columns
	 * are jsonb-shaped; MySQL and SQLite convert implicitly. NULLIF guards
	 * against the empty strings a jsonb-to-text cast produces.
	 *
	 * @param NativeAggregationQuery $query The query being built
	 * @param string|null            $field The field to aggregate
	 *
	 * @return string
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function nativeAggregateSql(NativeAggregationQuery $query, ?string $field): string {
		if ($query->metric === 'count') {
			return 'COUNT(*)';
		}

		$aggCol = null;
		if ($field !== null) {
			$aggCol = $query->quoted(column: $this->sanitizeColumnName(name: $field));
		}

		$function = strtoupper($query->metric);
		if ($query->isPostgres() === true) {
			return $function.'(NULLIF('.$aggCol.'::text, \'\')::numeric)';
		}

		return $function.'(NULLIF('.$aggCol.', \'\') + 0)';
	}//end nativeAggregateSql()

	/**
	 * Run the native statement for the query's shape.
	 *
	 * A failing statement (missing table or column) answers null, which sends
	 * the caller to the PHP path.
	 *
	 * @param NativeAggregationStatement $statement The built query, its aggregate expression and the running-total flag
	 * @param array<string, mixed>       $spec      The native request's spec (its `dateBucket` and `groupBy`)
	 *
	 * @return array|null
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function runNativeQuery(NativeAggregationStatement $statement, array $spec): ?array {
		// Inside a caller's transaction (an import saving objects) a failing
		// statement aborts that whole transaction on PostgreSQL, catch or not:
		// every later statement is refused with SQLSTATE 25P02. A savepoint
		// keeps the failure to this query, so the PHP path can take over and
		// the caller's transaction goes on. A schema whose table is not created
		// yet (a fresh install importing its first objects) is the usual case.
		$savepoint = $this->db->inTransaction();
		if ($savepoint === true) {
			$this->db->beginTransaction();
		}

		try {
			$result = $this->runNativeQueryForShape(statement: $statement, spec: $spec);
			$this->commitSavepoint(open: $savepoint);

			return $result;
		} catch (\Throwable $e) {
			$this->rollBackSavepoint(open: $savepoint);

			return null;
		}
	}//end runNativeQuery()

	/**
	 * Release the native query's savepoint, when one was opened.
	 *
	 * @param bool $open Whether the query opened a savepoint.
	 *
	 * @return void
	 */
	private function commitSavepoint(bool $open): void {
		if ($open === true) {
			$this->db->commit();
		}
	}//end commitSavepoint()

	/**
	 * Roll the native query's savepoint back, when one was opened, so the caller's transaction goes on.
	 *
	 * @param bool $open Whether the query opened a savepoint.
	 *
	 * @return void
	 */
	private function rollBackSavepoint(bool $open): void {
		if ($open === true) {
			$this->db->rollBack();
		}
	}//end rollBackSavepoint()

	/**
	 * Run the native statement for the query's shape: bucketed, grouped or scalar.
	 *
	 * @param NativeAggregationStatement $statement The built query, its aggregate expression and the running-total flag
	 * @param array<string, mixed>       $spec      The native request's spec (its `dateBucket` and `groupBy`)
	 *
	 * @return array
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function runNativeQueryForShape(NativeAggregationStatement $statement, array $spec): array {
		if ($spec['dateBucket'] !== null) {
			return $this->runNativeBucketQuery(statement: $statement, dateBucket: $spec['dateBucket']);
		}

		$groupFields = $this->resolveGroupFields(groupBy: $spec['groupBy']);
		if (count($groupFields) > 0) {
			return $this->runNativeGroupedQuery(statement: $statement, groupFields: $groupFields);
		}

		return $this->runNativeScalarQuery(statement: $statement);
	}//end runNativeQueryForShape()

	/**
	 * Run a time-bucketed series.
	 *
	 * The bucket bounds are added as `field >= start AND field < end`. On
	 * Postgres the running total is a `SUM(...) OVER (ORDER BY bucket)` window
	 * column (REQ-AGG-103); MySQL and SQLite compute it in the
	 * addCumulativeColumn() PHP post-pass, and the two must agree bucket for
	 * bucket (design D3, pinned by AggregationRunnerCumulativeTest).
	 *
	 * @param NativeAggregationStatement $statement  The built query, its aggregate expression and the running-total flag
	 * @param array                      $dateBucket The time-bucket spec ({field, start, end, gap})
	 *
	 * @return array{groups: array<int, array{key: string, value: int|float|null, cumulative?: int|float|null}>}
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function runNativeBucketQuery(NativeAggregationStatement $statement, array $dateBucket): array {
		$query = $statement->query;
		$stmt  = $this->prepareNativeBucketStatement(statement: $statement, dateBucket: $dateBucket);
		$stmt->execute($this->nativeBucketBindings(query: $query, dateBucket: $dateBucket));

		$groups = [];
		while (($row = $stmt->fetch()) !== false) {
			$groups[] = $this->nativeBucketRow(row: $row, statement: $statement);
		}

		if ($statement->cumulative === true && $query->isPostgres() === false) {
			$groups = $this->addCumulativeColumn(groups: $groups);
		}

		return ['groups' => $groups];
	}//end runNativeBucketQuery()

	/**
	 * The prepared date-bucket statement: one row per bucket inside the bucket range, with the
	 * running total as a window column when the database computes it.
	 *
	 * @param NativeAggregationStatement $statement  The native statement parts.
	 * @param array<string, mixed>       $dateBucket The dateBucket spec (field, gap, range).
	 *
	 * @return \OCP\DB\IPreparedStatement The prepared statement.
	 */
	private function prepareNativeBucketStatement(NativeAggregationStatement $statement, array $dateBucket): \OCP\DB\IPreparedStatement {
		$query     = $statement->query;
		$bucketCol = $query->quoted(column: $this->sanitizeColumnName(name: (string) $dateBucket['field']));
		$target    = new NativeFilterColumn(query: $query, column: $bucketCol);

		$cumulativeSelect = $this->cumulativeSelectSql(statement: $statement);
		$bucketExpr       = $this->nativeBucketExpression(column: $target, gap: (string) $dateBucket['gap']);
		$boundedWhere     = $query->whereSql().' AND '.$bucketCol.' >= ? AND '.$bucketCol.' < ?';
		return $this->db->prepare(
			"SELECT {$bucketExpr} AS bucket, {$statement->aggSql} AS agg{$cumulativeSelect}
                         FROM {$query->table()}
                         WHERE {$boundedWhere}
                         GROUP BY bucket
                         ORDER BY bucket"
		);
	}//end prepareNativeBucketStatement()

	/**
	 * The running-total column of a bucketed statement, or '' when the
	 * statement does not ask for a windowed total.
	 *
	 * @param NativeAggregationStatement $statement The native statement parts.
	 *
	 * @return string
	 */
	private function cumulativeSelectSql(NativeAggregationStatement $statement): string {
		if ($statement->windowedTotal() === false) {
			return '';
		}

		return ", SUM({$statement->aggSql}) OVER (ORDER BY bucket) AS cumulative_agg";
	}//end cumulativeSelectSql()

	/**
	 * The bindings of a time-bucketed series in placeholder order.
	 *
	 * The WHERE bindings come first and the bucket bounds last; on Postgres the
	 * gap goes in front, for the `date_trunc(?, ...)` in the SELECT list.
	 *
	 * @param NativeAggregationQuery $query      The built query
	 * @param array                  $dateBucket The time-bucket spec ({field, start, end, gap})
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function nativeBucketBindings(NativeAggregationQuery $query, array $dateBucket): array {
		$bindings   = $query->bindings();
		$bindings[] = $this->bindValue(value: $dateBucket['start']);
		$bindings[] = $this->bindValue(value: $dateBucket['end']);
		if ($query->isPostgres() === true) {
			array_unshift($bindings, (string) $dateBucket['gap']);
		}

		return $bindings;
	}//end nativeBucketBindings()

	/**
	 * One bucket of a time-bucketed series.
	 *
	 * @param array                      $row       The fetched row
	 * @param NativeAggregationStatement $statement The statement; its metric, and whether the row carries a native running total
	 *
	 * @return array{key: string, value: int|float|null, cumulative?: int|float|null}
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function nativeBucketRow(array $row, NativeAggregationStatement $statement): array {
		$metric = $statement->query->metric;
		$group  = [
			'key'   => $this->coerceBucketKey(raw: $row['bucket']),
			'value' => $this->coerceAggregateValue(raw: $row['agg'], metric: $metric),
		];
		if ($statement->windowedTotal() === true) {
			$group['cumulative'] = $this->coerceAggregateValue(raw: ($row['cumulative_agg'] ?? null), metric: $metric);
		}

		return $group;
	}//end nativeBucketRow()

	/**
	 * The platform's bucketing expression for a column and gap.
	 *
	 * Postgres binds the gap into `date_trunc`; MySQL and SQLite emit literal
	 * format strings from the closed gap vocabulary AggregationQuery::create() validates.
	 *
	 * @param NativeFilterColumn $column The built query and the quoted bucket column
	 * @param string             $gap    The bucket gap
	 *
	 * @return string
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function nativeBucketExpression(NativeFilterColumn $column, string $gap): string {
		if ($column->query->isPostgres() === true) {
			return 'date_trunc(?, '.$column->column.')::text';
		}

		if ($column->query->platform === 'mysql') {
			return $this->mysqlBucketExpression(column: $column->column, gap: $gap);
		}

		return $this->sqliteBucketExpression(column: $column->column, gap: $gap);
	}//end nativeBucketExpression()

	/**
	 * Run a categorical grouped aggregate, single-field or multi-field.
	 *
	 * @param NativeAggregationStatement $statement   The built query and its aggregate expression
	 * @param array                      $groupFields The ordered group fields
	 *
	 * @return array{groups: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function runNativeGroupedQuery(NativeAggregationStatement $statement, array $groupFields): array {
		$query       = $statement->query;
		$selectParts = [];
		$groupCols   = [];
		foreach ($groupFields as $index => $groupField) {
			$groupCol      = $query->quoted(column: $this->sanitizeColumnName(name: $groupField));
			$groupCols[]   = $groupCol;
			$selectParts[] = $groupCol.' AS g'.$index;
		}

		$selectSql = implode(', ', $selectParts);
		$groupSql  = implode(', ', $groupCols);
		$stmt      = $this->db->prepare(
			"SELECT {$selectSql}, {$statement->aggSql} AS agg
                             FROM {$query->table()}
                             WHERE {$query->whereSql()}
                             GROUP BY {$groupSql}"
		);
		$stmt->execute($query->bindings());

		$groups = [];
		while (($row = $stmt->fetch()) !== false) {
			$groups[] = self::nativeGroupKeys(row: $row, groupFields: $groupFields)
				+ ['value' => self::nativeGroupValue(raw: $row['agg'], metric: $query->metric)];
		}

		return ['groups' => $groups];
	}//end runNativeGroupedQuery()

	/**
	 * The key of one group of a grouped aggregate: `{key}`, or `{keys}` for several group fields.
	 *
	 * @param array $row         The fetched row
	 * @param array $groupFields The ordered group fields
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function nativeGroupKeys(array $row, array $groupFields): array {
		if (count($groupFields) === 1) {
			return ['key' => ($row['g0'] ?? null)];
		}

		$keys = [];
		foreach ($groupFields as $index => $groupField) {
			$keys[$groupField] = ($row['g'.$index] ?? null);
		}

		return ['keys' => $keys];
	}//end nativeGroupKeys()

	/**
	 * The value of one group of a grouped aggregate.
	 *
	 * @param mixed  $raw    The fetched aggregate
	 * @param string $metric The metric
	 *
	 * @return int|float|null
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private static function nativeGroupValue(mixed $raw, string $metric): int|float|null {
		if ($metric !== 'count' && (is_string($raw) === true || is_float($raw) === true)) {
			// SQLite hands SUM/AVG over a REAL column back as a PHP float: an (int) cast turned 1.5 into 1.
			return (float) $raw;
		}

		if ($raw !== null) {
			return (int) $raw;
		}

		return null;
	}//end nativeGroupValue()

	/**
	 * Run an ungrouped aggregate.
	 *
	 * @param NativeAggregationStatement $statement The built query and its aggregate expression
	 *
	 * @return array{value: int|float|string|null}
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function runNativeScalarQuery(NativeAggregationStatement $statement): array {
		$query = $statement->query;
		$stmt  = $this->db->prepare("SELECT {$statement->aggSql} AS agg FROM {$query->table()} WHERE {$query->whereSql()}");
		$stmt->execute($query->bindings());
		$row   = $stmt->fetch();
		$value = null;
		if ($row !== false) {
			$value = $row['agg'];
		}

		return ['value' => $this->scalarAggValue(metric: $query->metric, value: $value)];
	}//end runNativeScalarQuery()

	/**
	 * The value of a native scalar aggregate as the API reports it: an int for
	 * count (0 when empty), a float for a numeric string, otherwise as read.
	 *
	 * @param string $metric The metric that was computed.
	 * @param mixed  $value  The raw `agg` column, null when no row came back.
	 *
	 * @return mixed
	 */
	private function scalarAggValue(string $metric, mixed $value): mixed {
		if ($metric === 'count') {
			return (int) ($value ?? 0);
		}

		if (is_string($value) === true) {
			return (float) $value;
		}

		return $value;
	}//end scalarAggValue()

	/**
	 * Multi-metric native dispatch (REQ-AGG-102).
	 *
	 * Runs the single-metric native path in {@see tryNativeWithSpec()}
	 * once per requested `{metric, field}` entry — reusing its dialect
	 * branching and filter translation verbatim, with zero new SQL surface
	 * — and merges the per-metric results into one `values` map (ungrouped)
	 * or one `values` map per group (categorical groupBy). Trades one SQL
	 * round-trip per metric for reusing the already-proven single-metric
	 * query builder; acceptable for ad-hoc dashboard widgets, which are not
	 * a hot loop.
	 *
	 * Any single metric bailing to null (e.g. a filter the native SQL cannot
	 * express) bails the WHOLE multi-metric attempt to the PHP
	 * fallback, so the response is never a partial native/partial-PHP mix.
	 * Not used for the time-bucket (`dateBucket`) path — mutually exclusive
	 * with multi-metric, rejected upstream by AggregationQuery::create().
	 *
	 * @param NativeAggregationRequest $request The register, schema and aggregation asked: its
	 *                                          placeholder-resolved filter, optional group spec,
	 *                                          metric entries (>1) and whether the caller's
	 *                                          read-rule row predicate applies.
	 *
	 * @return array{values: AggValues}
	 *                                  |array{groups: array<int, array{key?: mixed, keys?: array<string, mixed>, values: AggValues}>}
	 *                                  |null
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function tryNativeMultiMetric(NativeAggregationRequest $request): ?array {
		$perMetric = $this->nativePerMetric(request: $request);
		if ($perMetric === null) {
			return null;
		}

		$groupFields = $this->resolveGroupFields(groupBy: $request->spec['groupBy']);
		if (count($groupFields) === 0) {
			$ungroupedValues = [];
			foreach ($perMetric as [$responseKey, $single]) {
				$ungroupedValues[$responseKey] = ($single['value'] ?? null);
			}

			return ['values' => $ungroupedValues];
		}

		return ['groups' => $this->mergeNativeMetricGroups(perMetric: $perMetric, isMulti: count($groupFields) > 1)];
	}//end tryNativeMultiMetric()

	/**
	 * Run each metric entry natively, in order; null as soon as one cannot run.
	 *
	 * One metric that cannot run natively bails the whole multi-metric
	 * attempt so the caller falls through to a single, consistent
	 * PHP-fallback computation.
	 *
	 * @param NativeAggregationRequest $request The register, schema and aggregation asked.
	 *
	 * @return list<array{0: string, 1: array<string, mixed>}>|null Response key and native result per entry.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function nativePerMetric(NativeAggregationRequest $request): ?array {
		$perMetric = [];
		foreach ($request->spec['metrics'] as $entry) {
			$single = $this->nativeSingleMetric(request: $request, entry: $entry);
			if ($single === null) {
				return null;
			}

			$perMetric[] = [
				AggregationQuery::metricResponseKey(metric: $entry['metric'], field: ($entry['field'] ?? null)),
				$single,
			];
		}

		return $perMetric;
	}//end nativePerMetric()

	/**
	 * The native result of one metric entry of a multi-metric spec, without a date bucket.
	 *
	 * @param NativeAggregationRequest $request The multi-metric request.
	 * @param array<string, mixed>     $entry   One metrics entry (metric, field).
	 *
	 * @return array<string, mixed>|null The native result, or null when the native path declines.
	 */
	private function nativeSingleMetric(NativeAggregationRequest $request, array $entry): ?array {
		return $this->tryNativeWithSpec(
			request: new NativeAggregationRequest(
				register: $request->register,
				schema: $request->schema,
				spec: $this->singleMetricSpec(spec: $request->spec, entry: $entry)
			)
		);
	}//end nativeSingleMetric()

	/**
	 * The spec of one metrics entry: the entry's metric and field with the
	 * multi-metric spec's filter, grouping and row RBAC, and no date bucket.
	 *
	 * @param array<string, mixed> $spec  The multi-metric spec.
	 * @param array<string, mixed> $entry One metrics entry (metric, field).
	 *
	 * @return array<string, mixed>
	 */
	private function singleMetricSpec(array $spec, array $entry): array {
		return $this->entrySpec(
			metric: $entry['metric'],
			field: ($entry['field'] ?? null),
			rest: [
				'filter'     => $spec['filter'],
				'groupBy'    => $spec['groupBy'],
				'dateBucket' => null,
				'rowRbac'    => $spec['rowRbac'],
			]
		);
	}//end singleMetricSpec()

	/**
	 * The native spec for one metric/field pair of a multi-entry spec.
	 *
	 * The typed parameters reject a non-string metric or field (TypeError)
	 * instead of letting it reach the native SQL path.
	 *
	 * @param string               $metric The entry's metric.
	 * @param string|null          $field  The entry's field, null for count.
	 * @param array<string, mixed> $rest   The other spec keys.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function entrySpec(string $metric, ?string $field, array $rest): array {
		return ['metric' => $metric, 'field' => $field] + $rest;
	}//end entrySpec()

	/**
	 * Merge the per-metric groups into one `values` map per group, in first-seen group order.
	 *
	 * @param list<array{0: string, 1: array<string, mixed>}> $perMetric Response key and native result per entry.
	 * @param bool                                            $isMulti   Whether groups carry a `keys` tuple.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function mergeNativeMetricGroups(array $perMetric, bool $isMulti): array {
		$keyName     = $this->nativeGroupKeyName(isMulti: $isMulti);
		$mergedByKey = [];
		foreach ($perMetric as [$responseKey, $single]) {
			foreach (($single['groups'] ?? []) as $group) {
				$keyData  = ($group[$keyName] ?? $this->emptyGroupKey(isMulti: $isMulti));
				$tupleKey = (string)json_encode($keyData);
				$mergedByKey[$tupleKey] ??= [$keyName => $keyData, 'values' => []];
				$mergedByKey[$tupleKey]['values'][$responseKey] = ($group['value'] ?? null);
			}
		}

		return array_values($mergedByKey);
	}//end mergeNativeMetricGroups()

	/**
	 * The name of a native group's key: `keys` for a composite grouping,
	 * else `key`.
	 *
	 * @param bool $isMulti Whether groups carry a `keys` tuple.
	 *
	 * @return string
	 */
	private function nativeGroupKeyName(bool $isMulti): string {
		if ($isMulti === true) {
			return 'keys';
		}

		return 'key';
	}//end nativeGroupKeyName()

	/**
	 * The key of a native group that carries none: an empty tuple for a
	 * composite grouping, else null.
	 *
	 * @param bool $isMulti Whether groups carry a `keys` tuple.
	 *
	 * @return array<int, mixed>|null
	 */
	private function emptyGroupKey(bool $isMulti): ?array {
		if ($isMulti === true) {
			return [];
		}

		return null;
	}//end emptyGroupKey()

	/**
	 * Coerce a raw native-SQL aggregate column value (`agg` or, for
	 * REQ-AGG-103, `cumulative_agg`) to the same numeric type the
	 * time-bucket path has always returned: `float` for a non-count
	 * metric whose driver returned a numeric string (Postgres numeric
	 * casts round-trip as strings), `int` otherwise (including `count`),
	 * `null` when the row column itself is `null`.
	 *
	 * Extracted so the per-bucket `value` and the running-total
	 * `cumulative` column (same SQL row, same metric) are coerced
	 * identically — the pre-existing inline logic this replaces is
	 * unchanged, just shared between the two columns.
	 *
	 * @param mixed $raw The raw column value from the DB row.
	 * @param string $metric One of count/sum/avg/min/max.
	 *
	 * @return int|float|null The coerced value.
	 */
	private function coerceAggregateValue(mixed $raw, string $metric): int|float|null {
		if ($metric !== 'count' && (is_string($raw) === true || is_float($raw) === true)) {
			// SQLite hands SUM/AVG over a REAL column back as a PHP float: an (int) cast turned 1.5 into 1.
			return (float)$raw;
		}

		if ($raw !== null) {
			return (int)$raw;
		}

		return null;
	}//end coerceAggregateValue()

	/**
	 * Coerce a Postgres date_trunc bucket label to a stable
	 * ISO-8601-UTC string (`Y-m-d\TH:i:s\Z`).
	 *
	 * The Postgres `date_trunc()::text` cast returns values like
	 * `2026-05-21 00:00:00+00`,
	 * `2026-05-21 00:00:00` (depending on the column timezone), or
	 * `2026-05-21 13:00:00`. We need a stable wire format that the
	 * client can parse identically across Postgres versions / timezone
	 * settings AND across the PHP-fallback path on non-Postgres
	 * databases.
	 *
	 * @param mixed $raw Raw bucket value from the DB row (typically a string).
	 *
	 * @return string ISO-8601-UTC `Y-m-d\TH:i:s\Z` bucket label, or the
	 *                original string when it can't be parsed (defensive).
	 */
	private function coerceBucketKey(mixed $raw): string {
		if ($raw instanceof DateTimeInterface) {
			return $raw->format('Y-m-d\TH:i:s\Z');
		}

		if (is_string($raw) === false) {
			return (string)$raw;
		}

		// BUG-SVC-4: Postgres emits date/timestamp text WITHOUT a timezone
		// designator (e.g. "2026-06-01 00:00:00"). strtotime() parses such
		// offset-less text in the SERVER timezone, then gmdate() re-expresses
		// it as UTC, shifting every bucket label by the server's UTC offset
		// (e.g. CET buckets land an hour early). Parse offset-less shapes as
		// UTC explicitly; only fall back to strtotime for offset-bearing text.
		if (self::hasTimezoneDesignator(raw: $raw) === false) {
			$utcKey = self::offsetLessBucketKey(raw: $raw);
			if ($utcKey !== null) {
				return $utcKey;
			}
		}

		return self::offsetBucketKey(raw: $raw);
	}//end coerceBucketKey()

	/**
	 * Whether bucket text ends in a timezone designator (`Z`, `+02:00`, `-0500`).
	 *
	 * @param string $raw The bucket text.
	 *
	 * @return bool
	 */
	private static function hasTimezoneDesignator(string $raw): bool {
		return (preg_match('/(Z|[+-]\d{2}:?\d{2})$/', trim($raw)) === 1);
	}//end hasTimezoneDesignator()

	/**
	 * The bucket key of an offset-less bucket text, read as UTC; null for an unknown shape.
	 *
	 * @param string $raw The bucket text, without a timezone designator.
	 *
	 * @return string|null ISO-8601-UTC `Y-m-d\TH:i:s\Z` bucket label, or null.
	 */
	private static function offsetLessBucketKey(string $raw): ?string {
		// `!` on the date-only shape: without it createFromFormat() takes
		// the missing time of day from the wall clock, so a day bucket
		// would be labelled with the moment of the request.
		$formats = ['Y-m-d H:i:s', 'Y-m-d\TH:i:s', 'Y-m-d H:i', '!Y-m-d'];
		foreach ($formats as $format) {
			$parsed = DateTimeImmutable::createFromFormat($format, trim($raw), new DateTimeZone('UTC'));
			if ($parsed !== false) {
				return $parsed->format('Y-m-d\TH:i:s\Z');
			}
		}

		return null;
	}//end offsetLessBucketKey()

	/**
	 * The bucket key of an offset-bearing (or otherwise unhandled) bucket text.
	 *
	 * Strtotime understands the embedded offset, so converting to UTC via gmdate
	 * is correct here; text it cannot read is returned as is.
	 *
	 * @param string $raw The bucket text.
	 *
	 * @return string ISO-8601-UTC `Y-m-d\TH:i:s\Z` bucket label, or the original text.
	 */
	private static function offsetBucketKey(string $raw): string {
		$stamp = strtotime($raw);
		if ($stamp === false) {
			return $raw;
		}

		return gmdate('Y-m-d\TH:i:s\Z', $stamp);
	}//end offsetBucketKey()

	/**
	 * Detect the active database platform short name.
	 *
	 * Returns one of `postgres`, `mysql`, `sqlite`, or `unknown`. Used to
	 * pick the matching native-bucketing path in
	 * {@see tryNativeWithSpec()} and to annotate the response
	 * `backend` field in {@see runAdhoc()}.
	 *
	 * @return string Lower-case platform short name.
	 */
	private function detectDatabasePlatform(): string {
		$platformClass = $this->db->getDatabasePlatform()::class;
		if (stripos($platformClass, 'PostgreSQL') !== false) {
			return 'postgres';
		}

		if (stripos($platformClass, 'MySQL') !== false || stripos($platformClass, 'MariaDB') !== false) {
			return 'mysql';
		}

		if (stripos($platformClass, 'SQLite') !== false) {
			return 'sqlite';
		}

		return 'unknown';
	}//end detectDatabasePlatform()

	/**
	 * Identifier-quoting character for the given platform.
	 *
	 * Postgres and SQLite use double-quotes; MySQL uses backticks.
	 *
	 * @param string $platform Platform short name from {@see detectDatabasePlatform()}.
	 *
	 * @return string The quoting character to wrap identifiers.
	 */
	private function identifierQuote(string $platform): string {
		if ($platform === 'mysql') {
			return '`';
		}

		return '"';
	}//end identifierQuote()

	/**
	 * Emit a MySQL `DATE_FORMAT`-based bucket expression for the given gap.
	 *
	 * The gap vocabulary is closed (seven entries) and validated upstream
	 * by {@see AggregationQuery::create()}. The format strings produce
	 * the canonical `Y-m-d\TH:i:s\Z` wire shape so the round-trip
	 * through {@see coerceBucketKey()} is an identity transform on
	 * MySQL output.
	 *
	 * @param string $column Identifier-quoted column reference.
	 * @param string $gap Validated gap unit.
	 *
	 * @return string The full bucket SQL expression (without the `AS bucket` alias).
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 */
	private function mysqlBucketExpression(string $column, string $gap): string {
		if ($gap === 'week') {
			// ISO-Monday week-start: back-shift by ((DAYOFWEEK - 1 - 1) % 7)
			// days, but MySQL's DAYOFWEEK starts on Sunday=1 so the actual
			// expression is `((DAYOFWEEK(field) + 5) MOD 7)` which produces
			// 0 for Monday, 6 for Sunday — exactly the shift we need to
			// reach the previous (or current) Monday.
			return 'DATE_FORMAT(' . $column . ' - INTERVAL ((DAYOFWEEK(' . $column . ') + 5) MOD 7) DAY, \'%Y-%m-%dT00:00:00Z\')';
		}

		if ($gap === 'quarter') {
			return sprintf(
				'CONCAT(YEAR(%1$s), \'-\', LPAD(((QUARTER(%1$s) - 1) * 3 + 1), 2, \'0\'), \'-01T00:00:00Z\')',
				$column
			);
		}

		return 'DATE_FORMAT(' . $column . ', \'' . $this->mysqlBucketFormat(gap: $gap) . '\')';
	}//end mysqlBucketExpression()

	/**
	 * The MySQL DATE_FORMAT pattern that truncates a timestamp to the start
	 * of its bucket, for the gaps a format alone can express.
	 *
	 * @param string $gap Validated gap unit.
	 *
	 * @return string
	 */
	private function mysqlBucketFormat(string $gap): string {
		return match ($gap) {
			'minute' => '%Y-%m-%dT%H:%i:00Z',
			'hour' => '%Y-%m-%dT%H:00:00Z',
			'day' => '%Y-%m-%dT00:00:00Z',
			'month' => '%Y-%m-01T00:00:00Z',
			'year' => '%Y-01-01T00:00:00Z',
			default => '%Y-%m-%dT00:00:00Z',
		};
	}//end mysqlBucketFormat()

	/**
	 * Emit a SQLite `strftime`-based bucket expression for the given gap.
	 *
	 * Mirrors {@see mysqlBucketExpression()} for the SQLite strftime
	 * vocabulary. The `weekday 0` modifier in SQLite jumps forward to
	 * the next Sunday (UTC); subtracting six days yields the previous
	 * Monday — matching ISO-week-start semantics.
	 *
	 * @param string $column Identifier-quoted column reference.
	 * @param string $gap Validated gap unit.
	 *
	 * @return string The full bucket SQL expression (without the `AS bucket` alias).
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 */
	private function sqliteBucketExpression(string $column, string $gap): string {
		if ($gap === 'week') {
			return 'strftime(\'%Y-%m-%dT00:00:00Z\', ' . $column . ', \'weekday 0\', \'-6 days\')';
		}

		if ($gap === 'quarter') {
			return $this->sqliteQuarterExpression(column: $column);
		}

		$format = self::bucketFormat(engine: 'sqlite', gap: $gap);

		return 'strftime(\'' . $format . '\', ' . $column . ')';
	}//end sqliteBucketExpression()

	/**
	 * The SQLite expression that truncates a column to the first day of its
	 * quarter, as an ISO-8601-UTC label.
	 *
	 * @param string $column Identifier-quoted column reference.
	 *
	 * @return string The quarter bucket SQL expression.
	 */
	private function sqliteQuarterExpression(string $column): string {
		$parts = [];
		$parts[] = sprintf('CASE WHEN CAST(strftime(\'%%m\', %1$s) AS INTEGER) <= 3', $column);
		$parts[] = sprintf('THEN strftime(\'%%Y-01-01T00:00:00Z\', %1$s)', $column);
		$parts[] = sprintf('WHEN CAST(strftime(\'%%m\', %1$s) AS INTEGER) <= 6', $column);
		$parts[] = sprintf('THEN strftime(\'%%Y-04-01T00:00:00Z\', %1$s)', $column);
		$parts[] = sprintf('WHEN CAST(strftime(\'%%m\', %1$s) AS INTEGER) <= 9', $column);
		$parts[] = sprintf('THEN strftime(\'%%Y-07-01T00:00:00Z\', %1$s)', $column);
		$parts[] = sprintf('ELSE strftime(\'%%Y-10-01T00:00:00Z\', %1$s) END', $column);

		return implode(' ', $parts);
	}//end sqliteQuarterExpression()

	/**
	 * Convert a value to its SQL bind shape.
	 *
	 * DateTimeImmutable values come from the PlaceholderResolver
	 * (e.g. `$startOfMonth`) — coerce them to ISO-8601 so they bind
	 * cleanly against text/date columns. A boolean binds as `true`/`false`
	 * on Postgres and as `1`/`0` elsewhere: MySQL and SQLite store a boolean
	 * column as an integer and read the text `'true'` as 0. Other values
	 * pass through as strings.
	 *
	 * @param mixed                       $value Raw value to bind.
	 * @param NativeAggregationQuery|null $query The query it binds into; null binds booleans as on Postgres.
	 *
	 * @return string SQL-ready string representation.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-a-boolean-filter-counts-what-the-list-endpoint-counts
	 */
	private function bindValue(mixed $value, ?NativeAggregationQuery $query=null): string {
		if ($value instanceof DateTimeInterface) {
			return $value->format(DateTimeInterface::ATOM);
		}

		if (is_bool($value) === true) {
			return self::boolBinding(value: $value, query: $query);
		}

		return (string)$value;
	}//end bindValue()

	/**
	 * The bind text of a boolean on the query's platform.
	 *
	 * @param bool                        $value The boolean.
	 * @param NativeAggregationQuery|null $query The query it binds into.
	 *
	 * @return string
	 */
	private static function boolBinding(bool $value, ?NativeAggregationQuery $query): string {
		$postgres = ($query === null || $query->isPostgres() === true);
		$spellings = ['1', '0'];
		if ($postgres === true) {
			$spellings = ['true', 'false'];
		}

		if ($value === true) {
			return $spellings[0];
		}

		return $spellings[1];
	}//end boolBinding()

	/**
	 * Attach aggregates from a SECOND schema to each group of an already
	 * computed grouped envelope (the `join` clause).
	 *
	 * Spec shape (see {@see \OCA\OpenRegister\Search\Service\Aggregation\AggregationJoinAnnotationValidator::validate()}):
	 *   "join": {
	 *     "through": "CommitmentBudget",
	 *     "on":      "CommitmentBudget.programmeCode",
	 *     "filter":  { },
	 *     "select":  ["CommitmentBudget.authorised_amount"]
	 *   }
	 *
	 * IMPLEMENTATION: TWO-QUERY MERGE, NOT A SQL JOIN
	 * ------------------------------------------------
	 * The parent aggregate has already run. This method aggregates the
	 * JOINED schema independently — grouped on the joined side of the join
	 * key — and merges the two result sets in PHP on that key. It does NOT
	 * emit a `FROM parent JOIN joined` statement, deliberately:
	 *
	 * - The two schemas live in SEPARATE per-schema magic shard tables, and
	 *   possibly in separate registers. A single statement would have to
	 *   re-derive BOTH tables' tenancy (`_organisation`) and soft-delete
	 *   predicates by hand. Every one of those is a place to silently widen
	 *   the row set; routing the joined schema through the SAME
	 *   {@see tryNativeWithSpec()} the parent used means it inherits
	 *   those predicates instead of re-implementing them.
	 * - {@see tryNativeWithSpec()} answers `null` (fall back to PHP) for
	 *   any shape it cannot translate. A hand-written JOIN inside it would
	 *   have to fall back too, and the PHP fallback has no join — the two
	 *   paths would disagree exactly when the native path bailed.
	 *
	 * PERFORMANCE
	 * -----------
	 * Native path: `1 + N` queries, N = `count(select)`. Each is a grouped
	 * aggregate over the joined table (same cost class as the parent's own
	 * grouped query). Crucially the count is independent of the NUMBER OF
	 * GROUPS — this is not an N+1-per-row lookup; 4 groups and 40,000
	 * groups issue the same `1 + N` queries.
	 * PHP fallback: the joined table is hydrated ONCE (capped at
	 * {@see AggregationSources::fallbackRowCap()}) and all N select entries are computed
	 * from those rows, so the fallback is `1` extra table scan, not N. The
	 * merge itself is O(parent groups + joined groups) via a hash lookup.
	 * When the joined hydrate hits the cap the envelope's `join.truncated`
	 * flag is set — the joined numbers are then partial and the caller MUST
	 * treat them as such.
	 *
	 * RBAC
	 * ----
	 * A join MUST NOT become a way to read a schema the caller cannot read,
	 * NOR a way around the scoping the caller asked for. Four controls — the
	 * first three are the ones the cross-schema `from` path relies on; the
	 * fourth was missing and cost a cross-tenant read (see $extraFilter below):
	 *  1. An explicit `list` permission gate on the JOINED schema via
	 *     {@see PermissionHandlerInterface::hasPermission()}, refusing with
	 *     RuntimeException('Forbidden: ...') before a single row is read.
	 *  2. Tenancy: the joined aggregate runs through the same
	 *     {@see tryNativeWithSpec()} (which appends the
	 *     `_organisation = ?` predicate, fail-closed to
	 *     `__no_active_org__` when there is no active organisation) or the
	 *     same {@see MagicMapper::findAllInRegisterSchemaTable()} the
	 *     parent uses (MultiTenancyTrait). Note that register RESOLUTION
	 *     ({@see findRegisterForSchema()}) deliberately bypasses
	 *     multi-tenancy as a metadata read — it is NOT a tenancy control,
	 *     and is not counted as one here.
	 *  3. The cache key in {@see run()} carries the whole join spec plus
	 *     userId + active organisation, so a permitted caller's joined
	 *     numbers can never be served to a caller with a different verdict.
	 *
	 * The run supplies the raw join spec (null is a no-op), the parent's
	 * ordered group fields, the internal-system mode (skips the read gate;
	 * tenancy predicates still apply — they are not bypassable here) and the
	 * caller's narrowing constraints (control 4, see narrowJoinedFilter()).
	 *
	 * @param NamedAggregationRun  $run      The run whose join is attached.
	 * @param array<string, mixed> $envelope The parent aggregation envelope (must carry `groups`).
	 *
	 * @return array<string, mixed> The envelope with a `joined` map on each group and a `join` summary.
	 *
	 * @throws RuntimeException When the join spec is unusable, the joined schema cannot be
	 *                          resolved, or the caller lacks read permission on it.
	 *
	 * The method is one linear pipeline (validate → resolve+gate → aggregate
	 * → merge); each step is its own method, called in that fail-closed order.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function applyJoin(NamedAggregationRun $run, array $envelope): array {
		$join = $run->getJoinArg();
		if ($join === null) {
			return $envelope;
		}

		$this->assertJoinable(envelope: $envelope, groupFields: $run->groupFields);

		$joined = $this->resolveJoin(run: $run, join: $join);
		$this->narrowJoinedFilter(joined: $joined, extraFilter: $run->appliedExtraFilter);

		return $this->attachJoinedValues(envelope: $envelope, joined: $joined);
	}//end applyJoin()

	/**
	 * Refuse a join that has no groups to attach to.
	 *
	 * @param array<string, mixed> $envelope    The parent aggregation envelope.
	 * @param array<int, string>   $groupFields The parent's ordered group fields.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the parent is ungrouped.
	 */
	private function assertJoinable(array $envelope, array $groupFields): void {
		if (count($groupFields) === 0) {
			throw new RuntimeException(
				'Aggregation join requires a groupBy — joined values are attached per group.'
			);
		}

		if (isset($envelope['groups']) === false || is_array($envelope['groups']) === false) {
			throw new RuntimeException('Aggregation join expected a grouped result to attach to.');
		}
	}//end assertJoinable()

	/**
	 * Parse the join spec, then load the joined schema, gate on it and locate its register.
	 *
	 * The spec is parsed and the gate passed BEFORE a single joined row is read.
	 *
	 * @param NamedAggregationRun  $run  The run whose join is attached.
	 * @param array<string, mixed> $join The raw join spec.
	 *
	 * @return JoinedAggregation The joined side, with its declared filter resolved.
	 *
	 * @throws RuntimeException When the join spec is unusable, the joined schema cannot be
	 *                          resolved, or the caller lacks read permission on it.
	 */
	private function resolveJoin(NamedAggregationRun $run, array $join): JoinedAggregation {
		$through = (string)($join['through'] ?? '');
		if ($through === '') {
			throw new RuntimeException('Aggregation join is missing a non-empty `through` schema ref.');
		}

		$onMap = $this->resolveJoinKey(join: $join, groupFields: $run->groupFields);
		$selectEntries = $this->parseJoinSelect(join: $join);

		$joined = $this->joinedTarget(run: $run, through: $through);
		$joined->onMap = $onMap;
		$joined->selectEntries = $selectEntries;
		$joined->filter = $this->caller->placeholders->resolveArray((array)($join['filter'] ?? $join['where'] ?? []));
		return $joined;
	}//end resolveJoin()

	/**
	 * The joined side of a join, before its keys and selection are set. It
	 * loads the joined schema, gates on it and locates its register, all
	 * BEFORE a single joined row is read.
	 *
	 * @param NamedAggregationRun $run     The parent run.
	 * @param string              $through The joined schema ref.
	 *
	 * @return JoinedAggregation
	 *
	 * @throws RuntimeException When the caller may not read the joined schema, or no register carries it.
	 */
	private function joinedTarget(NamedAggregationRun $run, string $through): JoinedAggregation {
		[$joinedSchema, $joinedRegister] = $this->resolveJoinTarget(through: $through, bypassRbac: $run->bypassRbac);
		return new JoinedAggregation(
			through: $through,
			schema: $joinedSchema,
			register: $joinedRegister,
			rowRbac: $run->bypassRbac === false
		);
	}//end joinedTarget()

	/**
	 * Narrow the joined filter by the caller's constraints the joined schema declares.
	 *
	 * SECURITY (control 4): the caller's NARROWING filter must reach the joined
	 * side too. It did not, and the result was a cross-tenant read: the parent
	 * rows were narrowed to one administration while the joined aggregate was
	 * computed over EVERY administration. Measured on a live instance:
	 * CommitmentLine narrowed to `ADM-001` returned the right sums, and the
	 * joined `CommitmentBudget.authorised_amount` came back as the ADM-001 budget
	 * plus both of `adm-demo`'s, because the join matches on `programmeCode`
	 * alone. mergeNarrowingFilter()'s docblock promises the failure mode is never
	 * "you saw more than you should"; on the parent that held, the join bypassed it.
	 *
	 * @param JoinedAggregation    $joined      The joined side; its filter is narrowed here.
	 * @param array<string, mixed> $extraFilter The caller's narrowing constraints.
	 *
	 * @return void
	 */
	private function narrowJoinedFilter(JoinedAggregation $joined, array $extraFilter): void {
		$applicable = $this->declaredJoinFilter(joined: $joined, extraFilter: $extraFilter);
		if ($applicable !== []) {
			$joined->filter = $this->mergeNarrowingFilter(
				declared: $joined->filter,
				narrowing: new RequestedNarrowing(constraints: $applicable, aggregation: $joined->through . ' (join)')
			);
		}
	}//end narrowJoinedFilter()

	/**
	 * The caller's constraints restricted to keys the joined schema DECLARES.
	 *
	 * A filter on a property a schema does not have is not an error in this
	 * stack: it matches nothing and returns an empty set, so forwarding an
	 * unknown key would silently zero the join instead of narrowing it. Keys the
	 * joined schema does not declare are dropped and logged; the join then stays
	 * as wide as it was, which is the pre-existing behaviour rather than a new one.
	 *
	 * @param JoinedAggregation    $joined      The joined side.
	 * @param array<string, mixed> $extraFilter The caller's narrowing constraints.
	 *
	 * @return array<string, mixed> The constraints on declared properties.
	 */
	private function declaredJoinFilter(JoinedAggregation $joined, array $extraFilter): array {
		$joinedProperties = array_keys($joined->schema->getProperties());
		$applicable       = array_intersect_key($extraFilter, array_flip($joinedProperties));
		$this->logDroppedJoinFilterKeys(joined: $joined, ignored: array_keys(array_diff_key($extraFilter, $applicable)));
		return $applicable;
	}//end declaredJoinFilter()

	/**
	 * Log the caller's filter keys the joined schema does not declare, which the join drops.
	 *
	 * @param JoinedAggregation $joined  The joined side.
	 * @param list<int|string>  $ignored The dropped filter keys; nothing is logged when empty.
	 *
	 * @return void
	 */
	private function logDroppedJoinFilterKeys(JoinedAggregation $joined, array $ignored): void {
		if ($ignored === []) {
			return;
		}

		$this->logger?->debug(
			'Aggregation join: caller filter keys not declared by the joined schema were dropped.',
			[
				'through' => $joined->through,
				'ignored' => $ignored,
			]
		);
	}//end logDroppedJoinFilterKeys()

	/**
	 * Aggregate the joined side and attach its values to each parent group.
	 *
	 * @param array<string, mixed> $envelope The parent aggregation envelope (carries `groups`).
	 * @param JoinedAggregation    $joined   The joined side.
	 *
	 * @return array<string, mixed> The envelope with a `joined` map on each group and a `join` summary.
	 */
	private function attachJoinedValues(array $envelope, JoinedAggregation $joined): array {
		$lookup = $this->aggregateJoinedSchema(joined: $joined);

		$aliases = $joined->getAliases();

		$envelope['groups'] = $this->mergeJoinedValues(
			groups: $envelope['groups'],
			lookup: new JoinedValueLookup(onMap: $joined->onMap, aliases: $aliases, values: $lookup['values'])
		);

		$envelope['join'] = $this->joinSummary(joined: $joined, lookup: $lookup);

		return $envelope;
	}//end attachJoinedValues()

	/**
	 * The `join` summary of an envelope: what was joined, on which keys, the
	 * selected aliases, and the backend and truncation of the lookup.
	 *
	 * @param JoinedAggregation    $joined The joined side.
	 * @param array<string, mixed> $lookup The joined-schema lookup (backend, truncated).
	 *
	 * @return array<string, mixed>
	 */
	private function joinSummary(JoinedAggregation $joined, array $lookup): array {
		return [
			'through' => $joined->through,
			'on' => $joined->onMap,
			'select' => $joined->getAliases(),
			'backend' => $lookup['backend'],
			'truncated' => $lookup['truncated'],
		];
	}//end joinSummary()

	/**
	 * Merge caller-supplied constraints into a declared filter, narrowing only.
	 *
	 * A declared aggregation's filter is part of its contract. A caller may ADD
	 * a constraint; it may never relax, replace or remove one. That asymmetry
	 * is the entire point — a declared `administrationId` is a scoping filter,
	 * and a request that could overwrite it would turn tenancy into a
	 * caller-chosen parameter.
	 *
	 * Refusals are SILENT drops rather than exceptions, deliberately: this runs
	 * on a read path reached from a URL, and a 500 on a stray query parameter
	 * would make the page fail rather than the parameter. A dropped key leaves
	 * the declared constraint in force, so the failure mode is "your narrowing
	 * did not apply", never "you saw more than you should".
	 *
	 * Three rules:
	 *   1. a key the declaration already constrains is dropped — the
	 *      declaration wins, always;
	 *   2. only scalars are accepted. An array is an operator filter, and
	 *      `!=` / `>` / `in` can widen a set rather than narrow it;
	 *   3. an empty-string value is dropped, because a caller omitting a
	 *      parameter should not silently become a filter on ''.
	 *
	 * @param array<string, mixed> $declared  The declared, placeholder-resolved filter.
	 * @param RequestedNarrowing   $narrowing Caller-supplied constraints and the aggregation name, for the debug log.
	 *
	 * @return array<string, mixed> The merged filter.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function mergeNarrowingFilter(array $declared, RequestedNarrowing $narrowing): array {
		if ($narrowing->constraints === []) {
			return $declared;
		}

		return $this->withNarrowing(declared: $declared, narrowing: $narrowing);
	}//end mergeNarrowingFilter()

	/**
	 * The declared filter plus every caller constraint the three rules accept, in request order.
	 *
	 * @param array<string, mixed> $declared  The declared, placeholder-resolved filter.
	 * @param RequestedNarrowing   $narrowing Caller-supplied constraints and the aggregation name, for the debug log.
	 *
	 * @return array<string, mixed> The merged filter.
	 */
	private function withNarrowing(array $declared, RequestedNarrowing $narrowing): array {
		$merged = $declared;
		foreach ($narrowing->constraints as $key => $value) {
			if (self::isNarrowingKey(key: $key) === false) {
				continue;
			}

			if (array_key_exists($key, $declared) === true) {
				$this->logRefusedRelaxation(narrowing: $narrowing, key: $key);
			} elseif (self::isNarrowingValue(value: $value) === true) {
				$merged[$key] = $value;
			}
		}

		return $merged;
	}//end withNarrowing()

	/**
	 * Whether a constraint key can narrow: a non-empty string.
	 *
	 * @param mixed $key The constraint key.
	 *
	 * @return bool
	 */
	private static function isNarrowingKey(mixed $key): bool {
		return is_string($key) === true && $key !== '';
	}//end isNarrowingKey()

	/**
	 * Whether a constraint value can narrow: a scalar other than the empty string.
	 *
	 * @param mixed $value The constraint value.
	 *
	 * @return bool
	 */
	private static function isNarrowingValue(mixed $value): bool {
		return is_scalar($value) === true && $value !== '';
	}//end isNarrowingValue()

	/**
	 * Log a caller constraint refused because the declaration already constrains its key.
	 *
	 * @param RequestedNarrowing $narrowing The constraints and the aggregation name.
	 * @param string             $key       The refused key.
	 *
	 * @return void
	 */
	private function logRefusedRelaxation(RequestedNarrowing $narrowing, string $key): void {
		// `?->` because the logger is an OPTIONAL constructor argument
		// here (`?LoggerInterface $logger = null`). A bare `->debug()`
		// is a fatal whenever it was not injected — and a fatal on a
		// read path, thrown from the branch that ENFORCES the scoping
		// rule, would be the worst possible place for one.
		$this->logger?->debug(
			'Aggregation: refusing a request filter that would relax a declared one.',
			['aggregation' => $narrowing->aggregation, 'key' => $key]
		);
	}//end logRefusedRelaxation()

	/**
	 * Load the joined schema, gate the caller on it, and locate its register.
	 *
	 * The ORDER is the security-relevant part: the `list` permission gate
	 * runs before the register lookup and before any row read, so a caller
	 * without rights on the joined schema learns nothing beyond the refusal.
	 *
	 * @param string $through The joined schema ref.
	 * @param bool $bypassRbac Internal-system mode: skip the read-permission gate.
	 *
	 * @return array{0: Schema, 1: Register} The joined schema and its register.
	 *
	 * @throws RuntimeException When the caller lacks `list`, or no register carries the schema.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function resolveJoinTarget(string $through, bool $bypassRbac): array {
		$joinedSchema = $this->loadSchema(schemaRef: $through);
		if ($bypassRbac === false) {
			$this->assertMayJoin(joinedSchema: $joinedSchema, through: $through);
		}

		$joinedRegister = $this->findRegisterForSchema(schema: $joinedSchema);
		if ($joinedRegister === null) {
			throw new RuntimeException(
				sprintf('No register found that contains join target schema "%s".', $through)
			);
		}

		return [$joinedSchema, $joinedRegister];
	}//end resolveJoinTarget()

	/**
	 * SECURITY (control 1 of 3, see applyJoin()'s docblock): list permission
	 * on the JOINED schema. `objectOwner: null` / `object: null` is the
	 * list-level form: the join has not selected any specific row.
	 *
	 * @param Schema $joinedSchema The joined schema.
	 * @param string $through      The joined schema ref, for the message.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the caller lacks read permission on it.
	 */
	private function assertMayJoin(Schema $joinedSchema, string $through): void {
		$userId = $this->caller->userSession->getUser()?->getUID();
		if ($this->mayAggregate(schema: $joinedSchema, userId: $userId) === false) {
			throw new RuntimeException(
				sprintf('Forbidden: caller lacks read permission on join target "%s".', $through)
			);
		}
	}//end assertMayJoin()

	/**
	 * Attach the joined lookup to each parent group under `joined`.
	 *
	 * Every alias is ALWAYS present, `null` on a miss. An absent key and a
	 * null value read the same to a careless consumer; making the miss
	 * explicit keeps "no matching row on the joined side" from looking like
	 * "this alias was never requested".
	 *
	 * @param array<int, mixed> $groups The parent grouped rows.
	 * @param JoinedValueLookup $lookup The join map, the select aliases and the joined values by merge key.
	 *
	 * @return array<int, mixed> The grouped rows, each carrying a `joined` map.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function mergeJoinedValues(array $groups, JoinedValueLookup $lookup): array {
		foreach ($groups as $index => $group) {
			if (is_array($group) === false) {
				continue;
			}

			$groups[$index]['joined'] = $this->joinedValuesOf(group: $group, lookup: $lookup);
		}

		return $groups;
	}//end mergeJoinedValues()

	/**
	 * The joined values of one grouped row, every alias present and null on a miss.
	 *
	 * @param array             $group  The parent grouped row.
	 * @param JoinedValueLookup $lookup The join map, the select aliases and the joined values by merge key.
	 *
	 * @return array<string, mixed> The joined values by alias.
	 */
	private function joinedValuesOf(array $group, JoinedValueLookup $lookup): array {
		$tupleKey = $this->joinTupleKey(values: self::groupJoinTuple(group: $group, parentFields: array_keys($lookup->onMap)));

		$joined = [];
		foreach ($lookup->aliases as $alias) {
			$joined[$alias] = ($lookup->values[$tupleKey][$alias] ?? null);
		}

		return $joined;
	}//end joinedValuesOf()

	/**
	 * The values of a grouped row's parent join fields: from its `keys` map, else its single `key`.
	 *
	 * @param array             $group        The parent grouped row.
	 * @param array<int, mixed> $parentFields The parent fields of the join.
	 *
	 * @return array<int, mixed> The tuple, one value per parent field.
	 */
	private static function groupJoinTuple(array $group, array $parentFields): array {
		$tuple = [];
		foreach ($parentFields as $parentField) {
			if (isset($group['keys']) === true && is_array($group['keys']) === true) {
				$tuple[] = ($group['keys'][$parentField] ?? null);
				continue;
			}

			$tuple[] = ($group['key'] ?? null);
		}

		return $tuple;
	}//end groupJoinTuple()

	/**
	 * Resolve a join `on` clause to an ordered `parentField => joinedField` map.
	 *
	 * Two spellings:
	 * - `{parentField: joinedField, ...}` — explicit and unambiguous, and
	 *   the only spelling that can express a COMPOSITE join key.
	 * - `"Through.column"` or bare `"column"` — single-column shorthand.
	 *   The JOINED side is the column named. The PARENT side is inferred:
	 *   the group field of the SAME name when one exists, otherwise the
	 *   FIRST group field. The fallback is what makes shillinq's
	 *   `on: "CommitmentBudget.programmeCode"` resolve to
	 *   `programme => programmeCode` against
	 *   `groupBy: [programme, costCentre, ...]`. It IS an inference; the
	 *   map spelling exists for authors who would rather say it outright.
	 *
	 * @param array<string, mixed> $join The raw join spec.
	 * @param array<int, string> $groupFields The parent's ordered group fields.
	 *
	 * @return array<string, string> Ordered parentField => joinedField map.
	 *
	 * @throws RuntimeException When `on` is missing or unusable.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function resolveJoinKey(array $join, array $groupFields): array {
		$onClause = ($join['on'] ?? null);

		if (is_array($onClause) === true && count($onClause) > 0 && array_is_list($onClause) === false) {
			return $this->resolveJoinKeyMap(onClause: $onClause, groupFields: $groupFields);
		}

		$joinedField = $this->joinOnColumn(onClause: $onClause);

		// Same-named group field wins; otherwise the first group field.
		$parentField = $groupFields[0];
		if (in_array($joinedField, $groupFields, true) === true) {
			$parentField = $joinedField;
		}

		return [$parentField => $joinedField];
	}//end resolveJoinKey()

	/**
	 * The joined column a `"Schema.column"` join.on string names.
	 *
	 * @param mixed $onClause The join.on value, when it is not a map.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When join.on is not a non-empty string or names an empty column.
	 */
	private function joinOnColumn(mixed $onClause): string {
		if (is_string($onClause) === false || $onClause === '') {
			throw new RuntimeException(
				'Aggregation join.on must be a "Schema.column" string or a {parentField: joinedField} map.'
			);
		}

		$joinedField = $this->stripSchemaPrefix(ref: $onClause);
		if ($joinedField === '') {
			throw new RuntimeException('Aggregation join.on names an empty column.');
		}

		return $joinedField;
	}//end joinOnColumn()

	/**
	 * Resolve the explicit `{parentField: joinedField}` spelling of `on`.
	 *
	 * Each parent-side field MUST be one of the groupBy fields: the merge
	 * reads the join key out of the group row, so a parent field that is not
	 * grouped has no value there and would silently match nothing.
	 *
	 * @param array<string, mixed> $onClause The `on` map.
	 * @param array<int, string> $groupFields The parent's ordered group fields.
	 *
	 * @return array<string, string> Ordered parentField => joinedField map.
	 *
	 * @throws RuntimeException When a side is empty or the parent field is not grouped.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function resolveJoinKeyMap(array $onClause, array $groupFields): array {
		$map = [];
		foreach ($onClause as $parentField => $joinedField) {
			$parentField = (string)$parentField;
			$joinedField = $this->stripSchemaPrefix(ref: (string)$joinedField);
			if ($parentField === '' || $joinedField === '') {
				throw new RuntimeException('Aggregation join.on names an empty field.');
			}

			$this->assertJoinParentGrouped(parentField: $parentField, groupFields: $groupFields);
			$map[$parentField] = $joinedField;
		}

		return $map;
	}//end resolveJoinKeyMap()

	/**
	 * Refuse a join.on parent field that the aggregation does not group by.
	 *
	 * @param string             $parentField The parent-side join field.
	 * @param array<int, string> $groupFields The parent aggregation's groupBy fields.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the parent field is not grouped.
	 */
	private function assertJoinParentGrouped(string $parentField, array $groupFields): void {
		if (in_array($parentField, $groupFields, true) === false) {
			throw new RuntimeException(
				sprintf(
					'Aggregation join.on parent field "%s" is not one of the groupBy fields.',
					$parentField
				)
			);
		}
	}//end assertJoinParentGrouped()

	/**
	 * Strip a leading `Schema.` qualifier from a join field reference.
	 *
	 * `"CommitmentBudget.programmeCode"` → `"programmeCode"`. ANY qualifier
	 * is stripped, not only one matching the `through` ref: a schema ref may
	 * be written as a slug, uuid or id, so requiring an exact textual match
	 * would silently leave a dotted string as the column name and produce a
	 * column-not-found bail to the PHP fallback instead of a readable error.
	 *
	 * @param string $ref The raw field reference.
	 *
	 * @return string The bare column name.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function stripSchemaPrefix(string $ref): string {
		$position = strrpos($ref, '.');
		if ($position === false) {
			return $ref;
		}

		return substr($ref, ($position + 1));
	}//end stripSchemaPrefix()

	/**
	 * Parse a join `select` list to `{alias, field, metric}` entries.
	 *
	 * Accepted entries:
	 * - `"CommitmentBudget.authorised_amount"` — alias is the string AS
	 *   WRITTEN (so a consumer reads back the key it declared), field is
	 *   the bare column, metric defaults to `sum`.
	 * - `{field: "authorised_amount", metric: "max", alias: "cap"}` —
	 *   `metric` defaults to `sum`, `alias` defaults to `field`.
	 *
	 * `sum` is the default because the joined side is aggregated per join
	 * key, not looked up per row: a budget schema holding exactly one row
	 * per key sums to that row's value, and one holding several sums to
	 * their total — which is the arithmetic a budget-vs-realised report
	 * wants. An author who needs a different reduction says so with the
	 * object spelling.
	 *
	 * @param array<string, mixed> $join The raw join spec.
	 *
	 * @return array<int, array{alias: string, field: string, metric: string}> Parsed entries.
	 *
	 * @throws RuntimeException When `select` is missing, empty or malformed.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function parseJoinSelect(array $join): array {
		$select = ($join['select'] ?? null);
		if (is_array($select) === false || count($select) === 0) {
			throw new RuntimeException('Aggregation join requires a non-empty `select` list.');
		}

		$entries = [];
		foreach ($select as $raw) {
			$entries[] = $this->parseJoinSelectEntry(raw: $raw);
		}

		return $entries;
	}//end parseJoinSelect()

	/**
	 * Parse ONE join `select` entry to `{alias, field, metric}`.
	 *
	 * @param mixed $raw The raw entry — a "Field" string or a {field, metric?, alias?} object.
	 *
	 * @return array{alias: string, field: string, metric: string} The parsed entry.
	 *
	 * @throws RuntimeException When the entry is malformed or names an unsupported metric.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function parseJoinSelectEntry(mixed $raw): array {
		if (is_string($raw) === true && $raw !== '') {
			return [
				'alias' => $raw,
				'field' => $this->stripSchemaPrefix(ref: $raw),
				'metric' => 'sum',
			];
		}

		$field = $this->joinSelectField(raw: $raw);
		return [
			'alias' => (string)($raw['alias'] ?? $field),
			'field' => $this->stripSchemaPrefix(ref: $field),
			'metric' => $this->joinSelectMetric(raw: $raw),
		];
	}//end parseJoinSelectEntry()

	/**
	 * The non-empty string `field` of a `{field, metric?}` select entry.
	 *
	 * @param mixed $raw The select entry.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the entry is not an object with a non-empty string field.
	 */
	private function joinSelectField(mixed $raw): string {
		if (is_array($raw) === false
			|| isset($raw['field']) === false
			|| is_string($raw['field']) === false
			|| $raw['field'] === ''
		) {
			throw new RuntimeException(
				'Aggregation join.select entries must be "Field" strings or {field, metric?} objects.'
			);
		}

		return $raw['field'];
	}//end joinSelectField()

	/**
	 * The metric of a `{field, metric?}` select entry, `sum` by default.
	 *
	 * @param array<string, mixed> $raw The select entry.
	 *
	 * @return string
	 *
	 * @throws RuntimeException When the metric is not one of the join select metrics.
	 */
	private function joinSelectMetric(array $raw): string {
		$metric = (string)($raw['metric'] ?? 'sum');
		if (in_array($metric, self::tables()['joinSelectMetrics'], true) === false) {
			throw new RuntimeException(
				sprintf('Aggregation join.select metric "%s" is not supported.', $metric)
			);
		}

		return $metric;
	}//end joinSelectMetric()

	/**
	 * Aggregate the joined schema, grouped on the joined side of the join key.
	 *
	 * Native first (one grouped query per select entry, reusing
	 * {@see tryNativeWithSpec()} verbatim so the joined read carries the
	 * same tenancy and soft-delete predicates as the parent). If ANY entry
	 * bails to null the WHOLE native attempt is abandoned and every entry is
	 * recomputed in PHP — mirroring {@see tryNativeMultiMetric()}'s posture,
	 * so a single response is never a partial native / partial-PHP mix.
	 *
	 * The PHP fallback hydrates the joined table ONCE and reuses those rows
	 * for every select entry, and reduces them with the SAME
	 * {@see computeGrouped()} the parent's fallback uses — which is what
	 * makes the two paths agree rather than merely look similar.
	 *
	 * @param JoinedAggregation $joined The joined side: schema, register, filter, join key, select
	 *                                  entries and whether the caller's row predicate applies.
	 *
	 * @return array{values: array<string, array<string, int|float|null>>, backend: string, truncated: bool}
	 *         Lookup keyed by {@see joinTupleKey()} → alias → value.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function aggregateJoinedSchema(JoinedAggregation $joined): array {
		$native = $this->nativeJoinedGroups(joined: $joined);
		if ($native !== null) {
			return [
				'values' => $this->indexJoinedGroups(
					perAlias: $native,
					joinedFields: $joined->getJoinedFields()
				),
				'backend' => 'postgres',
				'truncated' => false,
			];
		}

		return $this->fallbackJoinedValues(joined: $joined);
	}//end aggregateJoinedSchema()

	/**
	 * The native groups per select alias, or null when any entry cannot run natively.
	 *
	 * One grouped query per select entry.
	 *
	 * @param JoinedAggregation $joined The joined side.
	 *
	 * @return array<string, array<int, array<string, mixed>>>|null
	 */
	private function nativeJoinedGroups(JoinedAggregation $joined): ?array {
		$native = [];
		foreach ($joined->selectEntries as $entry) {
			$single = $this->joinedEntryNative(joined: $joined, entry: $entry);
			if ($single === null) {
				return null;
			}

			$native[$entry['alias']] = ($single['groups'] ?? []);
		}

		return $native;
	}//end nativeJoinedGroups()

	/**
	 * The native grouped result of one select entry of the joined side, or null when it cannot run natively.
	 *
	 * @param JoinedAggregation    $joined The joined side.
	 * @param array<string, mixed> $entry  One select entry (`alias`, `metric`, `field`).
	 *
	 * @return array<string, mixed>|null
	 */
	private function joinedEntryNative(JoinedAggregation $joined, array $entry): ?array {
		$spec = $this->entrySpec(
			metric: $entry['metric'],
			field: $entry['field'],
			rest: ['filter' => $joined->filter, 'groupBy' => ['fields' => $joined->getJoinedFields()], 'rowRbac' => $joined->rowRbac]
		);

		return $this->tryNativeWithSpec(
			request: new NativeAggregationRequest(register: $joined->register, schema: $joined->schema, spec: $spec)
		);
	}//end joinedEntryNative()

	/**
	 * The joined lookup computed in PHP: hydrate ONCE, reduce per select entry.
	 *
	 * @param JoinedAggregation $joined The joined side.
	 *
	 * @return array{values: array<string, array<string, int|float|null>>, backend: string, truncated: bool}
	 */
	private function fallbackJoinedValues(JoinedAggregation $joined): array {
		$rows      = $this->cappedRows(table: new RegisterSchema(register: $joined->register, schema: $joined->schema));
		$truncated = (count($rows) >= $this->fallbackRowCap);
		$rows      = $this->applyFilter(rows: $rows, filter: $joined->filter);

		return [
			'values' => $this->indexJoinedGroups(
				perAlias: $this->fallbackPerAlias(joined: $joined, rows: $rows),
				joinedFields: $joined->getJoinedFields()
			),
			'backend' => 'php-fallback',
			'truncated' => $truncated,
		];
	}//end fallbackJoinedValues()

	/**
	 * The object data of a register/schema table, at most the PHP fallback's
	 * row cap of them.
	 *
	 * @param RegisterSchema $table The register and schema to read.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function cappedRows(RegisterSchema $table): array {
		$rows = [];
		foreach ($this->magicMapper->findAllInRegisterSchemaTable(table: $table, listing: new ListQuery(limit: $this->fallbackRowCap)) as $object) {
			$rows[] = $object->getObject();
		}

		return $rows;
	}//end cappedRows()

	/**
	 * Each select entry of a joined aggregation computed in PHP over the given rows, grouped by the joined fields.
	 *
	 * @param JoinedAggregation                $joined The joined aggregation.
	 * @param array<int, array<string, mixed>> $rows   The filtered rows.
	 *
	 * @return array<string, mixed> The grouped figures, keyed by alias.
	 */
	private function fallbackPerAlias(JoinedAggregation $joined, array $rows): array {
		$perAlias = [];
		foreach ($joined->selectEntries as $entry) {
			$perAlias[$entry['alias']] = $this->computeGrouped(
				rows: $rows,
				aggregation: new RowAggregation(
					metric: $entry['metric'],
					field: $entry['field'],
					groupFields: $joined->getJoinedFields()
				)
			);
		}

		return $perAlias;
	}//end fallbackPerAlias()

	/**
	 * Fold per-alias grouped rows into one `joinKey => alias => value` lookup.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $perAlias Grouped rows per select alias.
	 * @param array<int, string> $joinedFields Joined-side join key field(s), in key order; more than one
	 *                                         makes the key composite (rows carry `keys`, not `key`).
	 *
	 * @return array<string, array<string, int|float|null>> Lookup keyed by {@see joinTupleKey()}.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function indexJoinedGroups(array $perAlias, array $joinedFields): array {
		$lookup = [];
		foreach ($perAlias as $alias => $groups) {
			foreach ($groups as $group) {
				if (is_array($group) === false) {
					continue;
				}

				$tupleKey = $this->joinTupleKey(values: $this->joinedGroupTuple(group: $group, joinedFields: $joinedFields));
				$lookup[$tupleKey][$alias] = ($group['value'] ?? null);
			}
		}//end foreach

		return $lookup;
	}//end indexJoinedGroups()

	/**
	 * A joined group's join-key tuple: its `keys` values for a composite
	 * key, else its single `key`.
	 *
	 * @param array<string, mixed> $group        The group row.
	 * @param array<int, string>   $joinedFields Joined-side join key fields.
	 *
	 * @return list<mixed>
	 */
	private function joinedGroupTuple(array $group, array $joinedFields): array {
		if (count($joinedFields) > 1) {
			return $this->joinedKeysTuple(group: $group, joinedFields: $joinedFields);
		}

		return [($group['key'] ?? null)];
	}//end joinedGroupTuple()

	/**
	 * A multi-key group's `keys` values, in joined-field order (null for a missing one).
	 *
	 * @param array<string, mixed> $group        The group row.
	 * @param array<int, string>   $joinedFields Joined-side join key fields.
	 *
	 * @return list<mixed>
	 */
	private function joinedKeysTuple(array $group, array $joinedFields): array {
		$keys = [];
		if (isset($group['keys']) === true && is_array($group['keys']) === true) {
			$keys = $group['keys'];
		}

		$tuple = [];
		foreach ($joinedFields as $joinedField) {
			$tuple[] = ($keys[$joinedField] ?? null);
		}

		return $tuple;
	}//end joinedKeysTuple()

	/**
	 * Build the merge key for one join-key tuple.
	 *
	 * Every member is normalised to its STRING form before hashing. That is
	 * load-bearing, not cosmetic: the native path reads join-key columns
	 * back through the DB driver (a numeric year arrives as `"2024"`) while
	 * the PHP fallback reads them out of decoded JSON (`2024`). Keying on
	 * the raw values would make the two paths match different groups on the
	 * same data — the native path silently attaching nothing.
	 *
	 * `null` gets a sentinel distinct from the empty string so a genuinely
	 * absent key does not collide with `""`.
	 *
	 * @param array<int, mixed> $values The tuple members, in key order.
	 *
	 * @return string The merge key.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function joinTupleKey(array $values): string {
		$parts = [];
		foreach ($values as $value) {
			$parts[] = match (true) {
				$value === null => "\x00null",
				$value === true => 'true',
				$value === false => 'false',
				is_scalar($value) === true => (string)$value,
				default => (string)json_encode($value),
			};
		}

		return implode("\x1f", $parts);
	}//end joinTupleKey()

	/**
	 * Execute a cross-schema aggregation.
	 *
	 * Called by `run()` when the aggregation spec declares a `from` key.
	 * Loads the *target* schema (the one named by `from`), finds its
	 * register, applies RBAC, resolves `@self.<field>` references in the
	 * `where` clause against the parent object row, then delegates to the
	 * same three-path pipeline (external → Postgres-native → PHP fallback)
	 * that the intra-schema path uses.
	 *
	 * Security notes
	 * - The parent schema's RBAC gate already ran in `run()` before this
	 *   method is called.
	 * - An additional RBAC gate is applied here on the *target* schema so
	 *   a caller cannot use a cross-schema aggregation to leak counts from
	 *   a schema it is not allowed to list.
	 * - The active-organisation predicate is carried into `tryNativeWithSpec()`
	 *   unchanged; the target table belongs to the same tenant.
	 *
	 * @param NamedAggregationRun  $run       The named run on the parent schema.
	 * @param array<string, mixed> $parentRow Parent object fields for `@self.*` resolution.
	 *
	 * @return array<string, mixed> Aggregation result envelope.
	 *
	 * @throws RuntimeException When the target schema/register cannot be resolved or RBAC fails.
	 */
	private function runCrossSchema(NamedAggregationRun $run, array $parentRow): array {
		$cross = $this->resolveCrossTarget(run: $run, parentRow: $parentRow);
		$this->resolveCrossWhere(cross: $cross);

		$cached = $this->cachedCrossResult(cross: $cross);
		if ($cached !== null) {
			return $cached;
		}

		$result = $this->nativeCrossResult(cross: $cross);
		if ($result === null) {
			$result = $this->fallbackCrossResult(cross: $cross);
		}

		return $this->storeCrossResult(cross: $cross, result: $result);
	}//end runCrossSchema()

	/**
	 * Load the `from` schema, gate on it, and find the register that carries it.
	 *
	 * A slug is unique within a register, not across the instance: the run's own
	 * register answers first, and only a `from:` it does not carry resolves
	 * globally (it may legitimately name another register's schema). Read
	 * permission on the target is checked (crossTargetReader) before the register
	 * is looked up, so a cross-schema aggregation cannot leak counts from a schema
	 * the caller may not list.
	 *
	 * @param NamedAggregationRun  $run       The named run on the parent schema.
	 * @param array<string, mixed> $parentRow Parent object fields for `@self.*` resolution.
	 *
	 * @return CrossSchemaAggregationRun
	 *
	 * @throws RuntimeException When `from` is empty, the target is missing or forbidden, or no register carries it.
	 */
	private function resolveCrossTarget(NamedAggregationRun $run, array $parentRow): CrossSchemaAggregationRun {
		$fromRef      = self::crossFromRef(run: $run);
		$scoped       = (new SchemaRefInRegister(schemas: $this->schemaMapper))->findInRegister(schemaRef: $fromRef, register: $run->register);
		$targetSchema = ($scoped ?? $this->loadSchema(schemaRef: $fromRef));
		$userId       = $this->crossTargetReader(run: $run, targetSchema: $targetSchema);
		$register     = $run->register;
		if ($scoped === null) {
			$register = $this->findRegisterForSchema(schema: $targetSchema);
		}

		$register = self::requireCrossRegister(register: $register, fromRef: $fromRef);
		$cross    = new CrossSchemaAggregationRun(parent: $run, parentRow: $parentRow, targetSchema: $targetSchema, targetRegister: $register);
		$cross->userId = $userId;
		return $cross;
	}//end resolveCrossTarget()

	/**
	 * The cross-schema spec's `from` schema reference.
	 *
	 * @param NamedAggregationRun $run The named run on the parent schema.
	 *
	 * @return string The non-empty `from` reference.
	 *
	 * @throws RuntimeException When `from` is missing or empty.
	 */
	private static function crossFromRef(NamedAggregationRun $run): string {
		$fromRef = (string)($run->spec['from'] ?? '');
		if ($fromRef === '') {
			throw new RuntimeException('Cross-schema aggregation spec is missing a non-empty `from` key.');
		}

		return $fromRef;
	}//end crossFromRef()

	/**
	 * The register that carries the cross-schema target.
	 *
	 * @param Register|null $register The run's own register when it answered the slug, else the first register listing the target.
	 * @param string        $fromRef  The `from` reference, for the refusal.
	 *
	 * @return Register
	 *
	 * @throws RuntimeException When no register carries the target.
	 */
	private static function requireCrossRegister(?Register $register, string $fromRef): Register {
		if ($register === null) {
			throw new RuntimeException(
				sprintf('No register found that contains schema "%s".', $fromRef)
			);
		}

		return $register;
	}//end requireCrossRegister()

	/**
	 * The calling user, once they may aggregate a cross-schema target (always, for an internal-system run).
	 *
	 * SECURITY: this is a list-level check across the entire target schema (no
	 * row is selected yet), so there is no single owner to gate against: the
	 * permission check runs with no object and no owner, the pair
	 * PermissionHandlerInterface treats as the list-level form.
	 *
	 * @param NamedAggregationRun $run          The parent run (its `from` key and bypass flag).
	 * @param Schema              $targetSchema The cross-schema target.
	 *
	 * @return string|null The caller's uid, or null without a session user.
	 *
	 * @throws RuntimeException When the caller lacks read permission on the target.
	 */
	private function crossTargetReader(NamedAggregationRun $run, Schema $targetSchema): ?string {
		$userId = $this->caller->userSession->getUser()?->getUID();
		if ($run->bypassRbac === false && $this->mayAggregate(schema: $targetSchema, userId: $userId) === false) {
			throw new RuntimeException(
				sprintf(
					'Forbidden: caller lacks read permission on cross-schema target "%s".',
					(string)($run->spec['from'] ?? '')
				)
			);
		}

		return $userId;
	}//end crossTargetReader()

	/**
	 * Resolve the `where` clause and derive the cache key from it.
	 *
	 * @param CrossSchemaAggregationRun $cross The cross-schema run; where and cacheKey are set here.
	 *
	 * @return void
	 */
	private function resolveCrossWhere(CrossSchemaAggregationRun $cross): void {
		// Resolve `@self.<field>` references against the parent row, then
		// apply placeholder resolution ($now, $currentUser, etc.).
		$resolvedWhere = $this->resolveAtSelfReferences(
			where: $cross->getRawWhere(),
			parentRow: $cross->parentRow
		);
		$cross->where    = $this->caller->placeholders->resolveArray($resolvedWhere);
		$cross->cacheKey = $this->crossCacheKey(cross: $cross);
	}//end resolveCrossWhere()

	/**
	 * The cache key of a cross-schema run. It carries the resolved where, so
	 * the parent row values that were substituted make two parent objects
	 * with different field values cache independently.
	 *
	 * @param CrossSchemaAggregationRun $cross The cross-schema run, its where resolved.
	 *
	 * @return array<string, mixed>
	 */
	private function crossCacheKey(CrossSchemaAggregationRun $cross): array {
		$activeOrg = $this->caller->organisationService->getActiveOrganisation();
		return [
			'cross' => true,
			'from' => $cross->getFromRef(),
			'metric' => $cross->getMetric(),
			'metrics' => $cross->getMetrics(),
			'field' => $cross->getField(),
			'where' => $cross->where,
			'groupBy' => $cross->getGroupBy(),
			'userId' => $cross->userId,
			'org' => $activeOrg?->getUuid(),
		];
	}//end crossCacheKey()

	/**
	 * The cached result for this run, flagged as cached, or null on a miss.
	 *
	 * @param CrossSchemaAggregationRun $cross The cross-schema run.
	 *
	 * @return array<string, mixed>|null
	 */
	private function cachedCrossResult(CrossSchemaAggregationRun $cross): ?array {
		$cached = $this->cache->get(
			slot: new AggregationSlot(
				registerSlug: (string)$cross->parent->register->getSlug(),
				schemaSlug: (string)$cross->parent->schema->getSlug(),
				name: $cross->parent->name,
				filter: $cross->cacheKey
			)
		);
		if ($cached !== null) {
			$cached['cached'] = true;
		}

		return $cached;
	}//end cachedCrossResult()

	/**
	 * Store the result under this run's cache key and return it.
	 *
	 * @param CrossSchemaAggregationRun $cross  The cross-schema run.
	 * @param array<string, mixed>      $result The result envelope.
	 *
	 * @return array<string, mixed>
	 */
	private function storeCrossResult(CrossSchemaAggregationRun $cross, array $result): array {
		$this->cache->set(
			slot: new AggregationSlot(
				registerSlug: (string)$cross->parent->register->getSlug(),
				schemaSlug: (string)$cross->parent->schema->getSlug(),
				name: $cross->parent->name,
				filter: $cross->cacheKey
			),
			result: $result
		);
		return $result;
	}//end storeCrossResult()

	/**
	 * The Postgres-native result on the target schema table, or null to fall back to PHP.
	 *
	 * @param CrossSchemaAggregationRun $cross The cross-schema run.
	 *
	 * @return array<string, mixed>|null
	 */
	private function nativeCrossResult(CrossSchemaAggregationRun $cross): ?array {
		// A `metrics` spec is computed in PHP so that per-entry `condition`
		// and `as` are honoured — tryNativeWithSpec() takes a single
		// metric/field pair and has nowhere to put them. Letting it run would
		// return one unconditioned figure for a spec that asked for several.
		// The row cap still applies and is reported through `truncated`.
		if ($cross->getMetrics() !== null) {
			return null;
		}

		$native = $this->tryNativeWithSpec(request: $this->crossNativeRequest(cross: $cross));
		if ($native === null) {
			return null;
		}

		return $cross->envelope(backend: 'postgres') + $native;
	}//end nativeCrossResult()

	/**
	 * The native-path request of a cross-schema run: its target register and
	 * schema with its metric, field, resolved where and grouping, and whether
	 * row RBAC applies.
	 *
	 * @param CrossSchemaAggregationRun $cross The cross-schema run.
	 *
	 * @return NativeAggregationRequest
	 */
	private function crossNativeRequest(CrossSchemaAggregationRun $cross): NativeAggregationRequest {
		return new NativeAggregationRequest(
			register: $cross->targetRegister,
			schema: $cross->targetSchema,
			spec: [
				'metric'  => $cross->getMetric(),
				'field'   => $cross->getStringField(),
				'filter'  => $cross->where,
				'groupBy' => $cross->getGroupByArg(),
				'rowRbac' => $cross->parent->bypassRbac === false,
			]
		);
	}//end crossNativeRequest()

	/**
	 * The PHP fallback result over the target schema's rows.
	 *
	 * @param CrossSchemaAggregationRun $cross The cross-schema run.
	 *
	 * @return array<string, mixed>
	 */
	private function fallbackCrossResult(CrossSchemaAggregationRun $cross): array {
		$rows = $this->fallbackCrossRows(cross: $cross);

		$result = $cross->envelope(backend: 'php-fallback');
		if ($cross->getMetrics() !== null) {
			$result['metrics'] = $cross->getMetrics();
		}

		return $result + $this->crossFigures(cross: $cross, rows: $rows);
	}//end fallbackCrossResult()

	/**
	 * The target schema's rows, capped and filtered by the resolved `where`.
	 *
	 * @param CrossSchemaAggregationRun $cross The cross-schema run; truncated is set here.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function fallbackCrossRows(CrossSchemaAggregationRun $cross): array {
		$objects = $this->magicMapper->findAllInRegisterSchemaTable(
			table: new RegisterSchema(register: $cross->targetRegister, schema: $cross->targetSchema),
			listing: new ListQuery(limit: $this->fallbackRowCap)
		);
		$cross->truncated = count($objects) >= $this->fallbackRowCap;

		$rows = [];
		foreach ($objects as $entity) {
			// The findAllInRegisterSchemaTable mapper returns ObjectEntity[];
			// getObject() resolves each row to the inner data array.
			$rows[] = $entity->getObject();
		}

		return $this->applyFilter(rows: $rows, filter: $cross->where);
	}//end fallbackCrossRows()

	/**
	 * The figures over the rows: `groups`, `values` (a `metrics` spec) or `value`.
	 *
	 * @param CrossSchemaAggregationRun        $cross The cross-schema run.
	 * @param array<int, array<string, mixed>> $rows  The filtered rows.
	 *
	 * @return array<string, mixed>
	 */
	private function crossFigures(CrossSchemaAggregationRun $cross, array $rows): array {
		$groups = $this->crossGroupedFigures(cross: $cross, rows: $rows);
		if ($groups !== null) {
			return ['groups' => $groups];
		}

		// Ungrouped: a `metrics` spec yields `values` (a map keyed by alias).
		// Falling through to computeMetric() here would hand back a single
		// figure derived from the metric — which is the DEFAULT 'count' when
		// the spec declared only `metrics` — for a request that named
		// several conditioned sums.
		if ($cross->getMetrics() !== null) {
			return ['values' => $this->computeMetrics(rows: $rows, metrics: $cross->getMetrics())];
		}

		return ['value' => $this->computeMetric(rows: $rows, aggregation: new RowAggregation(metric: $cross->getMetric(), field: $cross->getField()))];
	}//end crossFigures()

	/**
	 * The groups of a grouped cross-schema run, or null when it groups by
	 * nothing.
	 *
	 * @param CrossSchemaAggregationRun        $cross The cross-schema run.
	 * @param array<int, array<string, mixed>> $rows  The filtered rows.
	 *
	 * @return array<int, array<string, mixed>>|null
	 */
	private function crossGroupedFigures(CrossSchemaAggregationRun $cross, array $rows): ?array {
		$groupFields = $this->resolveGroupFields(groupBy: $cross->getGroupBy());
		if (count($groupFields) === 0) {
			return null;
		}

		return $this->computeGrouped(
			rows: $rows,
			aggregation: new RowAggregation(
				metric: $cross->getMetric(),
				field: $cross->getField(),
				groupFields: $groupFields,
				metrics: $cross->getMetrics()
			)
		);
	}//end crossGroupedFigures()

	/**
	 * Resolve `@self.<field>` references in a `where` clause against the parent row.
	 *
	 * Given a where map such as:
	 *   `{ "regulationSlug": "@self.slug", "mandatory": true }`
	 * and a parent row `{ "slug": "abc" }`, the method returns:
	 *   `{ "regulationSlug": "abc", "mandatory": true }`
	 *
	 * References are resolved recursively so they work inside operator
	 * maps (`{ "ne": "@self.slug" }`).  Unknown `@self.<field>` references
	 * (i.e. the field is absent in `$parentRow`) are replaced with `null`,
	 * which causes the filter to match nothing — fail-closed behaviour.
	 *
	 * @param array<string, mixed> $where Raw where/filter clause from the aggregation spec.
	 * @param array<string, mixed> $parentRow Parent object's field values.
	 *
	 * @return array<string, mixed> Where clause with `@self.*` references resolved.
	 */
	private function resolveAtSelfReferences(array $where, array $parentRow): array {
		$resolved = [];
		foreach ($where as $key => $value) {
			$resolved[$key] = $this->resolvedWhereValue(value: $value, parentRow: $parentRow);
		}

		return $resolved;
	}//end resolveAtSelfReferences()

	/**
	 * One where value with its `@self.*` references resolved: a nested map
	 * recursively, a reference from the parent row, anything else as is.
	 *
	 * @param mixed                $value     The where value.
	 * @param array<string, mixed> $parentRow Parent object's field values.
	 *
	 * @return mixed The resolved value.
	 */
	private function resolvedWhereValue(mixed $value, array $parentRow): mixed {
		if (is_array($value) === true) {
			return $this->resolveAtSelfReferences(
				where: $value,
				parentRow: $parentRow
			);
		}

		if (is_string($value) === true && str_starts_with($value, '@self.') === true) {
			return self::parentRowValue(reference: $value, parentRow: $parentRow);
		}

		return $value;
	}//end resolvedWhereValue()

	/**
	 * The parent row's value for an `@self.<field>` reference.
	 *
	 * AN UNANSWERABLE CORRELATION IS AN ERROR, NOT AN EMPTY FILTER. A null here
	 * would be applied as a real filter VALUE, so the aggregation would return the
	 * target rows whose own field is null (for a segment P&L keyed on
	 * `@self.code`, the unassigned-cost-centre total), under HTTP 200 and
	 * identically for every parent record. No production caller supplies a
	 * parent row today, so silence would make every such declaration answer
	 * wrongly rather than visibly. A key PRESENT but null is left alone:
	 * correlating on null is a legitimate query. Only an ABSENT key (no parent
	 * row, or a typo in the field name) is refused.
	 *
	 * @param string               $reference The `@self.<field>` reference.
	 * @param array<string, mixed> $parentRow Parent object's field values.
	 *
	 * @return mixed The field's value, null included.
	 *
	 * @throws RuntimeException When the parent row has no such field.
	 */
	private static function parentRowValue(string $reference, array $parentRow): mixed {
		// Strip the leading '@self.' prefix (6 characters) to get the field name.
		$fieldName = substr($reference, 6);
		if (array_key_exists($fieldName, $parentRow) === false) {
			throw self::unanswerableCorrelation(reference: $reference, fieldName: $fieldName);
		}

		return $parentRow[$fieldName];
	}//end parentRowValue()

	/**
	 * The refusal for an `@self` reference the parent row cannot answer.
	 *
	 * @param string $reference The `@self.<field>` reference.
	 * @param string $fieldName The field it names.
	 *
	 * @return RuntimeException
	 */
	private static function unanswerableCorrelation(string $reference, string $fieldName): RuntimeException {
		return new RuntimeException(
			sprintf(
				'Cannot resolve "%s": the parent row supplies no "%s" field. '
				.'A cross-schema aggregation correlating on @self requires the '
				.'caller to pass the parent object as parentRow.',
				$reference,
				$fieldName
			)
		);
	}//end unanswerableCorrelation()

	/**
	 * Find the first register that contains the given schema.
	 *
	 * Iterates over all registers visible to the current organisation
	 * (multitenancy respected) and returns the first one whose `schemas`
	 * list includes the schema's integer ID.  Returns null when no match
	 * is found (schema is not attached to any register).
	 *
	 * Performance: the result is not cached here; callers that need to
	 * invoke this repeatedly should consider their own request-scoped
	 * caching.  In practice this method is called at most once per
	 * cross-schema aggregation request.
	 *
	 * @param Schema $schema The target schema to find a register for.
	 *
	 * @return Register|null The first matching register, or null.
	 */
	private function findRegisterForSchema(Schema $schema): ?Register {
		$schemaId = $schema->getId();
		if ($schemaId === null) {
			return null;
		}

		// Metadata-read bypass per auth-system "Schema and register
		// METADATA-READ lookups MUST bypass multi-tenancy". findRegisterForSchema
		// resolves which register contains a given schema definition — a
		// metadata read, not an object-data scan. Catalog-wide visibility
		// is consistent with loadSchema/loadRegister.
		$registers = $this->registerMapper->findAll(_multitenancy: false);
		foreach ($registers as $register) {
			if (self::registerListsSchema(register: $register, schemaId: (int)$schemaId) === true) {
				return $register;
			}
		}

		return null;
	}//end findRegisterForSchema()

	/**
	 * Whether a register's schema list holds the schema id.
	 *
	 * @param Register $register The register.
	 * @param int      $schemaId The schema id.
	 *
	 * @return bool
	 */
	private static function registerListsSchema(Register $register, int $schemaId): bool {
		$schemaIds = $register->getSchemas();

		// Normalise both sides to int before strict comparison: the
		// schema id is canonically an int and `register->getSchemas()`
		// may return string representations (legacy rows / DB drivers).
		// Strict in_array with mixed-type members would silently miss
		// a match and steer aggregation at the wrong register.
		$normalised = array_map(static fn ($id) => (int)$id, $schemaIds);
		return in_array($schemaId, $normalised, true);
	}//end registerListsSchema()

	/**
	 * Resolve the (register, schema) pair a request named, with the register as the boundary.
	 *
	 * WHY THE PAIR IS RESOLVED TOGETHER. Every aggregation endpoint carries a
	 * `{register}` path segment, and until this method existed not one of them used
	 * it to disambiguate: `run()` and `runAdhocByRef()` both opened with
	 * `loadSchema($schemaRef)` and only then loaded the register, so by the time the
	 * register was known the schema had already been matched against every register
	 * and every app on the instance. Measured on the shared dev instance 2026-08-21,
	 * a dashboard `stat` widget therefore aggregated ANOTHER APP's rows: `TimeEntry`
	 * resolved to planix's schema 161 instead of hrmq's 9466, and `Expense` to
	 * pipelinq's 507 instead of hrmq's 5026. The register was in hand the whole
	 * time; the ordering threw it away.
	 *
	 * The consequence is not only a wrong number. The `x-openregister-aggregations`
	 * annotation, the RBAC `list` gate and the object-row scan are ALL driven off
	 * the resolved schema, so a mis-resolution silently evaluates permissions
	 * against the wrong schema's authorization config.
	 *
	 * @param string $schemaRef   Schema slug/uuid/id.
	 * @param string $registerRef Register slug/uuid/id — the boundary.
	 *
	 * @return array{register: Register, schema: Schema} The resolved pair.
	 *
	 * @throws RuntimeException When the register does not resolve, or does not carry the schema.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	private function loadSchemaInRegister(string $schemaRef, string $registerRef): array {
		try {
			$pair = $this->scopedResolver->resolvePair(registerRef: $registerRef, schemaRef: $schemaRef);
		} catch (SchemaNotInRegisterException | RegisterNotFoundException $e) {
			// Re-thrown as RuntimeException so the existing controller contract
			// holds: AggregationController maps RuntimeException to HTTP 404 and
			// echoes the message. The message is carried through UNCHANGED — which
			// register, how many same-slug schemas exist elsewhere, and the
			// relink-schemas repair command are the whole point of the refusal.
			// Flattening it to `Schema "%s" not found.` would read as "your slug is
			// wrong", the one conclusion that is certainly false when duplicates
			// demonstrably exist.
			throw new RuntimeException($e->getMessage(), 0, $e);
		}

		return $pair;
	}//end loadSchemaInRegister()

	/**
	 * Load a schema by ref, throwing a RuntimeException when missing.
	 *
	 * GLOBAL resolution, deliberately retained for the two callers that hold no
	 * register boundary: {@see findSchema()} when invoked without a register ref,
	 * and the cross-schema `from:` target in {@see runCrossSchemaAggregation()}
	 * when the run's own register does not carry that slug: the ref is written by
	 * the schema author and may legitimately point at another register (the
	 * runner then locates that schema's own register via
	 * {@see findRegisterForSchema()}). Every path that DOES carry a `{register}`
	 * uses {@see loadSchemaInRegister()} instead.
	 *
	 * @param string $schemaRef Schema slug/uuid/id.
	 *
	 * @return Schema The loaded schema.
	 *
	 * @throws RuntimeException When the schema can't be found.
	 */
	private function loadSchema(string $schemaRef): Schema {
		try {
			// Metadata-read bypass per auth-system "Schema and register
			// METADATA-READ lookups MUST bypass multi-tenancy". Tenant
			// isolation lives at the object-row level via MultiTenancyTrait
			// on MagicMapper; schema definitions are a globally-visible
			// catalog (precedent: SchemasController::index/show, @PublicPage
			// + _multitenancy: false). Aggregations resolve the schema by
			// ref to find its annotations; the subsequent object-row scan
			// remains tenant-filtered by the existing object-row policy.
			return $this->schemaMapper->find($schemaRef, _multitenancy: false);
		} catch (\Throwable $e) {
			throw new RuntimeException(sprintf('Schema "%s" not found.', $schemaRef), 0, $e);
		}
	}//end loadSchema()

	// NOTE. `loadRegister()` lived here and is gone: the register load is now part
	// of the (register, schema) pair resolution and belongs with it — see
	// loadSchemaInRegister(). Keeping a second, standalone register loader would
	// have left a path that resolves a register WITHOUT then bounding a schema by
	// it, which is the shape this change removes. The metadata-read bypass it
	// documented (`_multitenancy: false`, per the auth-system requirement "Schema
	// and register METADATA-READ lookups MUST bypass multi-tenancy") is unchanged
	// and now lives in RegisterScopedSchemaResolver::resolveRegister(); it is
	// locked by AggregationRunnerTest::testRegisterLoadPassesMultitenancyFalse.

	/**
	 * Whether the current caller may aggregate over a schema.
	 *
	 * An aggregate is a read of many rows at once, so the question is READ,
	 * the verb every schema declares. The gate used to ask for `list`, which
	 * is a canonical verb but one most leaf-app schemas never declare (their
	 * blocks name read/create/update/delete). Every non-admin was refused on
	 * those schemas, so a dashboard tile showed a dash for staff who could
	 * read every row the tile counts.
	 *
	 * Admitted, in order:
	 *  - schema-level `read`;
	 *  - schema-level `list`, so a schema that declares it keeps working;
	 *  - a conditional `read` rule the caller's group qualifies for. A
	 *    schema-level check has no row to evaluate the rule's `match`
	 *    against and refuses, but the aggregate narrows to the rows that
	 *    match through the row predicate in tryNativeWithSpec() (and the
	 *    RBAC-filtered read in the PHP fallback), so the caller is counted
	 *    over its own rows and nothing else.
	 *
	 * Admitting the caller here never widens WHICH rows are counted: that is
	 * the row predicate's job, and it applies the read rule.
	 *
	 * @param Schema      $schema The schema being aggregated.
	 * @param string|null $userId The caller.
	 *
	 * @return bool True when the caller may aggregate.
	 *
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	private function mayAggregate(Schema $schema, ?string $userId): bool {
		foreach (['read', 'list'] as $action) {
			if ($this->access->permissionHandler->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: $action))
					->askedBy(userId: $userId, objectOwner: null)
					->about(object: null, register: null),
				_rbac: true
			) === true
			) {
				return true;
			}
		}

		return $this->magicMapper->callerQualifiesForAction(schema: $schema, action: 'read');
	}//end mayAggregate()

	/**
	 * Read the `x-openregister-aggregations` annotation off a schema.
	 *
	 * @param Schema $schema The schema to read.
	 *
	 * @return array<string, mixed>|null The annotation map, or null when absent.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-18
	 */
	private function getAnnotation(Schema $schema): ?array {
		$config = ($schema->getConfiguration() ?? []);
		$value = ($config['x-openregister-aggregations'] ?? null);
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end getAnnotation()
	/**
	 * Refuse an aggregate over a property this caller may not read.
	 *
	 * @param Schema             $schema The schema.
	 * @param array<int, string> $fields Every property the aggregate touches.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When any of them is not readable.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function assertFieldsAreReadable(Schema $schema, array $fields): void {
		$split = $this->aggregateVisibility()->partition(
			schema: $schema,
			fields: $this->propertyFieldNames(fields: $fields)
		);

		if ($split['withheld'] === []) {
			return;
		}

		// REFUSED, NOT SILENTLY ZEROED. An aggregation returns one number, and
		// there is nowhere in that number to say part of it was withheld, so
		// the only honest answers are the figure or a refusal.
		throw new NotAuthorizedException(
			message: sprintf(
				'This aggregation reads %s, which you may not read, so it cannot be computed for you.',
				implode(', ', $split['withheld'])
			)
		);
	}//end assertFieldsAreReadable()

	/**
	 * The distinct, trimmed property names among `$fields`, in first-seen
	 * order. A metadata field (`@self...`) is governed by row access, not by
	 * a property rule, and there is no schema property to look up for it.
	 *
	 * @param array<int, string> $fields Every field the aggregate touches.
	 *
	 * @return array<int, string>
	 */
	private function propertyFieldNames(array $fields): array {
		$named = [];
		foreach ($fields as $field) {
			$name = trim((string)$field);
			if ($name !== '' && str_starts_with($name, '@self') === false) {
				$named[$name] = true;
			}
		}

		return array_keys($named);
	}//end propertyFieldNames()

	/**
	 * Refuse an aggregate that would show the values of an explicit-reveal property.
	 *
	 * @param Schema             $schema The schema.
	 * @param array<int, string> $fields Every property the aggregate touches.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When any of them is explicit-reveal.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function assertNoExplicitValues(Schema $schema, array $fields): void {
		$withheld = $this->explicitFields(schema: $schema, fields: $fields);
		if ($withheld === []) {
			return;
		}

		throw new NotAuthorizedException(
			message: sprintf(
				'This aggregation reads %s, which is shown only on request, so it cannot be computed for you.',
				implode(', ', $withheld)
			)
		);
	}//end assertNoExplicitValues()

	/**
	 * The distinct, trimmed names among `$fields` that the schema reveals
	 * only on explicit request, in first-seen order.
	 *
	 * @param Schema             $schema The schema.
	 * @param array<int, string> $fields Every property the aggregate touches.
	 *
	 * @return array<int, string>
	 */
	private function explicitFields(Schema $schema, array $fields): array {
		$withheld = [];
		foreach ($fields as $field) {
			$name = trim((string)$field);
			if ($name !== '' && $this->aggregateVisibility()->isMaskedExplicit(schema: $schema, property: $name) === true) {
				$withheld[$name] = true;
			}
		}

		return array_keys($withheld);
	}//end explicitFields()

	/**
	 * Refuse an aggregation filter on an explicit-reveal property.
	 *
	 * @param Schema       $schema The schema.
	 * @param array<mixed> $filter The caller's filter.
	 *
	 * @return void
	 *
	 * @throws NotAuthorizedException When the filter names such a property.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function assertNoExplicitFilter(Schema $schema, array $filter): void {
		$this->assertNoExplicitValues(
			schema: $schema,
			fields: array_map(callback: 'strval', array: array_keys($filter))
		);
	}//end assertNoExplicitFilter()

	/**
	 * The property names a groupBy spec refers to.
	 *
	 * @param mixed $groupBy The groupBy spec.
	 *
	 * @return array<int, string> The names.
	 */
	private function groupByFields(mixed $groupBy): array {
		if (is_string($groupBy) === true) {
			return [$groupBy];
		}

		if (is_array($groupBy) === false) {
			return [];
		}

		return $this->groupByListFields(groupBy: $groupBy);
	}//end groupByFields()

	/**
	 * The field names of an array groupBy spec, in order, skipping entries
	 * that name no field.
	 *
	 * @param array<int|string, mixed> $groupBy The groupBy entries.
	 *
	 * @return array<int, string> The names.
	 */
	private function groupByListFields(array $groupBy): array {
		$fields = [];
		foreach ($groupBy as $key => $entry) {
			$field = $this->groupByEntryField(key: $key, entry: $entry);
			if ($field !== null) {
				$fields[] = $field;
			}
		}

		return $fields;
	}//end groupByListFields()

	/**
	 * The field one groupBy entry names: a string entry, a `{field}` object, or a string key.
	 *
	 * @param int|string $key   The entry's key.
	 * @param mixed      $entry The entry.
	 *
	 * @return string|null Null when the entry names no field.
	 */
	private function groupByEntryField(int|string $key, mixed $entry): string|null {
		if (is_string($entry) === true) {
			return $entry;
		}

		if (is_array($entry) === true && is_string(($entry['field'] ?? null)) === true) {
			return $entry['field'];
		}

		if (is_string($key) === true) {
			return $key;
		}

		return null;
	}//end groupByEntryField()

	/**
	 * The property names a metrics spec refers to.
	 *
	 * @param array<mixed>|null $metrics The metrics spec.
	 *
	 * @return array<int, string> The names.
	 */
	private function metricFields(?array $metrics): array {
		$fields = [];
		foreach (($metrics ?? []) as $metric) {
			if (is_array($metric) === true && is_string(($metric['field'] ?? null)) === true) {
				$fields[] = $metric['field'];
			}
		}

		return $fields;
	}//end metricFields()

	/**
	 * The shared answer to "may a summary over this property be shown".
	 *
	 * Built here rather than injected so every existing construction of this
	 * runner keeps working; it holds no state.
	 *
	 * @return AggregateVisibility The answer.
	 */
	private function aggregateVisibility(): AggregateVisibility {
		return new AggregateVisibility(rbac: $this->access->propertyRbac, logger: $this->logger, reveal: $this->access->explicitReveal);
	}//end aggregateVisibility()

	/**
	 * The fixed tables, read once per process from aggregation-runner-tables.json beside this class.
	 *
	 * `joinSelectMetrics` are the metrics a `join.select` entry may reduce the joined column with:
	 * the engine's own closed vocabulary (`count_distinct` has no native SQL and bails the join to
	 * the PHP fallback). `nativeComparisons` spells an operator map's comparisons in SQL.
	 * `bucketFormats` holds, per engine (`gmdate` for the PHP fallback, `sqlite` for strftime()),
	 * the format of each date-bucket gap whose start a format can express; `week` and `quarter`
	 * are computed.
	 *
	 * @return array<string, array<mixed>> The tables, keyed `joinSelectMetrics`, `nativeComparisons` and `bucketFormats`.
	 */
	private static function tables(): array {
		static $tables = null;
		if ($tables === null) {
			$tables = json_decode((string) file_get_contents(__DIR__ . '/aggregation-runner-tables.json'), true, 4, JSON_THROW_ON_ERROR);
		}

		return $tables;
	}//end tables()

	/**
	 * The format of one date-bucket gap for an engine; an unknown gap buckets by day.
	 *
	 * @param string $engine `gmdate` (the PHP fallback) or `sqlite` (strftime()).
	 * @param string $gap    The date-bucket gap.
	 *
	 * @return string The format.
	 */
	private static function bucketFormat(string $engine, string $gap): string {
		$formats = self::tables()['bucketFormats'][$engine];
		return ($formats[$gap] ?? $formats['day']);
	}//end bucketFormat()
}//end class
