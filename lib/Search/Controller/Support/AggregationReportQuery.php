<?php

/**
 * AggregationReportQuery — runs one report query and narrows a filter to a created-at range.
 *
 * Runs an ad-hoc report query through the aggregation runner (403 when not authorised, 404 when
 * the register or schema is unknown) and narrows a filter to a `_created` range; shared by the
 * report, series and compare paths.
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

use InvalidArgumentException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use RuntimeException;

/**
 * One report query through the aggregation runner.
 */
final class AggregationReportQuery {
	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services The aggregation controller services (runner, validator).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
	) {
	}//end __construct()

	/**
	 * Run a report query; the runner decides access.
	 *
	 * @param AggregationRun   $run   The references.
	 * @param AggregationQuery $query The validated query.
	 *
	 * @return array<string, mixed>|JSONResponse The runner's envelope, 403 when refused, 404 when unknown.
	 */
	public function runReport(AggregationRun $run, AggregationQuery $query): array|JSONResponse {
		try {
			return $this->services->runner->runAdhocByRef(registerRef: $run->register, schemaRef: $run->schema, query: $query);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}//end runReport()

	/**
	 * The filter narrowed to objects created in `from`..`to`, both inclusive;
	 * a `_created` condition the caller already sent is kept beside it.
	 *
	 * @param array<string, mixed> $filter The resolved filter map.
	 * @param string               $from   The range start, or ''.
	 * @param string               $to     The range end, or ''.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When a bound does not parse.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-date-range-filtering-and-period-over-period-comparison
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function withCreatedRange(array $filter, string $from, string $to): array {
		$range = AggregateReportPeriods::createdRange(from: $from, to: $to);
		if ($range === []) {
			return $filter;
		}

		$existing = ($filter['_created'] ?? []);
		if (is_array($existing) === false) {
			$existing = ['eq' => $existing];
		}

		$filter['_created'] = array_merge($existing, $range);

		return $filter;
	}//end withCreatedRange()

	/**
	 * The validated time-series query, or the 400 or 404 that refuses it.
	 *
	 * @param AggregationRun       $run   The references.
	 * @param array<string, mixed> $input The time-series request as the validator reads it.
	 *
	 * @return AggregationQuery|JSONResponse
	 */
	public function seriesQuery(AggregationRun $run, array $input): AggregationQuery|JSONResponse {
		try {
			$schemaEntity = $this->services->runner->findSchema(schemaRef: $run->schema, registerRef: $run->register);
			return $this->services->validator->validate(input: $input, schema: $schemaEntity);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}
	}//end seriesQuery()

	/**
	 * The metric over the objects created in one period, or the refusal.
	 *
	 * @param AggregationRun                       $run    The references and the filter.
	 * @param array{metric: string, field: mixed}  $entry  The one metric.
	 * @param array{from: string, to: string}      $period The period.
	 *
	 * @return array<string, mixed>|JSONResponse The runner's envelope, or the refusal.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregationQuery is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function periodResult(AggregationRun $run, array $entry, array $period): array|JSONResponse {
		try {
			$query = AggregationQuery::create(
				metric: $entry['metric'],
				field: $entry['field'],
				filter: $this->withCreatedRange(filter: $run->filter, from: $period['from'], to: $period['to'])
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return $this->runReport(run: $run, query: $query);
	}//end periodResult()

	/**
	 * A period's label and bounds.
	 *
	 * @param array{from: string, to: string} $period The period.
	 *
	 * @return array{label: string, from: string, to: string}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AggregateReportPeriods is a stateless helper over its arguments; there is nothing to inject.
	 */
	public function periodHeader(array $period): array {
		return [
			'label' => AggregateReportPeriods::periodLabel(from: $period['from'], to: $period['to']),
			'from' => $period['from'],
			'to' => $period['to'],
		];
	}//end periodHeader()
}//end class
