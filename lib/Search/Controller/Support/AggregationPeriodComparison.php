<?php

/**
 * AggregationPeriodComparison — one metric over two created-date periods.
 *
 * Runs the request's one metric over `period1` and `period2` and answers both
 * with the change between them, for the period-over-period compare endpoint.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The two periods of a compare request and the change between them.
 */
final class AggregationPeriodComparison {
	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The aggregation controller services (runner, validator).
	 * @param IRequest                      $request  The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Each period with its label, range and the one metric's value, the change between them, the metric and its field.
	 *
	 * @param AggregationRun                                 $run     The references and the filter.
	 * @param array<string, array{from: string, to: string}> $periods `period1` and `period2`.
	 *
	 * @return array<string, mixed>|JSONResponse The comparison, or the first refusal.
	 */
	public function compare(AggregationRun $run, array $periods): array|JSONResponse {
		$out = $this->periodValues(run: $run, periods: $periods);
		if ($out instanceof JSONResponse) {
			return $out;
		}

		return $this->withChange(out: $out);
	}//end compare()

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
		$params  = new AggregationRequestParams(request: $this->request);
		$entries = $params->reportEntries(metrics: null);
		$column  = self::primaryColumn(entries: $entries);

		$out['change'] = AggregateReportPeriods::change(current: $out['period1'][$column], previous: $out['period2'][$column]);
		$out['metric'] = $entries[0]['metric'];
		$out['field']  = $params->reportField(entries: $entries);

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
	 */
	private function periodValues(AggregationRun $run, array $periods): array|JSONResponse {
		$entries = (new AggregationRequestParams(request: $this->request))->reportEntries(metrics: null);
		$column  = self::primaryColumn(entries: $entries);
		$query   = new AggregationReportQuery(services: $this->services);
		$out     = [];
		foreach ($periods as $name => $period) {
			$result = $query->periodResult(run: $run, entry: $entries[0], period: $period);
			if ($result instanceof JSONResponse) {
				return $result;
			}

			$row          = $query->periodHeader(period: $period);
			$row[$column] = ($result['value'] ?? null);
			$out[$name]   = $row;
		}

		return $out;
	}//end periodValues()
}//end class
