<?php

/**
 * ReportExpressionSum — the SUMEXPR of a calculated report metric.
 *
 * The sum, over a section's objects, of a per-object expression such as
 * `distanceKmOneWay * daysPerWeek * MONTHS_IN_PERIOD(startDate, endDate) * 214 / 60`.
 * The aggregation runner cannot compute a value per object, so the objects are
 * read with the caller's rights by `ReportRowReader` and the values summed here,
 * as ReportFieldProduct does for SUMPRODUCT. A field the caller may not read
 * refuses the metric; an object whose value is null adds nothing.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use Generator;

/**
 * Sums a per-object expression over a section's objects with the caller's rights.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportExpressionSum {
	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $rows Reads a section's objects, with the caller's rights, for the expression and the groups.
	 */
	public function __construct(
		private readonly ReportRowReader $rows,
	) {
	}//end __construct()

	/**
	 * The sum of the expression over the section's objects; null when no object has a value.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{filter, args: {expression}, period}`: the period filter, the
	 *                                     parsed ReportObjectExpression and the ReportPeriod (or null).
	 *
	 * @return float|null
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a field.
	 * @throws \InvalidArgumentException When the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function sum(ReportSectionSource $source, array $call): ?float {
		$sum = null;
		foreach ($this->valuesOf(source: $source, call: $call) as $value) {
			$sum = (($sum ?? 0.0) + $value);
		}

		return $sum;
	}//end sum()

	/**
	 * The runner-shaped answer of a SUMEXPR section: `{value}` ungrouped, or `{groups}` by one or two fields.
	 *
	 * One field gives `{key, value}` per group, two give `{keys: {field: key}, value}`, as the
	 * aggregation runner answers. A group's value is the sum of its objects' values, 0 when none has one.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{filter, args: {expression}, period, groupBy: [field...]}`.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the schema or a field.
	 * @throws \InvalidArgumentException When the filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function grouped(ReportSectionSource $source, array $call): array {
		$groupBy = array_values($call['groupBy'] ?? []);
		if ($groupBy === []) {
			return ['value' => ($this->sum(source: $source, call: $call) ?? 0.0)];
		}

		$groups = [];
		foreach ($this->valuesOf(source: $source, call: $call) as $keys => $value) {
			$id = json_encode($keys);
			$groups[$id] ??= ['keys' => $keys, 'value' => 0.0];
			$groups[$id]['value'] += $value;
		}

		return ['groups' => self::shaped(groups: array_values($groups), single: count($groupBy) === 1)];
	}//end grouped()

	/**
	 * Each object's value, keyed by its group keys; an object without a value adds 0 to its group and nothing to a sum.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   The call, with its optional `groupBy`.
	 *
	 * @return Generator<array<string, string|null>, float>
	 */
	private function valuesOf(ReportSectionSource $source, array $call): Generator {
		[$register, $schema] = $this->rows->pair(registerRef: $source->register, schemaRef: $source->schema);
		$expression = $call['args']['expression'];
		$groupBy    = array_values($call['groupBy'] ?? []);
		$fields     = array_values(array_unique(array_merge($expression->fields(), $groupBy)));
		foreach ($this->rows->rows(register: $register, schema: $schema, filter: $call['filter'], fields: $fields) as $row) {
			$value = $expression->valueFor(row: $row, period: ($call['period'] ?? null));
			if ($value !== null || $groupBy !== []) {
				yield self::keysOf(row: $row, groupBy: $groupBy) => (float) $value;
			}
		}
	}//end valuesOf()

	/**
	 * The group keys of one object, by group field.
	 *
	 * @param array<string, mixed> $row     The object.
	 * @param array<int, string>   $groupBy The group fields.
	 *
	 * @return array<string, string|null>
	 */
	private static function keysOf(array $row, array $groupBy): array {
		$keys = [];
		foreach ($groupBy as $field) {
			$keys[$field] = self::keyText(value: ReportRowFields::valueOf(row: $row, field: $field));
		}

		return $keys;
	}//end keysOf()

	/**
	 * A group key as text; null for an empty value. A list or object is its JSON.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function keyText(mixed $value): ?string {
		if (is_array($value) === true || is_bool($value) === true) {
			return (string) json_encode($value);
		}

		return self::scalarText(value: $value);
	}//end keyText()

	/**
	 * A scalar group key as text; null for an empty string or a value that is not scalar.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	private static function scalarText(mixed $value): ?string {
		if (is_scalar($value) === false || $value === '') {
			return null;
		}

		return (string) $value;
	}//end scalarText()

	/**
	 * The groups as the runner shapes them: `{key, value}` for one field, `{keys, value}` for more.
	 *
	 * @param array<int, array{keys: array<string, string|null>, value: float}> $groups The groups.
	 * @param boolean                                                          $single Whether there is one group field.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function shaped(array $groups, bool $single): array {
		if ($single === false) {
			return $groups;
		}

		return array_map(
			static fn (array $group): array => ['key' => array_values($group['keys'])[0], 'value' => $group['value']],
			$groups
		);
	}//end shaped()
}//end class
