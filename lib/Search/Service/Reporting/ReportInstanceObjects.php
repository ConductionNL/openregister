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
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;
use OCA\OpenRegister\Service\Aggregation\AggregationRunnerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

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
	 * @param AggregationRunnerInterface   $runner Runs one pair's query with the reader's rights.
	 * @param LoggerInterface              $logger Logs a pair whose aggregation failed.
	 */
	public function __construct(
		private readonly RegisterSchemaPairsInterface $pairs,
		private readonly AggregationRunnerInterface $runner,
		private readonly LoggerInterface $logger,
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
		$expression = (string)($section['expression'] ?? '');
		$refused = [
			$source->statusField !== null,
			(string)($section['type'] ?? 'grouped') === 'series',
			isset($section['currentValue']) === true,
			($section['metric'] ?? null) === ReportMetricExpression::SUMEXPR,
			preg_match('/\\b(DATEDIFF|SUMPRODUCT|SUMEXPR)\\s*\\(/i', $expression) === 1,
		];
		if (in_array(needle: true, haystack: $refused, strict: true) === true) {
			throw new InvalidArgumentException(
				'A report section with `scope: instance` can only count: a series, a status history, `currentValue` and per-object metrics are not available.'
			);
		}
	}//end assertCountable()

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
			$answer = $this->answer(pair: $pair, query: $query);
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
	 * One pair's answer, null when the reader may not aggregate it or it no longer resolves.
	 *
	 * @param array{0: string, 1: string} $pair  The register id and the schema id.
	 * @param AggregationQuery            $query The query.
	 *
	 * @return array<string, mixed>|null The runner's envelope.
	 *
	 * @throws Throwable Any failure other than not-authorized and not-found, after it is logged.
	 */
	private function answer(array $pair, AggregationQuery $query): ?array {
		try {
			return $this->runner->runAdhocByRef(registerRef: $pair[0], schemaRef: $pair[1], query: $query);
		} catch (NotAuthorizedException) {
			return null;
		} catch (Throwable $failure) {
			if ($this->isNotFound(failure: $failure) === true) {
				return null;
			}

			$this->logger->error(
				'An instance-wide report count failed on register {register}, schema {schema}',
				['register' => $pair[0], 'schema' => $pair[1], 'exception' => $failure]
			);
			throw $failure;
		}
	}//end answer()

	/**
	 * Whether the runner reported the register or schema as not found.
	 *
	 * The runner raises a plain RuntimeException for it, so the message and the cause tell it apart from other failures.
	 *
	 * @param Throwable $failure What the runner threw.
	 *
	 * @return bool True for a register or schema that no longer resolves.
	 */
	private function isNotFound(Throwable $failure): bool {
		if (($failure instanceof RuntimeException) === false) {
			return false;
		}

		$cause = $failure->getPrevious();
		if (($cause instanceof SchemaNotInRegisterException) === true || ($cause instanceof RegisterNotFoundException) === true) {
			return true;
		}

		return preg_match('/\bnot found\b/i', $failure->getMessage()) === 1;
	}//end isNotFound()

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
