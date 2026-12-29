<?php

/**
 * OpenRegister AggregationController
 *
 * HTTP entry point for the two aggregation surfaces OR exposes:
 *
 *  - {@see aggregate()}  — named-annotation surface backed by the
 *    `x-openregister-aggregations` block on a schema. Schema-author
 *    declared, immutable per release. Original surface.
 *  - {@see timeseries()} — ad-hoc surface where the client supplies
 *    the field, optional bucketing interval, and bounds at request
 *    time. Added by `add-time-bucket-aggregation`. Backs the
 *    nextcloud-vue `CnChartWidget.dataSource` bucket shorthand.
 *
 * Both paths share `AggregationRunner` for RBAC + multi-tenant
 * gating + Postgres / fallback dispatch. The ad-hoc path DOES consult
 * `AggregationCache` (see `AggregationRunner::runAdhoc()`); `value()`,
 * `grouped()` and `timeseries()` all surface the resulting hit/miss
 * verdict via `X-OR-Cache`, closing #1610.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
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
 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
 * @spec openspec/specs/aggregation-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller;

use OCA\OpenRegister\Search\Controller\Support\AggregationReportQuery;
use OCA\OpenRegister\Search\Controller\Support\AggregationReportSeries;
use OCA\OpenRegister\Search\Controller\Support\AggregationRequestParams;
use InvalidArgumentException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateChartData;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationLayout;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationRef;
use OCA\OpenRegister\Service\Aggregation\NamedAggregationOptions;
use OCA\OpenRegister\Search\Controller\Support\AggregationBatch;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Controller\Support\AggregationReportSpec;
use OCA\OpenRegister\Search\Controller\Support\AggregationRun;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Resilience\Sheddable;
use OCA\OpenRegister\Support\AggregationFilterRequest;
use OCA\OpenRegister\Support\FilterParams;
use OCA\OpenRegister\Support\UnknownFilterKeys;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use RuntimeException;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) The count went to the
 * threshold when reading both filter spellings (openregister#3611) added three
 * references: `FilterParams` for the grammar, `Schema` to pass the already
 * resolved entity into it, and a logger for the one warning an unknown key
 * raises. The cheap way back under the limit is to re-resolve the schema
 * instead of passing it, which would let the validator police one schema's
 * property list while the aggregate ran over another's, and that is exactly
 * the mismatch `timeseries()` resolves the schema up front to avoid.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Already over the limit
 * before the reporting actions (rapportage-bi-export) joined; `report()` and
 * `compare()` share `resolveFilter()`, the metric parsing and the runner
 * refusals with their siblings, and a second controller would have to copy
 * that private request grammar rather than read the same one.
 *
 * @SuppressWarnings(PHPMD.TooManyMethods) Already 33 methods before the period
 * binding (aggregation-period-binding) touched `runNamed()`; the actions share
 * one request grammar, so splitting the class would copy it.
 */
class AggregationController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                      $request  The current request.
	 * @param AggregationControllerServices $services The runner, the ad-hoc validator and the logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly AggregationControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The report query over this controller's services.
	 *
	 * @return AggregationReportQuery The query runner.
	 */
	private function reportQuery(): AggregationReportQuery {
		return new AggregationReportQuery(services: $this->services);
	}//end reportQuery()

	/**
	 * The shared request params of the aggregation endpoints.
	 *
	 * @return AggregationRequestParams The params reader.
	 */
	private function requestParams(): AggregationRequestParams {
		return new AggregationRequestParams(request: $this->request);
	}//end requestParams()

	/**
	 * Read this request's filter map in BOTH spellings.
	 *
	 * The aggregations have always read `filter[x]=v` and dropped a bare
	 * `x=v`, while object search did the opposite, so one query answered two
	 * different numbers depending on which sibling endpoint served it and
	 * neither errored (openregister#3611). A bare key now joins the filter
	 * map here, on one condition: it must name a property the schema
	 * declares. A parameter that names nothing (a cache-buster, a stray
	 * `v=2`) is still ignored, exactly as before, because turning those into
	 * filters would silently zero every widget that carries one.
	 *
	 * Whatever the endpoint could not make sense of is logged once, naming
	 * the keys, the endpoint and the schema. A warning, not a refusal: a 400
	 * would break every caller on the old spelling in the same minute.
	 *
	 * The schema is looked up only when the request carries something that
	 * could be a filter, so the common control-params-only request pays
	 * nothing. The lookup is the register-scoped one `runAdhocByRef()` will
	 * repeat, so both resolve the same schema.
	 *
	 * @param AggregationRun $run    The register and schema references, and the schema when already resolved.
	 * @param string         $action The controller action, keying its control params.
	 *
	 * @return array<string, mixed> The normalised filter map.
	 *
	 * @throws RuntimeException When the schema cannot be resolved.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-both-filter-spellings-mean-the-same-filter-on-object-search-and-the-aggregations
	 */
	private function resolveFilter(AggregationRun $run, string $action): array {
		$request = $this->filterRequest(action: $action);
		if ($request === null) {
			return [];
		}

		$normalised = FilterParams::forAggregation(request: $request, properties: $this->filterProperties(run: $run));
		$this->warnUnknownKeys(
			unknown: new UnknownFilterKeys(
				keys: $normalised['unknown'],
				endpoint: 'aggregation#' . $action,
				table: new RegisterSchemaRef(register: $run->register, schema: $run->schema)
			)
		);

		return $normalised['filter'];
	}//end resolveFilter()

	/**
	 * Log the filter keys the request sent that name no property of the schema.
	 *
	 * @param UnknownFilterKeys $unknown The unknown keys, the endpoint and the table.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilterParams is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function warnUnknownKeys(UnknownFilterKeys $unknown): void {
		FilterParams::warnUnknownKeys(logger: $this->services->logger, unknown: $unknown);
	}//end warnUnknownKeys()

	/**
	 * The properties of the schema the filter is read against: the run's own,
	 * else the register-scoped one `runAdhocByRef()` will resolve too.
	 *
	 * @param AggregationRun $run The register and schema references, and the schema when already resolved.
	 *
	 * @return array<string, mixed> The schema's properties.
	 *
	 * @throws RuntimeException When the schema cannot be resolved.
	 */
	private function filterProperties(AggregationRun $run): array {
		$schema = $run->schemaEntity;
		if ($schema === null) {
			$schema = $this->services->runner->findSchema(schemaRef: $run->schema, registerRef: $run->register);
		}

		return $schema->getProperties();
	}//end filterProperties()

	/**
	 * The request's filter spellings, or null when nothing in it could be a
	 * filter (the common control-params-only request).
	 *
	 * @param string $action The controller action, keying its control params.
	 *
	 * @return AggregationFilterRequest|null The bracket map, the bare params and the action's control params.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FilterParams is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function filterRequest(string $action): ?AggregationFilterRequest {
		$bracket = (array)($this->request->getParam(FilterParams::FILTER_KEY, []));
		$params = $this->request->getParams();
		$controlParams = FilterParams::AGGREGATION_CONTROL_PARAMS[$action];

		if ($bracket === []
			&& FilterParams::hasBareCandidates(params: $params, controlParams: $controlParams) === false
		) {
			return null;
		}

		return new AggregationFilterRequest(bracket: $bracket, params: $params, controlParams: $controlParams);
	}//end filterRequest()

	/**
	 * Run a named aggregation declared on the schema.
	 *
	 * Surfaces an `X-OR-Cache: hit|miss` response header in addition
	 * to the `cached: true` field in the body, closing the deferred
	 * "controller-response header" follow-up from
	 * `aggregations-backend-native` task 6.3. Reverse proxies and
	 * downstream observability stacks can grep the header without
	 * parsing the JSON envelope.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 * @param string $name Aggregation name.
	 *
	 * @return JSONResponse JSON response with aggregation result.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 */
	#[Sheddable]
	public function aggregate(string $register, string $schema, string $name): JSONResponse {
		return $this->runNamed(run: new AggregationRun(register: $register, schema: $schema), name: $name);
	}//end aggregate()

	/**
	 * Run a named aggregation, narrowed by the request's filter.
	 *
	 * @param AggregationRun $run  The register and schema references.
	 * @param string         $name Aggregation name.
	 *
	 * @return JSONResponse The result with its cache header, 403 when refused, 404 when unknown.
	 */
	private function runNamed(AggregationRun $run, string $name): JSONResponse {
		try {
			// `filter[...]` NARROWS a declared aggregation; it can never relax
			// it. The runner refuses any key the declaration already
			// constrains, so this cannot be used to widen a scoping filter —
			// see AggregationRunner::mergeNarrowingFilter().
			//
			// It exists because an annotation has no way to name the caller's
			// context: `$currentUser` is the only placeholder the resolver
			// knows, so a per-tenant figure declared once could not be asked
			// for per tenant.
			//
			// Both spellings narrow: `filter[administrationId]=X` and a bare
			// `administrationId=X` reach the runner as the same constraint.
			$result = $this->services->runner->run(
				ref: new NamedAggregationRef(register: $run->register, schema: $run->schema, name: $name),
				options: $this->namedOptions(run: $run)
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return $this->withCacheHeader(result: $result);
	}//end runNamed()

	/**
	 * The options of a named run: the caller's narrowing filter and the period bounds they picked.
	 *
	 * @param AggregationRun $run The register and schema references.
	 *
	 * @return NamedAggregationOptions
	 *
	 * @throws RuntimeException When the schema cannot be resolved.
	 */
	private function namedOptions(AggregationRun $run): NamedAggregationOptions {
		return new NamedAggregationOptions(
			bypassRbac: false,
			extraFilter: $this->resolveFilter(run: $run, action: 'aggregate'),
			period: (array)$this->request->getParam('period', [])
		);
	}//end namedOptions()

	/**
	 * Ad-hoc single-value aggregation entry point.
	 *
	 * The non-bucketed sibling of {@see timeseries()} — returns one scalar
	 * `value` for manifest-configured KPI widgets (nextcloud-vue CnStatWidget).
	 * RBAC + multi-tenancy are enforced inside AggregationRunner::runAdhocByRef.
	 *
	 * Accepts: metric (default count), field (required for non-count),
	 * filter[...] (operator-aware), metrics[...] (optional multi-metric
	 * list — REQ-AGG-102; when supplied, the response carries `values`
	 * instead of a single scalar `value`). The literal `value` URL never
	 * collides with the named `{name}` aggregate route.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse JSON response with the scalar aggregation value
	 *                      (or `values` for a multi-metric request) and an
	 *                      `X-OR-Cache: hit|miss` header (REQ-AGG-105).
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	#[Sheddable]
	public function value(string $register, string $schema): JSONResponse {
		$run = new AggregationRun(register: $register, schema: $schema);
		try {
			$run->filter = $this->resolveFilter(run: $run, action: 'value');
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return $this->runAdhocQuery(run: $run, groupBy: null);
	}//end value()

	/**
	 * Surface the `X-OR-Cache: hit|miss` header on an ad-hoc envelope
	 * (REQ-AGG-105) — the `value`/`grouped`/`timeseries` counterpart of
	 * the header {@see aggregate()} already sets from `cached`.
	 *
	 * @param array<string, mixed> $result The runner's result envelope.
	 *
	 * @return JSONResponse The response with the header attached.
	 */
	private function withCacheHeader(array $result): JSONResponse {
		$response = new JSONResponse($result);
		$cacheHeader = 'miss';
		if (($result['cached'] ?? false) === true) {
			$cacheHeader = 'hit';
		}

		$response->addHeader('X-OR-Cache', $cacheHeader);
		// The reporting spelling (rapportage-bi-export, report caching): the
		// same verdict as `X-Cache: HIT` / `MISS`, beside the original header.
		$response->addHeader('X-Cache', strtoupper($cacheHeader));
		return $response;
	}//end withCacheHeader()

	/**
	 * Ad-hoc categorical group-by aggregation entry point.
	 *
	 * The non-time sibling of {@see timeseries()} — groups by a NON-date field
	 * and returns `{ groups: [{ key, value }] }` for manifest-configured
	 * category charts (nextcloud-vue CnChartWidget group-by source).
	 *
	 * Accepts: groupBy (required field — a single field name, a
	 * comma-separated list, or a repeated `groupBy[]` array for a
	 * multi-field cross-tab groupBy, REQ-AGG-101), metric (default count),
	 * field (required for non-count), metrics[...] (optional multi-metric
	 * list, REQ-AGG-102), sort (asc|desc), limit (top-N), filter[...].
	 * A single groupBy field keeps the legacy `{key, value}` per-group
	 * shape byte-identical; more than one field switches to `{keys, value}`.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse JSON response with `{ groups, backend, cached }`
	 *                      and an `X-OR-Cache: hit|miss` header (REQ-AGG-105).
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-annotate-openregister/tasks.md#task-19
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	#[Sheddable]
	public function grouped(string $register, string $schema): JSONResponse {
		$groupFields = $this->requestParams()->parseGroupByParam();
		if (count($groupFields) === 0) {
			return new JSONResponse(['error' => 'groupBy is required'], Http::STATUS_BAD_REQUEST);
		}

		$run = new AggregationRun(register: $register, schema: $schema);
		try {
			$run->filter = $this->resolveFilter(run: $run, action: 'grouped');
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return $this->runAdhocQuery(run: $run, groupBy: $this->requestParams()->groupSpec(groupFields: $groupFields));
	}//end grouped()

	/**
	 * Build the ad-hoc query from the request's metric params and run it.
	 *
	 * An input AggregationQuery::create() refuses is a 400 and never runs.
	 *
	 * @param AggregationRun            $run     The register and schema references and the resolved filter map.
	 * @param array<string, mixed>|null $groupBy The groupBy spec, or null.
	 *
	 * @return JSONResponse The runner's envelope, or the refusal.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function runAdhocQuery(AggregationRun $run, ?array $groupBy): JSONResponse {
		$query = $this->layoutQuery(
			filter: $run->filter,
			layout: new AggregationLayout(groupBy: $groupBy, metrics: $this->requestParams()->parseMetricsParam())
		);
		if ($query instanceof JSONResponse) {
			return $query;
		}

		return $this->runAndRespond(run: $run, query: $query);
	}//end runAdhocQuery()

	/**
	 * The query of a layout, its primary metric taken from the layout's metrics
	 * (else the request's `metric`/`field`), or the 400 AggregationQuery::create() refuses with.
	 *
	 * @param array<string, mixed> $filter The resolved filter map.
	 * @param AggregationLayout    $layout The groupBy spec and the metrics list.
	 *
	 * @return AggregationQuery|JSONResponse The query, or the refusal.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function layoutQuery(array $filter, AggregationLayout $layout): AggregationQuery|JSONResponse {
		$primary = $this->requestParams()->primaryMetric(metrics: $layout->metrics);
		try {
			return AggregationQuery::create(
				metric: $primary['metric'],
				field: $primary['field'],
				filter: $filter,
				layout: $layout
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end layoutQuery()

	/**
	 * Run an ad-hoc query; the runner decides access.
	 *
	 * A refusal is a 403 and an unknown register or schema a 404, each
	 * carrying the runner's message.
	 *
	 * @param AggregationRun   $run   The register and schema references.
	 * @param AggregationQuery $query The validated query.
	 *
	 * @return JSONResponse The envelope with its cache header, or the refusal.
	 */
	private function runAndRespond(AggregationRun $run, AggregationQuery $query): JSONResponse {
		try {
			$result = $this->services->runner->runAdhocByRef(registerRef: $run->register, schemaRef: $run->schema, query: $query);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return $this->withCacheHeader(result: $result);
	}//end runAndRespond()

	/**
	 * Ad-hoc time-bucket aggregation entry point.
	 *
	 * Accepts query params:
	 *  - field        (required)
	 *  - interval     (optional — MINUTE|HOUR|DAY|WEEK|MONTH|QUARTER|YEAR)
	 *  - from, to     (required when interval set; ISO-8601)
	 *  - dateField    (optional, without interval: a date property; counts
	 *                  only objects whose dateField lies in [from, to))
	 *  - metric       (optional, default `count`)
	 *  - metricField  (required when metric != count)
	 *  - filter[...]  (optional, reuses the existing filter vocabulary)
	 *  - cumulative   (optional, default `false` — REQ-AGG-103; running
	 *                  total of the metric alongside each per-bucket
	 *                  value, ordered ascending by bucket start. Only
	 *                  valid when `interval` is set.)
	 *
	 * Returns `{ groups: [{ key, value, cumulative? }], backend, cached }`
	 * matching the GraphQL `groups` field shape so `CnChartWidget` can
	 * normalise once. The `cumulative` per-group field is present only
	 * when the request set `cumulative=true`.
	 *
	 * @param string $register Register reference.
	 * @param string $schema Schema reference.
	 *
	 * @return JSONResponse JSON response with bucketed groups and an
	 *                      `X-OR-Cache: hit|miss` header (REQ-AGG-105).
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-2/tasks.md#task-15
	 * @spec openspec/specs/aggregation-api/spec.md
	 */
	#[Sheddable]
	public function timeseries(string $register, string $schema): JSONResponse {
		// Resolve schema first so the validator can consult the
		// declared property list. A missing schema is a 404; a bad
		// query-param shape is a 400.
		//
		// The `{register}` path segment is passed through: this lookup must
		// resolve the SAME schema that runAdhocByRef() resolves below, and the
		// register is what disambiguates a slug several apps share. Without it
		// the validator would police one app's property list while the
		// aggregate ran over another's rows.
		try {
			$schemaEntity = $this->services->runner->findSchema(schemaRef: $schema, registerRef: $register);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		$run = new AggregationRun(register: $register, schema: $schema, schemaEntity: $schemaEntity);

		$input = $this->timeseriesInput(run: $run);

		try {
			$query = $this->services->validator->validate(input: $input, schema: $schemaEntity);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return $this->runAndRespond(run: $run, query: $query);
	}//end timeseries()

	/**
	 * Several aggregation reads in one request: `POST /api/objects/aggregations/batch`.
	 *
	 * Body `{reads: [{kind: value|grouped|timeseries, register, schema, query}]}`,
	 * where `query` is the query string the read's GET would send. Each read
	 * runs through the action its GET reaches, as the same caller, so its
	 * answer, refusal and cache verdict are its GET's; the reply is
	 * `{results: [{status, data, cache}]}` in the order asked. Sheddable like
	 * the reads it carries.
	 *
	 * @return JSONResponse The results, or a 400 for a malformed batch.
	 *
	 * A POST, so it keeps Nextcloud's request-token check: a page sends its
	 * `requesttoken` header, an API client authenticates with an app password.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/aggregation-api/spec.md#requirement-aggregation-reads-can-be-asked-in-one-request
	 *
	 * @no-admin-idor-exempt Guarded per read: AggregationBatch answers each read through AggregationController's own value/grouped/timeseries
	 *   action as the same caller, so every read keeps its validation, RBAC and multitenancy; the batch adds no access of its own.
	 */
	#[Sheddable]
	public function batch(): JSONResponse {
		return (new AggregationBatch(request: $this->request, services: $this->services))
			->respond(reads: $this->request->getParam('reads'));
	}//end batch()

	/**
	 * The time-bucket request as the validator reads it, from the active request.
	 *
	 * @param AggregationRun $run The register and schema references, with the resolved schema.
	 *
	 * @return array<string, mixed> field, interval, from, to, dateField, metric, metricField, filter and cumulative.
	 *
	 * @throws RuntimeException When the schema cannot be resolved for the filter.
	 *
	 * @spec openspec/changes/aggregations-a-shipped-report-may-rely-on/specs/aggregation-api/spec.md#requirement-a-shipped-report-shall-be-able-to-rely-on-a-stable-count-by-aggregation
	 */
	private function timeseriesInput(AggregationRun $run): array {
		// Pull the request shape from the active IRequest. The filter
		// map comes through as a nested array because PHP parses
		// `filter[x][op]=y` into `$_GET['filter']['x']['op']='y'`.
		return [
			'field' => $this->request->getParam('field', ''),
			'interval' => $this->request->getParam('interval'),
			'from' => $this->request->getParam('from'),
			'to' => $this->request->getParam('to'),
			'dateField' => $this->request->getParam('dateField'),
			'metric' => $this->request->getParam('metric', 'count'),
			'metricField' => $this->request->getParam('metricField'),
			'filter' => $this->resolveFilter(run: $run, action: 'timeseries'),
			'cumulative' => $this->request->getParam('cumulative', false),
		];
	}//end timeseriesInput()

	/**
	 * The reporting aggregation: `GET /api/objects/{register}/{schema}/aggregate`.
	 *
	 * One endpoint for the reporting spec's spelling of the ad-hoc
	 * aggregations: `groupBy` (a property, several, or `@self.created` /
	 * `@self.updated`), `metric` (one, or `count,sum,avg` with one `field`),
	 * `metrics[...]`, `interval` with `from`/`to` (the last twelve buckets
	 * when neither is sent), `having[<metric>][<op>]=<n>` and the filters
	 * object search reads. A time series carries every bucket of its range,
	 * an empty one as 0, labelled `2026-01` for a month.
	 *
	 * Returns `{results: [{<groupField>: ..., <metric>: ...}], total, metric,
	 * field, backend, cached}`; `total` is the summed count before `having`
	 * (or the row count without a count metric). The runner applies RBAC and
	 * multi-tenancy before it aggregates, exactly as for `grouped`.
	 *
	 * @param string $register Register reference.
	 * @param string $schema   Schema reference.
	 *
	 * @return JSONResponse The report envelope with an `X-OR-Cache` header; 400, 403 or 404 when refused.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 * AggregateReportPeriods is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function report(string $register, string $schema): JSONResponse {
		$spec = $this->reportSpec();
		if ($spec instanceof JSONResponse) {
			return $spec;
		}

		$run     = new AggregationRun(register: $register, schema: $schema);
		$refused = $this->filterOrRefusal(run: $run, action: 'report');
		if ($refused !== null) {
			return $refused;
		}

		return $this->reportForRun(run: $run, spec: $spec);
	}//end report()

	/**
	 * The report for a run whose filter is already read.
	 *
	 * @param AggregationRun        $run  The references and the resolved filter.
	 * @param AggregationReportSpec $spec What the report asks for.
	 *
	 * @return JSONResponse The report envelope with an `X-OR-Cache` header, or the refusal.
	 */
	private function reportForRun(AggregationRun $run, AggregationReportSpec $spec): JSONResponse {
		$result = $this->reportResult(run: $run, spec: $spec, interval: $this->seriesInterval());
		if ($result instanceof JSONResponse) {
			return $result;
		}

		return $this->withCacheHeader(result: $this->reportEnvelope(spec: $spec, result: $result));
	}//end reportForRun()

	/**
	 * The report envelope: the rows that pass `having`, their total, the
	 * metrics and field, and where the runner read them. A time series's rows
	 * carry the trend column when it is asked for.
	 *
	 * @param AggregationReportSpec $spec   What the report asks for.
	 * @param array<string, mixed>  $result The runner's envelope.
	 *
	 * @return array<string, mixed> The envelope, in response order.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function reportEnvelope(AggregationReportSpec $spec, array $result): array {
		$rows = $this->reportRows(result: $result, spec: $spec, series: $this->seriesInterval() !== null);

		return [
			'results' => AggregateReportEnvelope::applyHaving(rows: $rows, having: $spec->having),
			'total' => AggregateReportEnvelope::total(rows: $rows),
			'metric' => implode(',', array_column($spec->entries, 'metric')),
			'field' => $this->requestParams()->reportField(entries: $spec->entries),
			'backend' => ($result['backend'] ?? null),
			'cached' => ($result['cached'] ?? false),
		];
	}//end reportEnvelope()

	/**
	 * The group fields, metrics and `having` of a report request, or the 400 that refuses it.
	 *
	 * @return AggregationReportSpec|JSONResponse
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function reportSpec(): AggregationReportSpec|JSONResponse {
		$groupFields = $this->requestParams()->parseGroupByParam();
		if (count($groupFields) === 0) {
			return new JSONResponse(['error' => 'groupBy is required'], Http::STATUS_BAD_REQUEST);
		}

		$metrics = $this->requestParams()->parseMetricsParam();
		$entries = $this->requestParams()->reportEntries(metrics: $metrics);
		try {
			$having = $this->reportHaving(entries: $entries);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new AggregationReportSpec(groupFields: $groupFields, metrics: $metrics, entries: $entries, having: $having);
	}//end reportSpec()

	/**
	 * The request's `having` conditions over the report's metric columns.
	 *
	 * @param array<int, array{metric: string, field: mixed}> $entries The metric entries.
	 *
	 * @return array<string, array<string, float>> Column => operator => operand.
	 *
	 * @throws InvalidArgumentException When it names an unknown column or operator, or an operand is not a number.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function reportHaving(array $entries): array {
		return AggregateReportEnvelope::parseHaving(
			raw: $this->request->getParam('having'),
			columns: array_values(AggregateReportEnvelope::metricNames(metrics: $entries))
		);
	}//end reportHaving()

	/**
	 * Read the request's filter onto the run, or the 404 that refuses it.
	 *
	 * @param AggregationRun $run    The references; its filter is set.
	 * @param string         $action The action, for the filter's error messages.
	 *
	 * @return JSONResponse|null The refusal, or null when the filter is read.
	 */
	private function filterOrRefusal(AggregationRun $run, string $action): ?JSONResponse {
		try {
			$run->filter = $this->resolveFilter(run: $run, action: $action);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end filterOrRefusal()

	/**
	 * The `interval` of a time-series report, or null for a categorical one.
	 *
	 * @return string|null
	 */
	private function seriesInterval(): ?string {
		$interval = $this->request->getParam('interval');
		if (is_string($interval) === false || $interval === '') {
			return null;
		}

		return $interval;
	}//end seriesInterval()

	/**
	 * Run the report: a time series when an interval is sent, else categorical.
	 *
	 * @param AggregationRun        $run      The references and the filter.
	 * @param AggregationReportSpec $spec     What the report asks for.
	 * @param string|null           $interval The bucket width, or null.
	 *
	 * @return array<string, mixed>|JSONResponse The runner's envelope, or the refusal.
	 */
	private function reportResult(AggregationRun $run, AggregationReportSpec $spec, ?string $interval): array|JSONResponse {
		if ($interval === null) {
			return $this->reportGroups(run: $run, spec: $spec);
		}

		return (new AggregationReportSeries(services: $this->services, request: $this->request))->reportSeries(run: $run, spec: $spec, interval: $interval);
	}//end reportResult()

	/**
	 * The report's rows, with the trend column when a time series asks for it.
	 *
	 * @param array<string, mixed>  $result The runner's envelope.
	 * @param AggregationReportSpec $spec   What the report asks for.
	 * @param bool                  $series Whether the report is a time series.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope and AggregateReportPeriods are stateless helpers; there is nothing to inject.
	 */
	private function reportRows(array $result, AggregationReportSpec $spec, bool $series): array {
		$rows = AggregateReportEnvelope::rows(
			groups: ($result['groups'] ?? []),
			layout: ['groupFields' => $spec->groupFields, 'metrics' => $spec->entries]
		);
		if ($series === true && $this->isTrue(value: $this->request->getParam('trend')) === true) {
			$names = AggregateReportEnvelope::metricNames(metrics: $spec->entries);
			$rows = AggregateReportPeriods::withTrend(rows: $rows, column: (string)reset($names));
		}

		return $rows;
	}//end reportRows()

	/**
	 * Run a categorical report, as `grouped` runs it.
	 *
	 * @param AggregationRun        $run  The references and the filter.
	 * @param AggregationReportSpec $spec What the report asks for.
	 *
	 * @return array<string, mixed>|JSONResponse The runner's envelope, or the refusal.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 * AggregationQuery is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function reportGroups(AggregationRun $run, AggregationReportSpec $spec): array|JSONResponse {
		$columns = array_map(static fn (string $field): string => AggregateReportEnvelope::column(field: $field), $spec->groupFields);
		$filter  = $this->withRequestedRange(filter: $run->filter);
		if ($filter instanceof JSONResponse) {
			return $filter;
		}

		$run->filter = $filter;
		$layout      = new AggregationLayout(groupBy: $this->requestParams()->groupSpec(groupFields: $columns), metrics: $spec->metrics);
		$query       = $this->layoutQuery(filter: $run->filter, layout: $layout);
		if ($query instanceof JSONResponse) {
			return $query;
		}

		return $this->reportQuery()->runReport(run: $run, query: $query);
	}//end reportGroups()

	/**
	 * The filter narrowed to the request's `from`/`to` creation range, or the 400 when a bound does not parse.
	 *
	 * @param array<string, mixed> $filter The resolved filter map.
	 *
	 * @return array<string, mixed>|JSONResponse The narrowed filter, or the refusal.
	 */
	private function withRequestedRange(array $filter): array|JSONResponse {
		try {
			return $this->reportQuery()->withCreatedRange(
				filter: $filter,
				period: [
					'from' => (string)$this->request->getParam('from', ''),
					'to' => (string)$this->request->getParam('to', ''),
				]
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}
	}//end withRequestedRange()

	/**
	 * Whether a request flag is set: `true`, `1`, `yes` or `on`.
	 *
	 * @param mixed $value The raw param.
	 *
	 * @return bool
	 */
	private function isTrue(mixed $value): bool {
		if (is_bool($value) === true) {
			return $value;
		}

		return in_array(strtolower(trim((string)$value)), ['true', '1', 'yes', 'on'], true);
	}//end isTrue()

	/**
	 * Chart data for one report: `GET /api/objects/{register}/{schema}/chart`.
	 *
	 * Takes every parameter of {@see report()} (`groupBy`, `metric`/`field`,
	 * `metrics[...]`, `interval` with `from`/`to`, `having`, filters) plus
	 * `type` (bar, line, area, pie or doughnut; bar when absent), runs the
	 * report and answers `{labels, series: [{name, data}]}`, or for a pie or
	 * doughnut `{labels, series: [values], percentages}`. A time series keeps
	 * the report's gap-filled buckets, so a line chart is continuous. A
	 * refused report (400, 403, 404) is answered as it is.
	 *
	 * @param string $register Register reference.
	 * @param string $schema   Schema reference.
	 *
	 * @return JSONResponse The chart data with the report's `X-OR-Cache` header; 400 for an unknown type.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-chart-data-api-endpoints-for-frontend-visualization
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateChartData is a stateless helper over its arguments; there is nothing to inject.
	 * AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function chart(string $register, string $schema): JSONResponse {
		try {
			$type = AggregateChartData::type(raw: $this->request->getParam('type'));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		$report = $this->chartReport(register: $register, schema: $schema);
		if ($report->getStatus() !== Http::STATUS_OK) {
			return $report;
		}

		$response = new JSONResponse(['type' => $type] + $this->chartData(type: $type, data: $report->getData()));

		return self::withReportCacheHeaders(response: $response, report: $report);
	}//end chart()

	/**
	 * The report a chart is drawn from, or the refusal of its spec (400), its filter (404) or its run.
	 *
	 * @param string $register Register reference.
	 * @param string $schema   Schema reference.
	 *
	 * @return JSONResponse The report; any status other than 200 is a refusal.
	 */
	private function chartReport(string $register, string $schema): JSONResponse {
		$spec = $this->reportSpec();
		if ($spec instanceof JSONResponse) {
			return $spec;
		}

		$run     = new AggregationRun(register: $register, schema: $schema);
		$refused = $this->filterOrRefusal(run: $run, action: 'report');
		if ($refused !== null) {
			return $refused;
		}

		return $this->reportForRun(run: $run, spec: $spec);
	}//end chartReport()

	/**
	 * The chart's labels and series, read from the report's rows.
	 *
	 * @param string               $type The chart type.
	 * @param array<string, mixed> $data The report envelope.
	 *
	 * @return array<string, mixed> The chart data.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateChartData is a stateless helper over its arguments; there is nothing to inject.
	 * AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function chartData(string $type, array $data): array {
		$groupFields = $this->requestParams()->parseGroupByParam();
		$entries     = $this->requestParams()->reportEntries(metrics: $this->requestParams()->parseMetricsParam());

		return AggregateChartData::fromRows(
			rows: ($data['results'] ?? []),
			layout: [
				'type' => $type,
				'labelColumn' => $groupFields[0],
				'metricColumns' => array_values(AggregateReportEnvelope::metricNames(metrics: $entries)),
			]
		);
	}//end chartData()

	/**
	 * The chart response with the report's `X-OR-Cache` header and its `X-Cache` spelling.
	 *
	 * @param JSONResponse $response The chart response.
	 * @param JSONResponse $report   The report it was read from.
	 *
	 * @return JSONResponse The response, headers added.
	 */
	private static function withReportCacheHeaders(JSONResponse $response, JSONResponse $report): JSONResponse {
		$cacheHeader = (string)($report->getHeaders()['X-OR-Cache'] ?? 'miss');
		$response->addHeader('X-OR-Cache', $cacheHeader);
		$response->addHeader('X-Cache', strtoupper($cacheHeader));

		return $response;
	}//end withReportCacheHeaders()

	/**
	 * Period-over-period comparison: `GET /api/reports/compare`.
	 *
	 * Reads `register`, `schema`, one `metric` (default count) with its
	 * `field`, the filters object search reads, and two created-date ranges
	 * as `period1.from`, `period1.to`, `period2.from`, `period2.to` (PHP
	 * reads the dots as underscores; `period1[from]` works too). Each period
	 * is its own aggregation, with RBAC and multi-tenancy applied by the
	 * runner as for any other.
	 *
	 * @return JSONResponse `{period1: {label, from, to, <metric>}, period2: {...}, change: {absolute, percentage}, metric, field}`;
	 *                      400, 403 or 404 when refused.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 * AggregateReportPeriods is a stateless helper over its arguments; there is nothing to inject. AggregationQuery is a stateless helper
	 * over its arguments; there is nothing to inject.
	 */
	public function compare(): JSONResponse {
		$input = $this->requestParams()->comparison();
		if ($input === null) {
			return new JSONResponse(
				['error' => '`register`, `schema`, `period1.from`, `period1.to`, `period2.from` and `period2.to` are required'],
				Http::STATUS_BAD_REQUEST
			);
		}

		$run     = new AggregationRun(register: $input['register'], schema: $input['schema']);
		$refused = $this->filterOrRefusal(run: $run, action: 'compare');
		if ($refused !== null) {
			return $refused;
		}

		return $this->comparePeriods(run: $run, periods: $input['periods']);
	}//end compare()

	/**
	 * Run the one metric over both periods and answer them with the change between them.
	 *
	 * @param AggregationRun                                    $run     The references.
	 * @param array<string, array{from: string, to: string}> $periods `period1` and `period2`.
	 *
	 * @return JSONResponse Both periods and the change; 400, 403 or 404 when refused.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope and AggregateReportPeriods are stateless helpers; there is nothing to inject.
	 */
	private function comparePeriods(AggregationRun $run, array $periods): JSONResponse {
		$out = $this->periodValues(run: $run, periods: $periods);
		if ($out instanceof JSONResponse) {
			return $out;
		}

		return new JSONResponse($this->withChange(out: $out));
	}//end comparePeriods()

	/**
	 * Both periods with the change between them, the metric and its field.
	 *
	 * @param array<string, array<string, mixed>> $out `period1` and `period2` with the metric's value.
	 *
	 * @return array<string, mixed>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function withChange(array $out): array {
		$entries = $this->requestParams()->reportEntries(metrics: null);
		$column  = self::primaryColumn(entries: $entries);

		$out['change'] = AggregateReportPeriods::change(current: $out['period1'][$column], previous: $out['period2'][$column]);
		$out['metric'] = $entries[0]['metric'];
		$out['field']  = $this->requestParams()->reportField(entries: $entries);

		return $out;
	}//end withChange()

	/**
	 * The column name of the first metric entry.
	 *
	 * @param array<int, array{metric: string, field: mixed}> $entries The metric entries.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function primaryColumn(array $entries): string {
		$names = AggregateReportEnvelope::metricNames(metrics: $entries);

		return (string)reset($names);
	}//end primaryColumn()

	/**
	 * Each period with its label, range and the one metric's value, or the first refusal.
	 *
	 * @param AggregationRun                                 $run     The references and the filter.
	 * @param array<string, array{from: string, to: string}> $periods `period1` and `period2`.
	 *
	 * @return array<string, array<string, mixed>>|JSONResponse The periods by name, or the refusal.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope and AggregateReportPeriods are stateless helpers; there is nothing to inject.
	 */
	private function periodValues(AggregationRun $run, array $periods): array|JSONResponse {
		$entries = $this->requestParams()->reportEntries(metrics: null);
		$column  = self::primaryColumn(entries: $entries);
		$out     = [];
		foreach ($periods as $name => $period) {
			$result = $this->reportQuery()->periodResult(run: $run, metric: $entries[0] + $period);
			if ($result instanceof JSONResponse) {
				return $result;
			}

			$row          = $this->reportQuery()->periodHeader(period: $period);
			$row[$column] = ($result['value'] ?? null);
			$out[$name]   = $row;
		}

		return $out;
	}//end periodValues()
}//end class
