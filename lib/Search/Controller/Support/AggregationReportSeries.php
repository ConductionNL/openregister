<?php

/**
 * AggregationReportSeries — the time-series section of an aggregation report.
 *
 * Builds the bucketed date range, runs the series query and returns the zero-filled,
 * labelled series of a report, or the refusal when the report spec cannot carry one.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use DateTimeImmutable;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The series section of the aggregation report.
 */
final class AggregationReportSeries {
	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The aggregation controller services (runner, validator).
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Run a time-series report: one date field, one metric, every bucket of
	 * the range present and labelled.
	 *
	 * @param AggregationRun        $run      The references and the filter.
	 * @param AggregationReportSpec $spec     What the report asks for; exactly one group field, a date, and one metric.
	 * @param string                $interval The bucket width as sent.
	 *
	 * @return array<string, mixed>|JSONResponse The runner's envelope with filled, labelled buckets, or the refusal.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 * AggregateReportPeriods is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function reportSeries(AggregationRun $run, AggregationReportSpec $spec, string $interval): array|JSONResponse {
		$refusal = self::seriesRefusal(spec: $spec);
		if ($refusal !== null) {
			return $refusal;
		}

		$window = ['interval' => $interval, 'range' => $this->seriesRange(gap: strtolower($interval)), 'metric' => $spec->entries[0]['metric']];
		$result = $this->runSeries(run: $run, input: self::seriesInput(spec: $spec, window: $window));
		if ($result instanceof JSONResponse) {
			return $result;
		}

		return self::filledSeries(result: $result, window: $window);
	}//end reportSeries()

	/**
	 * Build the non-cumulative series query over the run's filter and run it.
	 *
	 * @param AggregationRun       $run   The references and the filter.
	 * @param array<string, mixed> $input The series input without filter and cumulative flag.
	 *
	 * @return array<string, mixed>|JSONResponse The runner's envelope, or the refusal.
	 */
	private function runSeries(AggregationRun $run, array $input): array|JSONResponse {
		$reportQuery = new AggregationReportQuery(services: $this->services);
		$query       = $reportQuery->seriesQuery(run: $run, input: $input + ['filter' => $run->filter, 'cumulative' => false]);
		if ($query instanceof JSONResponse) {
			return $query;
		}

		return $reportQuery->runReport(run: $run, query: $query);
	}//end runSeries()

	/**
	 * The 400 that refuses a time series asking for more than one group field or metric.
	 *
	 * @param AggregationReportSpec $spec What the report asks for.
	 *
	 * @return JSONResponse|null The refusal, or null for one date field and one metric.
	 */
	private static function seriesRefusal(AggregationReportSpec $spec): ?JSONResponse {
		if (count($spec->groupFields) > 1 || count($spec->entries) > 1) {
			return new JSONResponse(
				['error' => 'a time series takes one date field in `groupBy` and one metric'],
				Http::STATUS_BAD_REQUEST
			);
		}

		return null;
	}//end seriesRefusal()

	/**
	 * The time-series request as the validator reads it, without the filter
	 * and the cumulative flag that follow it.
	 *
	 * @param AggregationReportSpec                                                           $spec   One date field and one metric.
	 * @param array{interval: string, range: array{from: string, to: string}, metric: string} $window The bucket width as sent, the range and the metric.
	 *
	 * @return array<string, mixed> The input, in validator order.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function seriesInput(AggregationReportSpec $spec, array $window): array {
		return [
			'field' => AggregateReportEnvelope::column(field: $spec->groupFields[0]),
			'interval' => $window['interval'],
			'from' => $window['range']['from'],
			'to' => $window['range']['to'],
			'metric' => $window['metric'],
			'metricField' => $spec->entries[0]['field'],
		];
	}//end seriesInput()

	/**
	 * The runner's envelope with every bucket of the range present and labelled.
	 *
	 * @param array<string, mixed>                                                            $result The runner's envelope.
	 * @param array{interval: string, range: array{from: string, to: string}, metric: string} $window The bucket width as sent, the range and the metric.
	 *
	 * @return array<string, mixed> The envelope with filled, labelled buckets.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function filledSeries(array $result, array $window): array {
		$gap    = strtolower($window['interval']);
		$groups = AggregateReportPeriods::fillGaps(
			groups: ($result['groups'] ?? []),
			gap: $gap,
			range: $window['range'],
			metric: $window['metric']
		);
		$result['groups'] = self::labelledBuckets(groups: $groups, gap: $gap);

		return $result;
	}//end filledSeries()

	/**
	 * The `from`/`to` range of a time series; the last twelve buckets when neither is sent.
	 *
	 * @param string $gap The bucket width, lower case.
	 *
	 * @return array{from: string, to: string}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function seriesRange(string $gap): array {
		$range = [
			'from' => (string)$this->request->getParam('from', ''),
			'to' => (string)$this->request->getParam('to', ''),
		];
		if ($range['from'] === '' && $range['to'] === '') {
			$range = AggregateReportPeriods::defaultRange(gap: $gap, now: new DateTimeImmutable('now'));
		}

		return $range;
	}//end seriesRange()

	/**
	 * The buckets with their keys turned into labels, such as `2026-01` for a month.
	 *
	 * @param array<int, array<string, mixed>> $groups The filled buckets.
	 * @param string                           $gap    The bucket width, lower case.
	 *
	 * @return array<int, array<string, mixed>> The labelled buckets.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function labelledBuckets(array $groups, string $gap): array {
		foreach ($groups as $index => $group) {
			$groups[$index]['key'] = AggregateReportPeriods::label(key: (string)($group['key'] ?? ''), gap: $gap);
		}

		return $groups;
	}//end labelledBuckets()
}//end class
