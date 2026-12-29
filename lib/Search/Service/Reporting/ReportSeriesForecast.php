<?php

/**
 * Projects the next periods of a series section.
 *
 * A series section may carry `forecast: {method, periods, window}`. `linear`
 * follows the least-squares line through the counted buckets; `movingAverage`
 * repeats the mean of the last `window` buckets. Each projected bucket is
 * marked `forecast: true`. When the series holds fewer buckets than the
 * method needs, no bucket is added and the section's `forecast` block says why.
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

/**
 * The forecast option of a series section: validation and projection.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
final class ReportSeriesForecast {
	/**
	 * The methods a forecast may name.
	 */
	public const METHODS = ['linear', 'movingAverage'];

	/**
	 * The most periods a forecast may project.
	 */
	public const MAX_PERIODS = 24;

	/**
	 * The window a moving average takes when none is given.
	 */
	public const DEFAULT_WINDOW = 3;

	/**
	 * The smallest value each numeric setting may take.
	 */
	private const MINIMA = ['periods' => 1, 'window' => 2];

	/**
	 * `linear` or `movingAverage`; `none` when the section asks for no forecast.
	 *
	 * @var string
	 */
	public readonly string $method;

	/**
	 * How many periods to project, 1 to MAX_PERIODS; 0 when the section asks for no forecast.
	 *
	 * @var int
	 */
	public readonly int $periods;

	/**
	 * How many recent buckets a moving average reads, 2 to MAX_PERIODS.
	 *
	 * @var int
	 */
	public readonly int $window;

	/**
	 * The section's interval, which the next periods step by.
	 *
	 * @var string
	 */
	public readonly string $gap;

	/**
	 * The forecast a section asks for; a section without `forecast` asks for none.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @throws InvalidArgumentException When the forecast option is malformed.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(array $section) {
		$option = ($section['forecast'] ?? []);
		$this->gap = strtolower((string)($section['interval'] ?? 'month'));
		$this->method = $this->methodOf(section: $section);
		$this->periods = $this->periodsOf(option: $option);
		$this->window = $this->boundedInt(value: ($option['window'] ?? self::DEFAULT_WINDOW), name: 'window');
	}//end __construct()

	/**
	 * A section's data with its forecast applied; unchanged when it asks for none.
	 *
	 * @param array<string, mixed> $data   The section's data, with its `groups`.
	 * @param ReportPeriod         $period The report period, for the labels of the next periods.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function apply(array $data, ReportPeriod $period): array {
		if ($this->periods === 0) {
			return $data;
		}

		$keys = $period->followingLabels(gap: $this->gap, count: $this->periods);

		return array_merge($data, $this->project(groups: (array)($data['groups'] ?? []), keys: $keys));
	}//end apply()

	/**
	 * The series with its projected buckets appended, and the forecast block that describes them.
	 *
	 * @param array<int, array<string, mixed>> $groups The counted buckets, in time order.
	 * @param array<int, string>               $keys   The labels of the next periods, at least `periods` of them.
	 *
	 * @return array{groups: array<int, array<string, mixed>>, forecast: array<string, mixed>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function project(array $groups, array $keys): array {
		$values = array_map(static fn (array $group): float => (float)($group['value'] ?? 0), array_values($groups));
		if (count($values) < $this->needed()) {
			return ['groups' => $groups, 'forecast' => ['method' => $this->method, 'periods' => 0, 'note' => $this->shortNote(history: count($values))]];
		}

		foreach ($this->values(values: $values) as $index => $value) {
			$groups[] = ['key' => (string)($keys[$index] ?? ''), 'value' => $value, 'forecast' => true];
		}

		return ['groups' => $groups, 'forecast' => ['method' => $this->method, 'periods' => $this->periods]];
	}//end project()

	/**
	 * Why a series too short for its method shows no forecast.
	 *
	 * @param int $history How many buckets the series has.
	 *
	 * @return string
	 */
	private function shortNote(int $history): string {
		return sprintf(
			'No forecast: the %s method needs at least %d periods of history, this series has %d.',
			$this->method,
			$this->needed(),
			$history
		);
	}//end shortNote()

	/**
	 * The method a section's forecast names, after checking the option's shape.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the option is not an object on a series section, or names an unknown method.
	 */
	private function methodOf(array $section): string {
		if (array_key_exists('forecast', $section) === false) {
			return 'none';
		}

		if (is_array($section['forecast']) === false || (string)($section['type'] ?? 'grouped') !== 'series') {
			throw new InvalidArgumentException('`forecast` MUST be an object on a series section');
		}

		$method = (string)($section['forecast']['method'] ?? 'linear');
		if (in_array(needle: $method, haystack: self::METHODS, strict: true) === false) {
			throw new InvalidArgumentException(sprintf('`forecast.method` MUST be one of: %s', implode(', ', self::METHODS)));
		}

		return $method;
	}//end methodOf()

	/**
	 * How many buckets of history the method needs.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function needed(): int {
		if ($this->method === 'movingAverage') {
			return $this->window;
		}

		return 2;
	}//end needed()

	/**
	 * The projected values, rounded to two decimals and never below zero.
	 *
	 * @param array<int, float> $values The history, at least `needed()` long.
	 *
	 * @return array<int, float>
	 */
	private function values(array $values): array {
		if ($this->method === 'movingAverage') {
			$mean = ((float)array_sum(array_slice($values, -$this->window)) / (float)$this->window);
			return array_fill(0, $this->periods, round(max(0.0, $mean), 2));
		}

		[$intercept, $slope] = $this->leastSquares(values: $values);
		$count = (float)count($values);
		$projected = [];
		for ($step = 0; $step < $this->periods; $step++) {
			$projected[] = round(max(0.0, $intercept + ($slope * ($count + (float)$step))), 2);
		}

		return $projected;
	}//end values()

	/**
	 * The least-squares line through the values at x = 0, 1, 2, ...
	 *
	 * @param array<int, float> $values At least two values.
	 *
	 * @return array{0: float, 1: float} The intercept and the slope.
	 */
	private function leastSquares(array $values): array {
		$count = (float)count($values);
		$meanX = (($count - 1.0) / 2.0);
		$meanY = ((float)array_sum($values) / $count);
		$covariance = 0.0;
		$variance = 0.0;
		foreach ($values as $x => $y) {
			$offset = ((float)$x - $meanX);
			$covariance += ($offset * ((float)$y - $meanY));
			$variance += ($offset * $offset);
		}

		$slope = ($covariance / $variance);

		return [$meanY - ($slope * $meanX), $slope];
	}//end leastSquares()

	/**
	 * How many periods to project: 0 when the section asks for no forecast.
	 *
	 * @param mixed $option The forecast option.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException When `periods` is missing or out of range.
	 */
	private function periodsOf(mixed $option): int {
		if ($this->method === 'none') {
			return 0;
		}

		return $this->boundedInt(value: ($option['periods'] ?? null), name: 'periods');
	}//end periodsOf()

	/**
	 * A whole number between the setting's minimum and MAX_PERIODS.
	 *
	 * @param mixed  $value The option value.
	 * @param string $name  The option name: `periods` or `window`.
	 *
	 * @return int
	 *
	 * @throws InvalidArgumentException When the value is not a whole number in range.
	 */
	private function boundedInt(mixed $value, string $name): int {
		$min = self::MINIMA[$name];
		if (is_int($value) === false || $value < $min || $value > self::MAX_PERIODS) {
			throw new InvalidArgumentException(sprintf('`forecast.%s` MUST be a whole number from %d to %d', $name, $min, self::MAX_PERIODS));
		}

		return $value;
	}//end boundedInt()
}//end class
