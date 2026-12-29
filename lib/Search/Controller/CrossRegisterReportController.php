<?php

/**
 * OpenRegister CrossRegisterReportController
 *
 * `GET /api/reports/aggregate`: one aggregation across registers. Without
 * `interval` it answers the metric in total with a breakdown per register;
 * with `groupBy=@self.created&interval=<gap>` it answers a count time
 * series with one series per register. `registers=a,b` narrows the
 * registers (slugs or ids); every register is covered without it. Each
 * register/schema pair runs through the aggregation runner, so RBAC and
 * multi-tenancy apply per pair and a pair the caller may not read is left
 * out silently.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-cross-register-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Search\Service\Aggregation\CrossRegisterReport;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Organisation-wide aggregation across registers.
 */
class CrossRegisterReportController extends Controller {
	/**
	 * The bucket widths a cross-register series takes.
	 *
	 * @var list<string>
	 */
	private const INTERVALS = ['hour', 'day', 'week', 'month', 'quarter', 'year'];

	/**
	 * The fixed part of every pair's time-series query: a plain count.
	 *
	 * @var array{metric: string, metricField: null, filter: array{}, cumulative: false}
	 */
	private const SERIES_COUNT_INPUT = [
		'metric' => AggregationQuery::METRIC_COUNT,
		'metricField' => null,
		'filter' => [],
		'cumulative' => false,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                      $request  The current request.
	 * @param CrossRegisterReport           $report   Runs and merges the per-pair aggregations.
	 * @param AggregationControllerServices $services The aggregation runner (resolves a pair's schema) and the
	 *                                                time-series validator, shared with AggregationController.
	 */
	public function __construct(
		IRequest $request,
		private readonly CrossRegisterReport $report,
		private readonly AggregationControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Aggregate across registers.
	 *
	 * Reads `metric` (count, sum, min or max; count by default), `field`
	 * (required for any metric but count), `registers` (comma-separated),
	 * and for a time series `groupBy=@self.created`, `interval` and the
	 * optional `from`/`to` (the last twelve buckets without them).
	 *
	 * @return JSONResponse `{total, byRegister: [{register, <metric>}], metric, field}`, or
	 *                      `{labels, series: [{name, data}], metric, interval}`; 400 on a bad request.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-cross-register-reporting
	 *
	 * @no-admin-idor-exempt Guarded downstream: CrossRegisterReport computes the metric over the register/schema pairs the caller may read only;
	 *   no caller-supplied object id.
	 */
	public function aggregate(): JSONResponse {
		$metric = strtolower(trim((string)$this->request->getParam('metric', AggregationQuery::METRIC_COUNT)));
		if ($metric === '') {
			$metric = AggregationQuery::METRIC_COUNT;
		}

		$registers = $this->registerRefs();
		$interval = strtolower(trim((string)$this->request->getParam('interval', '')));
		if ($interval !== '') {
			return $this->series(metric: $metric, registers: $registers, interval: $interval);
		}

		return $this->totals(metric: $metric, registers: $registers);
	}//end aggregate()

	/**
	 * The register refs of `registers=a,b`, every register when empty.
	 *
	 * @return array<int, string>
	 */
	private function registerRefs(): array {
		$refs = array_map('trim', explode(',', (string)$this->request->getParam('registers', '')));

		return array_values(array_filter($refs, static fn (string $ref): bool => $ref !== ''));
	}//end registerRefs()

	/**
	 * The metric in total with a breakdown per register.
	 *
	 * @param string             $metric    The requested metric.
	 * @param array<int, string> $registers The register refs, every register when empty.
	 *
	 * @return JSONResponse
	 */
	private function totals(string $metric, array $registers): JSONResponse {
		$field = trim((string)$this->request->getParam('field', ''));
		if ($field === '') {
			$field = null;
		}

		try {
			$totals = $this->report->totals(
				query: AggregationQuery::create(metric: $metric, field: $field),
				registerRefs: $registers
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse($totals + ['metric' => $metric, 'field' => $field]);
	}//end totals()

	/**
	 * The count time series, one series per register.
	 *
	 * @param string             $metric    The requested metric; only count is accepted.
	 * @param array<int, string> $registers The register refs, every register when empty.
	 * @param string             $interval  The bucket width.
	 *
	 * @return JSONResponse
	 */
	private function series(string $metric, array $registers, string $interval): JSONResponse {
		$refusal = $this->seriesRefusal(metric: $metric, interval: $interval);
		if ($refusal !== null) {
			return new JSONResponse(['error' => $refusal], Http::STATUS_BAD_REQUEST);
		}

		$range = $this->seriesRange(interval: $interval);
		$queryFor = $this->seriesQueryFor(interval: $interval, range: $range);
		$result = $this->report->series(registerRefs: $registers, gap: $interval, range: $range, queryFor: $queryFor);

		return new JSONResponse($result + ['metric' => $metric, 'interval' => $interval]);
	}//end series()

	/**
	 * Why a time series cannot be answered, or null when it can.
	 *
	 * @param string $metric   The requested metric; only count is accepted.
	 * @param string $interval The bucket width.
	 *
	 * @return string|null The error, or null.
	 */
	private function seriesRefusal(string $metric, string $interval): ?string {
		if ($metric !== AggregationQuery::METRIC_COUNT) {
			return 'a cross-register time series counts objects; use metric=count';
		}

		// Checked here: a pair whose query does not validate is skipped as
		// unreadable, so a bad interval would otherwise answer an empty series.
		if (in_array($interval, self::INTERVALS, true) === false) {
			return '`interval` must be one of: '.implode(', ', self::INTERVALS);
		}

		return null;
	}//end seriesRefusal()

	/**
	 * The requested `from`/`to`, or the last twelve buckets when neither is given.
	 *
	 * @param string $interval The bucket width.
	 *
	 * @return array{from: string, to: string}
	 */
	private function seriesRange(string $interval): array {
		$range = [
			'from' => trim((string)$this->request->getParam('from', '')),
			'to' => trim((string)$this->request->getParam('to', '')),
		];
		if ($range['from'] === '' && $range['to'] === '') {
			return AggregateReportPeriods::defaultRange(gap: $interval, now: new DateTimeImmutable('now'));
		}

		return $range;
	}//end seriesRange()

	/**
	 * The query factory for one register/schema pair, validated on that pair's own schema.
	 *
	 * @param string                          $interval The bucket width.
	 * @param array{from: string, to: string} $range    The series range.
	 *
	 * @return Closure(string, string): AggregationQuery
	 */
	private function seriesQueryFor(string $interval, array $range): Closure {
		$groupBy = trim((string)$this->request->getParam('groupBy', '@self.created'));
		$input = [
			'field' => AggregateReportEnvelope::column(field: $groupBy),
			'interval' => $interval,
			'from' => $range['from'],
			'to' => $range['to'],
		] + self::SERIES_COUNT_INPUT;

		return fn (string $register, string $schema): AggregationQuery => $this->services->validator->validate(
			input: $input,
			schema: $this->services->runner->findSchema(schemaRef: $schema, registerRef: $register)
		);
	}//end seriesQueryFor()
}//end class
