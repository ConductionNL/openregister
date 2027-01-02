<?php

/**
 * Runs a report section's query across every register and schema of the instance.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * Counts an instance-wide `objects` section: the same query on every register and
 * schema pair, with the reader's rights, the answers added up. A pair the reader may
 * not aggregate adds nothing; a schema a register lists but that no longer exists
 * is skipped. Any other failure is logged with its register and schema and rethrown,
 * so a broken pair never counts as zero. Only COUNT adds up across pairs, so any other metric is refused.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportInstanceObjects {
	/**
	 * Constructor.
	 *
	 * @param RegisterSchemaPairsInterface $pairs  Lists the register and schema pairs that hold objects.
	 * @param InstancePairAnswer           $runner Runs one pair's query with the reader's rights.
	 */
	public function __construct(
		private readonly RegisterSchemaPairsInterface $pairs,
		private readonly InstancePairAnswer $runner,
	) {
	}//end __construct()

	/**
	 * Refuse a section an instance-wide count cannot answer: a series, a status history,
	 * a current-value match and the per-object metrics (DATEDIFF, SUMPRODUCT, SUMEXPR).
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the section asks for one of those.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function assertCountable(ReportSectionSource $source, array $section): void {
		if ($this->refusesCounting(source: $source, section: $section) === true) {
			throw new InvalidArgumentException(
				'A report section with `scope: instance` can only count: a series, a histogram, a status history, '
				.'`currentValue`, percentiles and per-object metrics are not available.'
			);
		}
	}//end assertCountable()

	/**
	 * Whether the section asks for more than a count.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	private function refusesCounting(ReportSectionSource $source, array $section): bool {
		$refusedMetrics = [ReportMetricExpression::SUMEXPR, ReportMetricExpression::PERCENTILE];
		$refusedCalls   = '/\\b(DATEDIFF|SUMPRODUCT|SUMEXPR|MEDIAN|P[1-9][0-9]?)\\s*\\(/i';
		$type           = (string)($section['type'] ?? 'grouped');

		return $source->statusField !== null
			|| in_array(needle: $type, haystack: ['series', 'histogram'], strict: true) === true
			|| isset($section['currentValue']) === true
			|| in_array(needle: ($section['metric'] ?? null), haystack: $refusedMetrics, strict: true) === true
			|| preg_match($refusedCalls, (string)($section['expression'] ?? '')) === 1;
	}//end refusesCounting()

	/**
	 * Run the query on every pair and add the answers up.
	 *
	 * @param AggregationQuery $query The section's query.
	 *
	 * @return array<string, mixed> `{count}` for one number, `{groups: [{key, value}]}` for a grouped query.
	 *
	 * @throws InvalidArgumentException When the query's metric is not COUNT.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function run(AggregationQuery $query): array {
		if ($query->metric !== AggregationQuery::METRIC_COUNT) {
			throw new InvalidArgumentException('A report section with `scope: instance` can only count; `'.$query->metric.'` is not available.');
		}

		$answers = $this->answers(query: $query);
		if ($query->groupBy === null) {
			return ['count' => $this->total(answers: $answers)];
		}

		return ['groups' => $this->mergedGroups(answers: $answers)];
	}//end run()

	/**
	 * The answer of every pair the reader may aggregate.
	 *
	 * @param AggregationQuery $query The query.
	 *
	 * @return list<array<string, mixed>> The runner's envelopes.
	 */
	private function answers(AggregationQuery $query): array {
		$answers = [];
		foreach ($this->pairs() as $pair) {
			$answer = $this->runner->of(pair: $pair, query: $query);
			if ($answer !== null) {
				$answers[] = $answer;
			}
		}

		return $answers;
	}//end answers()

	/**
	 * Every register and schema pair of the instance that holds objects, as references.
	 *
	 * @return list<array{0: string, 1: string}> Register id and schema id.
	 */
	private function pairs(): array {
		$pairs = [];
		foreach ($this->pairs->getAllRegisterSchemaPairs() as $pair) {
			$pairs[] = [(string)$pair['registerId'], (string)$pair['schemaId']];
		}

		return $pairs;
	}//end pairs()

	/**
	 * The sum of the ungrouped answers.
	 *
	 * @param list<array<string, mixed>> $answers The envelopes.
	 *
	 * @return int The total count.
	 */
	private function total(array $answers): int {
		$total = 0;
		foreach ($answers as $answer) {
			$total += (int)($answer['value'] ?? $answer['count'] ?? 0);
		}

		return $total;
	}//end total()

	/**
	 * The grouped answers merged by key, each key's counts added up, in the order a key was first seen.
	 *
	 * @param list<array<string, mixed>> $answers The envelopes.
	 *
	 * @return list<array{key: mixed, value: int}> The groups.
	 */
	private function mergedGroups(array $answers): array {
		$merged = [];
		foreach ($answers as $answer) {
			foreach (($answer['groups'] ?? []) as $group) {
				$slot = json_encode($group['key'] ?? null);
				$merged[$slot] ??= ['key' => ($group['key'] ?? null), 'value' => 0];
				$merged[$slot]['value'] += (int)($group['value'] ?? $group['count'] ?? 0);
			}
		}

		return array_values($merged);
	}//end mergedGroups()
}//end class
