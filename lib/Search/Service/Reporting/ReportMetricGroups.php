<?php

/**
 * A calculated metric per group: the expression evaluated once for every
 * group key, each aggregation in it run once, grouped.
 *
 * A group an aggregation has no row for counts as 0 there, so a ratio is 0
 * for a group without hits and null for a group with no rows at all.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Evaluates one expression per group through a grouped aggregation runner.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
final class ReportMetricGroups {
	/**
	 * The calls with no grouped form: per-object calls and references to another section.
	 *
	 * @var array<int, string>
	 */
	private const UNGROUPED = [
		ReportMetricExpression::DATEDIFF,
		ReportMetricExpression::SUMPRODUCT,
		ReportMetricExpression::SUMEXPR,
		ReportMetricExpression::LOOKUP,
		ReportMetricExpression::PERCENTILE,
		ReportMetricExpression::WITHIN,
		ReportMetricExpression::GROUPS,
	];

	/**
	 * Each aggregation's values by group key, by the aggregation's signature.
	 *
	 * @var array<string, array<string, int|float>>
	 */
	private array $answers = [];

	/**
	 * Constructor.
	 *
	 * @param \Closure      $run      `fn(string $metric, ?string $field, array $extraFilter, string $groupBy): mixed`, the grouped run's `groups`.
	 * @param string        $groupBy  The field the groups are on.
	 * @param \Closure|null $products `fn(array $factors, array $extraFilter, string $groupBy): array<string, float>`, the SUMPRODUCT per group;
	 *                               null leaves SUMPRODUCT ungrouped.
	 * @param \Closure|null $lookups  `fn(string $name, array $extraFilter, string $groupBy): array<string, float>`, the keyed sum of the
	 *                               section's lookup of that name per group; null refuses LOOKUP.
	 */
	public function __construct(
		private readonly \Closure $run,
		private readonly string $groupBy,
		private readonly ?\Closure $products = null,
		private readonly ?\Closure $lookups = null,
	) {
	}//end __construct()

	/**
	 * The expression's value per group key, rounded.
	 *
	 * @param ReportMetricExpression $expression The expression.
	 * @param int                    $decimals   The decimals to round to.
	 *
	 * @return array<int, array{key: string, value: float|null}>
	 *
	 * @throws InvalidArgumentException When the expression uses DATEDIFF, SUMEXPR, WITHIN or GROUPS,
	 *                                   or SUMPRODUCT without a products reader.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function values(ReportMetricExpression $expression, int $decimals): array {
		$expression->evaluate(aggregate: fn (mixed ...$call): int => $this->collect(call: $call));
		$groups = [];
		foreach ($this->keys() as $key) {
			$value = $expression->evaluate(
				aggregate: fn (mixed ...$call): int|float => $this->answer(signature: self::signature(call: $call), key: $key)
			);
			$groups[] = ['key' => $key, 'value' => self::rounded(value: $value, decimals: $decimals)];
		}

		return $groups;
	}//end values()

	/**
	 * Run one aggregation grouped, once; the first pass of values().
	 *
	 * @param array<int, mixed> $call The aggregation: metric, field, its own condition, and for DATEDIFF the dates.
	 *
	 * @return int Always 0: the first pass only collects.
	 *
	 * @throws InvalidArgumentException For DATEDIFF, SUMPRODUCT, SUMEXPR, WITHIN or GROUPS, which have no grouped form.
	 */
	private function collect(array $call): int {
		[$metric, $field, $extra] = $call;
		$sums = $this->perObject(call: $call);
		if ($sums !== null) {
			$this->answers[self::signature(call: $call)] ??= self::byKey(groups: self::asGroups(sums: $sums));

			return 0;
		}

		if (in_array($metric, self::UNGROUPED, true) === true) {
			throw new InvalidArgumentException(strtoupper($metric).' cannot be grouped; leave out groupBy');
		}

		$this->answers[self::signature(call: $call)] ??= self::byKey(groups: ($this->run)($metric, $field, $extra, $this->groupBy));

		return 0;
	}//end collect()

	/**
	 * The per-group sums of a call answered per object (SUMPRODUCT, LOOKUP), or null when no reader answers it.
	 *
	 * @param array<int, mixed> $call The aggregation: metric, field, its own condition, and its arguments.
	 *
	 * @return array<string, float>|null
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function perObject(array $call): ?array {
		$readers = [ReportMetricExpression::SUMPRODUCT => $this->products, ReportMetricExpression::LOOKUP => $this->lookups];
		$reader  = ($readers[$call[0]] ?? null);
		if ($reader === null) {
			return null;
		}

		return $reader(($call[3]['factors'] ?? $call[3]['lookup'] ?? null), $call[2], $this->groupBy);
	}//end perObject()

	/**
	 * Every group key any aggregation answered, in first-seen order.
	 *
	 * @return array<int, string>
	 */
	private function keys(): array {
		$keys = [];
		foreach ($this->answers as $byKey) {
			$keys = array_merge($keys, array_map('strval', array_keys($byKey)));
		}

		return array_values(array_unique($keys));
	}//end keys()

	/**
	 * One aggregation's value for a group, 0 when it has no row there.
	 *
	 * @param string $signature The aggregation's signature.
	 * @param string $key       The group key.
	 *
	 * @return int|float
	 */
	private function answer(string $signature, string $key): int|float {
		return ($this->answers[$signature][$key] ?? 0);
	}//end answer()

	/**
	 * The signature of one aggregation: its metric, field, own condition and, for SUMPRODUCT, its factors.
	 *
	 * @param array<int, mixed> $call The aggregation as the expression hands it over.
	 *
	 * @return string
	 */
	private static function signature(array $call): string {
		return (string)json_encode(array_slice($call, 0, 4));
	}//end signature()

	/**
	 * A value rounded to the decimals; null stays null.
	 *
	 * @param float|null $value    The value.
	 * @param int        $decimals The decimals.
	 *
	 * @return float|null
	 */
	private static function rounded(?float $value, int $decimals): ?float {
		if ($value === null) {
			return null;
		}

		return round($value, $decimals);
	}//end rounded()

	/**
	 * The values of a grouped run by their group key.
	 *
	 * @param mixed $groups The run's groups, `[{key, value|count}]`.
	 *
	 * @return array<string, int|float>
	 */
	private static function byKey(mixed $groups): array {
		$byKey = [];
		if (is_array($groups) === false) {
			return $byKey;
		}

		foreach ($groups as $group) {
			if (is_array($group) === true) {
				$byKey[(string)($group['key'] ?? '')] = self::number(value: ($group['value'] ?? $group['count'] ?? 0));
			}
		}

		return $byKey;
	}//end byKey()

	/**
	 * A sum by group key as the `{key, value}` list a grouped run answers.
	 *
	 * @param array<string, int|float> $sums The sum by group key.
	 *
	 * @return array<int, array{key: string, value: int|float}>
	 */
	private static function asGroups(array $sums): array {
		$groups = [];
		foreach ($sums as $key => $value) {
			$groups[] = ['key' => (string)$key, 'value' => $value];
		}

		return $groups;
	}//end asGroups()

	/**
	 * A run's value as a number.
	 *
	 * @param mixed $value The value.
	 *
	 * @return int|float
	 */
	private static function number(mixed $value): int|float {
		if (is_int($value) === true) {
			return $value;
		}

		return (float)$value;
	}//end number()
}//end class
