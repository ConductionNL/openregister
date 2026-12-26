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
	 * Each aggregation's values by group key, by the aggregation's signature.
	 *
	 * @var array<string, array<string, int|float>>
	 */
	private array $answers = [];

	/**
	 * Constructor.
	 *
	 * @param \Closure $run `fn(string $metric, ?string $field, array $extraFilter): array`, the grouped run's `groups`.
	 */
	public function __construct(
		private readonly \Closure $run,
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
	 * @throws InvalidArgumentException When the expression uses DATEDIFF.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function values(ReportMetricExpression $expression, int $decimals): array {
		$expression->evaluate(aggregate: $this->collect(...));
		$groups = [];
		foreach ($this->keys() as $key) {
			$value = $expression->evaluate(
				aggregate: fn (string $metric, ?string $field, array $extra): int|float => $this->answer(
					signature: self::signature(metric: $metric, field: $field, extra: $extra),
					key: $key
				)
			);
			$groups[] = ['key' => $key, 'value' => self::rounded(value: $value, decimals: $decimals)];
		}

		return $groups;
	}//end values()

	/**
	 * Run one aggregation grouped, once; the first pass of values().
	 *
	 * @param string               $metric The aggregation.
	 * @param string|null          $field  Its field.
	 * @param array<string, mixed> $extra  Its own condition.
	 *
	 * @return int Always 0: the first pass only collects.
	 *
	 * @throws InvalidArgumentException For DATEDIFF, which has no grouped form.
	 */
	private function collect(string $metric, ?string $field, array $extra): int {
		if ($metric === ReportMetricExpression::DATEDIFF) {
			throw new InvalidArgumentException('DATEDIFF cannot be grouped; leave out groupBy');
		}

		$signature = self::signature(metric: $metric, field: $field, extra: $extra);
		$this->answers[$signature] ??= self::byKey(groups: ($this->run)($metric, $field, $extra));

		return 0;
	}//end collect()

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
	 * The signature of one aggregation.
	 *
	 * @param string               $metric The aggregation.
	 * @param string|null          $field  Its field.
	 * @param array<string, mixed> $extra  Its own condition.
	 *
	 * @return string
	 */
	private static function signature(string $metric, ?string $field, array $extra): string {
		return (string)json_encode([$metric, $field, $extra]);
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
