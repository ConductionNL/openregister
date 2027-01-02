<?php

/**
 * ReportKeyedSum — a metric that sums the objects of another schema sharing a key.
 *
 * A grouped section counts one schema (for example a mapping of accounts to
 * programmes) while the amounts live in another (for example ledger lines).
 * The two are joined by a key value, not by a relation: each counted object
 * adds the sum of a number field over the other schema's objects whose key
 * equals its own, optionally times a weight field on the counted object
 * divided by a divisor. The other schema's objects are read once per section,
 * inside the lookup's own filter and with the caller's rights, so an object
 * the caller may not read adds nothing and a property the caller may not read
 * refuses the metric. A counted object whose key matches nothing adds 0.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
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
 * Sums a number field of another schema's objects per counted object, joined on a key, per group.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
 */
class ReportKeyedSum {

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $reader Reads both schemas' objects with the caller's rights.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
	) {
	}//end __construct()

	/**
	 * The keyed, weighted sum per value of `groupBy`, over the counted objects the caller may read.
	 *
	 * `lookup` holds `schema` (and optionally `register`, else the section's), `key` (the field on the
	 * counted object), `foreignKey` (the field on the other schema's object), `field` (the number summed),
	 * and optionally `weight` (a number field on the counted object), `divisor` (default 1) and `filters`.
	 *
	 * @param ReportSectionSource  $source Where the section counts.
	 * @param array<string, mixed> $call   `{filter, groupBy, lookup}`.
	 *
	 * @return array<string, float> The sum by group key; a group whose objects match nothing sums to 0.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read a schema or a property.
	 * @throws InvalidArgumentException When the lookup is incomplete, a filter cannot be read or too many objects match.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public function sumByGroup(ReportSectionSource $source, array $call): array {
		$lookup  = self::lookup(call: $call);
		$totals  = $this->totalsByKey(source: $source, lookup: $lookup);
		$groupBy = (string) $call['groupBy'];
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$fields = array_values(array_unique(array_filter([$lookup['key'], $lookup['weight'] ?? null, $groupBy])));
		$sums   = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $call['filter'] ?? [], fields: $fields) as $row) {
			$group        = (string) ReportRowFields::valueOf(row: $row, field: $groupBy);
			$matched      = ($totals[self::keyOf(row: $row, field: $lookup['key']) ?? ''] ?? 0.0);
			$sums[$group] = (($sums[$group] ?? 0.0) + ($matched * self::weight(row: $row, lookup: $lookup)));
		}

		return $sums;
	}//end sumByGroup()

	/**
	 * The sum of the lookup's number field per key value, over the other schema's objects the caller may read.
	 *
	 * @param ReportSectionSource  $source Where the section counts; its register is the default.
	 * @param array<string, mixed> $lookup The checked lookup.
	 *
	 * @return array<string, float>
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	private function totalsByKey(ReportSectionSource $source, array $lookup): array {
		$registerRef = (string) ($lookup['register'] ?? $source->register);
		[$register, $schema] = $this->reader->pair(registerRef: $registerRef, schemaRef: (string) $lookup['schema']);
		$fields = [$lookup['foreignKey'], $lookup['field']];
		$totals = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: ($lookup['filters'] ?? []), fields: $fields) as $row) {
			$key   = self::keyOf(row: $row, field: $lookup['foreignKey']);
			$value = ReportRowFields::valueOf(row: $row, field: $lookup['field']);
			if ($key !== null && is_numeric($value) === true) {
				$totals[$key] = (($totals[$key] ?? 0.0) + (float) $value);
			}
		}

		return $totals;
	}//end totalsByKey()

	/**
	 * The join key of a row: its field's value as text, or null when the value is missing or empty.
	 *
	 * @param array<string, mixed> $row   The row.
	 * @param string               $field The key field.
	 *
	 * @return string|null The key, or null when the row joins nothing.
	 */
	private static function keyOf(array $row, string $field): ?string {
		$key = ReportRowFields::valueOf(row: $row, field: $field);
		if ($key === null || is_scalar($key) === false || (string) $key === '') {
			return null;
		}

		return (string) $key;
	}//end keyOf()

	/**
	 * The weight of one counted object: its weight field divided by the divisor, or 1 without a weight field.
	 *
	 * A counted object without a numeric weight adds nothing.
	 *
	 * @param array<string, mixed> $row    The counted object.
	 * @param array<string, mixed> $lookup The checked lookup.
	 *
	 * @return float
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function weight(array $row, array $lookup): float {
		if (isset($lookup['weight']) === false) {
			return 1.0;
		}

		$weight = ReportRowFields::valueOf(row: $row, field: (string) $lookup['weight']);
		if (is_numeric($weight) === false) {
			return 0.0;
		}

		return ((float) $weight / (float) ($lookup['divisor'] ?? 1));
	}//end weight()

	/**
	 * The call's lookup, checked: the schema, both key fields and the summed field are named, the divisor is positive.
	 *
	 * @param array<string, mixed> $call The metric call.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When a part is missing or the divisor is not a positive number.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-custom-calculated-metrics
	 */
	public static function lookup(array $call): array {
		$lookup = [];
		if (is_array($call['lookup'] ?? null) === true) {
			$lookup = $call['lookup'];
		}

		$missing = array_diff(['schema', 'key', 'foreignKey', 'field'], array_keys(array_filter($lookup, 'is_string')));
		if ($missing !== []) {
			throw new InvalidArgumentException('A lookup metric needs '.implode(', ', $missing));
		}

		self::assertOptionalFieldNames(lookup: $lookup);
		self::assertPositiveDivisor(lookup: $lookup);

		return $lookup;
	}//end lookup()

	/**
	 * Refuse a lookup whose optional `weight` or `register` is given but is not a string.
	 *
	 * @param array<string, mixed> $lookup The lookup.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When `weight` or `register` is not a string.
	 */
	private static function assertOptionalFieldNames(array $lookup): void {
		foreach (['weight', 'register'] as $optional) {
			if (isset($lookup[$optional]) === true && is_string($lookup[$optional]) === false) {
				throw new InvalidArgumentException('The '.$optional.' of a lookup metric must be a field name');
			}
		}
	}//end assertOptionalFieldNames()

	/**
	 * Refuse a lookup whose divisor is not a positive number.
	 *
	 * @param array<string, mixed> $lookup The lookup.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the divisor is not a positive number.
	 */
	private static function assertPositiveDivisor(array $lookup): void {
		$divisor = ($lookup['divisor'] ?? 1);
		if (is_numeric($divisor) === false || (float) $divisor <= 0.0) {
			throw new InvalidArgumentException('The divisor of a lookup metric must be a positive number');
		}
	}//end assertPositiveDivisor()
}//end class
