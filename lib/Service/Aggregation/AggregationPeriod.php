<?php

/**
 * OpenRegister AggregationPeriod
 *
 * Binds the date range a caller picks into the filter a named aggregation declares.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Aggregation;

use DateTimeImmutable;
use InvalidArgumentException;

/**
 * The `@period.from` and `@period.to` placeholders of a declared filter.
 *
 * A declaration such as `{"orderDate": {"gte": "@period.from", "lt": "@period.to"}}`
 * is bound to the caller's `period[from]` and `period[to]`. A bound is an
 * ISO-8601 date or date-time, checked before it is placed in the filter as a
 * plain value, so it is never spliced into SQL. A declared placeholder with no
 * bound is refused: the filter is never dropped or widened.
 *
 * @spec openspec/changes/aggregation-period-binding/specs/aggregation-api/spec.md
 */
final class AggregationPeriod {

	/**
	 * The bounds a caller can name, with the placeholder each one fills.
	 *
	 * @var array<string, string>
	 */
	private const PLACEHOLDERS = [
		'from' => '@period.from',
		'to'   => '@period.to',
	];

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $bounds The caller's `period` map: `from` and `to`.
	 */
	public function __construct(private readonly array $bounds=[]) {
	}//end __construct()

	/**
	 * The declared filter with each period placeholder replaced by its bound.
	 *
	 * @param array<string, mixed> $filter The declared filter.
	 *
	 * @return array<string, mixed> The filter, unchanged when it declares no placeholder.
	 *
	 * @throws InvalidArgumentException When a declared bound is missing or is not an ISO-8601 date.
	 *
	 * @spec openspec/changes/aggregation-period-binding/specs/aggregation-api/spec.md
	 */
	public function bind(array $filter): array {
		return $this->walk(node: $filter);
	}//end bind()

	/**
	 * Replace the placeholders in a filter node and its children.
	 *
	 * @param array<mixed> $node A filter map or a list of values.
	 *
	 * @return array<mixed> The bound node.
	 */
	private function walk(array $node): array {
		$bound = [];
		foreach ($node as $key => $value) {
			if (is_array($value) === true) {
				$bound[$key] = $this->walk(node: $value);
				continue;
			}

			$bound[$key] = $this->valueOf(value: $value);
		}

		return $bound;
	}//end walk()

	/**
	 * One filter value: its bound when it is a placeholder, otherwise itself.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return mixed The value to filter on.
	 *
	 * @throws InvalidArgumentException When the bound is missing or is not an ISO-8601 date.
	 */
	private function valueOf(mixed $value): mixed {
		$bound = array_search($value, self::PLACEHOLDERS, true);
		if ($bound === false) {
			return $value;
		}

		$given = ($this->bounds[$bound] ?? null);
		if (is_string($given) === false || $given === '') {
			throw new InvalidArgumentException('period.'.$bound.' is required by this aggregation');
		}

		if (self::isIsoDate(value: $given) === false) {
			throw new InvalidArgumentException('period.'.$bound.' must be an ISO-8601 date');
		}

		return $given;
	}//end valueOf()

	/**
	 * Whether a string is an ISO-8601 calendar date or date-time.
	 *
	 * @param string $value The caller's value.
	 *
	 * @return bool
	 */
	private static function isIsoDate(string $value): bool {
		$pattern = '/^(\d{4}-\d{2}-\d{2})(?:[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?)?$/';
		$parts   = [];
		if (preg_match($pattern, $value, $parts) !== 1) {
			return false;
		}

		$day = DateTimeImmutable::createFromFormat('!Y-m-d', $parts[1]);
		return $day !== false && $day->format('Y-m-d') === $parts[1];
	}//end isIsoDate()
}//end class
