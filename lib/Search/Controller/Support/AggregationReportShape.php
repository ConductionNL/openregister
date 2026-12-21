<?php

/**
 * AggregationReportShape — what a report request asks for and how its answer is shaped.
 *
 * Reads the group fields, metrics, `having` and `interval` of a report request,
 * and shapes the runner's envelope into the report rows and the chart data.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-provide-a-general-purpose-aggregation-api
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateChartData;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportEnvelope;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * The request side and the response shape of an aggregation report.
 */
final class AggregationReportShape {
	/**
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The shared request params of the aggregation endpoints.
	 *
	 * @return AggregationRequestParams The params reader.
	 */
	private function params(): AggregationRequestParams {
		return new AggregationRequestParams(request: $this->request);
	}//end params()

	/**
	 * The group fields, metrics and `having` of a report request, or the 400 that refuses it.
	 *
	 * @return AggregationReportSpec|JSONResponse
	 */
	public function spec(): AggregationReportSpec|JSONResponse {
		$groupFields = $this->params()->parseGroupByParam();
		if (count($groupFields) === 0) {
			return new JSONResponse(['error' => 'groupBy is required'], Http::STATUS_BAD_REQUEST);
		}

		$metrics = $this->params()->parseMetricsParam();
		$entries = $this->params()->reportEntries(metrics: $metrics);
		try {
			$having = $this->having(entries: $entries);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new AggregationReportSpec(groupFields: $groupFields, metrics: $metrics, entries: $entries, having: $having);
	}//end spec()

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
	private function having(array $entries): array {
		return AggregateReportEnvelope::parseHaving(
			raw: $this->request->getParam('having'),
			columns: array_values(AggregateReportEnvelope::metricNames(metrics: $entries))
		);
	}//end having()

	/**
	 * The `interval` of a time-series report, or null for a categorical one.
	 *
	 * @return string|null
	 */
	public function seriesInterval(): ?string {
		$interval = $this->request->getParam('interval');
		if (is_string($interval) === false || $interval === '') {
			return null;
		}

		return $interval;
	}//end seriesInterval()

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
	public function envelope(AggregationReportSpec $spec, array $result): array {
		$rows = $this->rows(result: $result, spec: $spec);

		return [
			'results' => AggregateReportEnvelope::applyHaving(rows: $rows, having: $spec->having),
			'total' => AggregateReportEnvelope::total(rows: $rows),
			'metric' => implode(',', array_column($spec->entries, 'metric')),
			'field' => $this->params()->reportField(entries: $spec->entries),
			'backend' => ($result['backend'] ?? null),
			'cached' => ($result['cached'] ?? false),
		];
	}//end envelope()

	/**
	 * The report's rows, with the trend column when a time series asks for it.
	 *
	 * @param array<string, mixed>  $result The runner's envelope.
	 * @param AggregationReportSpec $spec   What the report asks for.
	 *
	 * @return array<int, array<string, mixed>> The rows.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportEnvelope and AggregateReportPeriods are stateless helpers; there is nothing to inject.
	 */
	private function rows(array $result, AggregationReportSpec $spec): array {
		$rows = AggregateReportEnvelope::rows(groups: ($result['groups'] ?? []), groupFields: $spec->groupFields, metrics: $spec->entries);
		if ($this->seriesInterval() !== null && $this->isTrue(value: $this->request->getParam('trend')) === true) {
			$names = AggregateReportEnvelope::metricNames(metrics: $spec->entries);
			$rows  = AggregateReportPeriods::withTrend(rows: $rows, column: (string)reset($names));
		}

		return $rows;
	}//end rows()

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
	public function chartData(string $type, array $data): array {
		$groupFields = $this->params()->parseGroupByParam();
		$entries     = $this->params()->reportEntries(metrics: $this->params()->parseMetricsParam());

		return AggregateChartData::fromRows(
			type: $type,
			rows: ($data['results'] ?? []),
			labelColumn: $groupFields[0],
			metricColumns: array_values(AggregateReportEnvelope::metricNames(metrics: $entries))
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
	public static function withReportCacheHeaders(JSONResponse $response, JSONResponse $report): JSONResponse {
		$cacheHeader = (string)($report->getHeaders()['X-OR-Cache'] ?? 'miss');
		$response->addHeader('X-OR-Cache', $cacheHeader);
		$response->addHeader('X-Cache', strtoupper($cacheHeader));

		return $response;
	}//end withReportCacheHeaders()
}//end class
