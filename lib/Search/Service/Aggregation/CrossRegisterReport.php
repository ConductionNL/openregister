<?php

/**
 * CrossRegisterReport — one aggregation over several registers.
 *
 * Runs a count (or any one metric) on every register/schema pair that has a
 * magic table, discovered through `getAllRegisterSchemaPairs()`, and merges
 * the per-pair figures per register: a total with a `byRegister` breakdown,
 * or a time series with one series per register. Every pair goes through
 * the aggregation runner, so RBAC and multi-tenancy apply to each pair as
 * they do to a single-schema report. A pair the caller may not read, or
 * that no longer resolves, is left out without an error, so a register the
 * caller cannot see adds nothing and is not named.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-cross-register-reporting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Aggregation;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;
use OCA\OpenRegister\Search\Controller\Support\AggregationControllerServices;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use RuntimeException;
use OCA\OpenRegister\Support\NumericValue;

/**
 * Merges per-pair aggregations into an organisation-wide report.
 */
class CrossRegisterReport {
	/**
	 * Constructor.
	 *
	 * @param AggregationControllerServices $services  Its runner runs each pair's aggregation, RBAC and
	 *                                                 multi-tenancy included.
	 * @param RegisterSchemaPairsInterface  $locator   Lists the register/schema pairs that hold objects.
	 * @param RegisterMapperInterface       $registers Names a register by its slug.
	 * @param SchemaMapperInterface|null    $schemas   Loads the pairs' schemas in one query before the per-pair
	 *                                                 runs resolve them; none: each run reads its own.
	 */
	public function __construct(
		private readonly AggregationControllerServices $services,
		private readonly RegisterSchemaPairsInterface $locator,
		private readonly RegisterMapperInterface $registers,
		private readonly ?SchemaMapperInterface $schemas = null,
	) {
	}//end __construct()

	/**
	 * The metric over every readable pair, in total and per register.
	 *
	 * @param string             $metric       The metric: count, sum, min or max (an average of averages is not one).
	 * @param string|null        $field        The field the metric runs over; null for count.
	 * @param array<int, string> $registerRefs Register slugs or ids to cover; every register when empty.
	 *
	 * @return array{total: int|float, byRegister: list<array<string, string|int|float>>} Each register entry
	 *                                                                                   names the register and
	 *                                                                                   carries the figure under
	 *                                                                                   the metric's name.
	 *
	 * @throws InvalidArgumentException When the metric or field is not a valid aggregation, or is avg or count_distinct.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-cross-register-reporting
	 */
	public function totals(string $metric, ?string $field, array $registerRefs=[]): array {
		if ($metric === 'avg') {
			throw new InvalidArgumentException('avg cannot be combined across registers; ask for sum and count instead');
		}

		// The same value in two registers would count twice if the per-register figures were added.
		if ($metric === AggregationQuery::METRIC_COUNT_DISTINCT) {
			throw new InvalidArgumentException('count_distinct cannot be combined across registers; ask for it per register instead');
		}

		$query = AggregationQuery::create(metric: $metric, field: $field);
		$byRegister = [];
		foreach ($this->valuesPerRegister(registerRefs: $registerRefs, query: $query) as $register => $values) {
			$byRegister[] = ['register' => (string)$register, $metric => self::combine(metric: $metric, values: $values)];
		}

		$total = self::combine(metric: $metric, values: array_column($byRegister, $metric));

		return ['total' => $total, 'byRegister' => $byRegister];
	}//end totals()

	/**
	 * The numeric figure of every readable pair, grouped by register name.
	 *
	 * @param array<int, string> $registerRefs Register slugs or ids to cover; every register when empty.
	 * @param AggregationQuery   $query        The metric each pair runs.
	 *
	 * @return array<string|int, list<int|float>> The pair figures per register, in pair order.
	 */
	private function valuesPerRegister(array $registerRefs, AggregationQuery $query): array {
		$perRegister = [];
		foreach ($this->pairs(registerRefs: $registerRefs) as $pair) {
			$result = $this->runPair(pair: $pair, queryFor: static fn (): AggregationQuery => $query);
			if ($result === null || is_numeric($result['value'] ?? null) === false) {
				continue;
			}

			$perRegister[$pair['register']][] = $result['value'] + 0;
		}

		return $perRegister;
	}//end valuesPerRegister()

	/**
	 * A count time series per register over the objects' creation date.
	 *
	 * Every series carries every bucket of the range, 0 where a register
	 * had nothing, so the series line up with the shared labels.
	 *
	 * @param array<int, string>              $registerRefs Register slugs or ids to cover; every register when empty.
	 * @param string                          $gap          The bucket width (day, week, month, quarter, year).
	 * @param array{from: string, to: string} $range        The ISO-8601 range, `to` exclusive.
	 * @param callable                        $queryFor     Builds the validated time-series query for a pair:
	 *                                                      fn (string $register, string $schema): AggregationQuery.
	 *
	 * @return array{labels: list<string>, series: list<array{name: string, data: list<int|float>}>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-cross-register-reporting
	 */
	public function series(array $registerRefs, string $gap, array $range, callable $queryFor): array {
		$perRegister = [];
		foreach ($this->pairs(registerRefs: $registerRefs) as $pair) {
			$result = $this->runPair(pair: $pair, queryFor: $queryFor);
			if ($result === null) {
				continue;
			}

			$buckets = AggregateReportPeriods::fillGaps(groups: ($result['groups'] ?? []), gap: $gap, range: $range, metric: AggregationQuery::METRIC_COUNT);
			$perRegister[$pair['register']] = self::addUp(sums: ($perRegister[$pair['register']] ?? []), counts: self::byLabel(buckets: $buckets, gap: $gap));
		}

		return self::lineUp(perRegister: $perRegister);
	}//end series()

	/**
	 * A pair's bucket counts keyed by their period label.
	 *
	 * @param list<array<string, mixed>> $buckets The gap-filled buckets.
	 * @param string                     $gap     The bucket width.
	 *
	 * @return array<string|int, int|float> The count per label.
	 */
	private static function byLabel(array $buckets, string $gap): array {
		$counts = [];
		foreach ($buckets as $bucket) {
			$label = AggregateReportPeriods::label(key: (string)($bucket['key'] ?? ''), gap: $gap);
			$counts[$label] = (($counts[$label] ?? 0) + (($bucket['value'] ?? 0) + 0));
		}

		return $counts;
	}//end byLabel()

	/**
	 * Add one pair's counts to its register's running sums.
	 *
	 * @param array<string|int, int|float> $sums   The register's sums so far.
	 * @param array<string|int, int|float> $counts The pair's counts.
	 *
	 * @return array<string|int, int|float> The sums with the counts added.
	 */
	private static function addUp(array $sums, array $counts): array {
		foreach ($counts as $label => $count) {
			$sums[$label] = NumericValue::add(left: ($sums[$label] ?? 0), right: $count);
		}

		return $sums;
	}//end addUp()

	/**
	 * The shared, sorted labels and one series per register with a figure for every label.
	 *
	 * @param array<string|int, array<string|int, int|float>> $perRegister The sums per register and label.
	 *
	 * @return array{labels: list<string>, series: list<array{name: string, data: list<int|float>}>}
	 */
	private static function lineUp(array $perRegister): array {
		$labels = [];
		foreach ($perRegister as $values) {
			$labels += array_fill_keys(array_keys($values), true);
		}

		$labels = array_keys($labels);
		sort($labels);
		$series = [];
		foreach ($perRegister as $register => $values) {
			$series[] = ['name' => (string)$register, 'data' => array_map(static fn ($label): int|float => ($values[$label] ?? 0), $labels)];
		}

		return ['labels' => array_map('strval', $labels), 'series' => $series];
	}//end lineUp()

	/**
	 * The pairs to aggregate, each with the register's slug as its name.
	 *
	 * Their schemas are loaded in one query (by id, as the per-pair register-scoped
	 * lookup reads them), so a fleet's few hundred pairs do not each read their own.
	 *
	 * @param array<int, string> $registerRefs Register slugs or ids; every register when empty.
	 *
	 * @return list<array{registerId: int, schemaId: int, register: string}>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-cross-register-reporting
	 */
	private function pairs(array $registerRefs): array {
		$slugs = $this->registers->getIdToSlugMap();
		$wanted = self::normalisedRefs(refs: $registerRefs);
		$pairs = [];
		foreach ($this->locator->getAllRegisterSchemaPairs() as $pair) {
			$registerId = (int)($pair['registerId'] ?? 0);
			$named = ['registerId' => $registerId, 'schemaId' => (int)($pair['schemaId'] ?? 0), 'register' => (string)($slugs[$registerId] ?? $registerId)];
			if (self::isWanted(pair: $named, wanted: $wanted) === true) {
				$pairs[] = $named;
			}
		}

		$this->schemas?->preloadUnfiltered(ids: array_column($pairs, 'schemaId'));

		return $pairs;
	}//end pairs()

	/**
	 * The register references, trimmed and lower-cased, without the empty ones.
	 *
	 * @param array<int, string> $refs Register slugs or ids.
	 *
	 * @return list<string>
	 */
	private static function normalisedRefs(array $refs): array {
		$normalised = array_map(static fn ($ref): string => strtolower(trim((string)$ref)), $refs);

		return array_values(array_filter($normalised, static fn (string $ref): bool => $ref !== ''));
	}//end normalisedRefs()

	/**
	 * Whether a pair belongs to the registers asked for: any when none were asked,
	 * else one whose slug (case-insensitively) or id was named.
	 *
	 * @param array{registerId: int, schemaId: int, register: string} $pair   The named pair.
	 * @param list<string>                                            $wanted The normalised references.
	 *
	 * @return bool
	 */
	private static function isWanted(array $pair, array $wanted): bool {
		if ($wanted === []) {
			return true;
		}

		return in_array(strtolower($pair['register']), $wanted, true) === true || in_array((string)$pair['registerId'], $wanted, true) === true;
	}//end isWanted()

	/**
	 * Run one pair, or null when the caller may not read it or it no longer resolves.
	 *
	 * @param array{registerId: int, schemaId: int, register: string} $pair     The pair.
	 * @param callable                                                $queryFor Builds the pair's query:
	 *                                                                          fn (string $register, string $schema).
	 *
	 * @return array<string, mixed>|null The runner's envelope.
	 */
	private function runPair(array $pair, callable $queryFor): ?array {
		try {
			return $this->services->runner->runAdhocByRef(
				registerRef: (string)$pair['registerId'],
				schemaRef: (string)$pair['schemaId'],
				query: $queryFor((string)$pair['registerId'], (string)$pair['schemaId'])
			);
		} catch (NotAuthorizedException | RuntimeException | InvalidArgumentException) {
			// Transparent RBAC: a pair the caller may not read adds nothing,
			// and neither does one whose schema or date field does not resolve.
			return null;
		}
	}//end runPair()

	/**
	 * One register's figure from its pairs' figures.
	 *
	 * Count and sum add up; min and max take the extreme.
	 *
	 * @param string                $metric The metric.
	 * @param array<int, int|float> $values The pair figures.
	 *
	 * @return int|float
	 */
	private static function combine(string $metric, array $values): int|float {
		if ($values === []) {
			return 0;
		}

		return match ($metric) {
			'min' => min($values),
			'max' => max($values),
			default => array_sum($values),
		};
	}//end combine()
}//end class
