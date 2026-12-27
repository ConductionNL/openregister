<?php

/**
 * OpenRegister AppHost — Metric Source Shape
 *
 * The shape checks a table or object metric source shares: its groupBy
 * fields, filter operators, label maps and zero-label sets.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category ValueObject
 * @package  OCA\OpenRegister\AppHost\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Observability;

/**
 * Validates the parts of a metric source block that several source kinds share.
 *
 * Every check throws an ObservabilityValidationException naming the metric,
 * as MetricDescriptor::fromArray() did before these checks moved here.
 *
 * @psalm-immutable
 *
 * @spec openspec/changes/apphost-observability-engine/tasks.md#task-1.1
 */
final class MetricSourceShape {
	/**
	 * Validate the groupBy, filter, label maps and zero-label sets of a table or object source.
	 *
	 * @param string               $name   Metric name (for messages).
	 * @param array<string, mixed> $source Raw source block.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When any of them is malformed.
	 */
	public static function validate(string $name, array $source): void {
		self::validateGroupBy(name: $name, source: $source);
		self::validateFilter(name: $name, source: $source);
		self::validateLabelMaps(name: $name, source: $source);
		self::validateZeroLabels(name: $name, source: $source);
	}//end validate()

	/**
	 * Validate the optional `zeroLabels` list: label sets a grouped source emits as 0 when it counted none.
	 *
	 * @param string               $name   Metric name (for messages).
	 * @param array<string, mixed> $source Raw source block.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When the list is malformed or the source is not grouped.
	 */
	private static function validateZeroLabels(string $name, array $source): void {
		$error = sprintf('Metric "%s" zeroLabels must be a list of label objects.', $name);
		$sets  = self::optionalArray(value: ($source['zeroLabels'] ?? null), error: $error);
		if ($sets === []) {
			return;
		}

		if (array_is_list($sets) === false) {
			throw new ObservabilityValidationException($error);
		}

		self::requireGroupBy(name: $name, source: $source);
		self::validateLabelSets(name: $name, sets: $sets);
	}//end validateZeroLabels()

	/**
	 * Refuse zero labels on a metric that groups by nothing.
	 *
	 * @param string               $name   The metric name.
	 * @param array<string, mixed> $source The metric source declaration.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When groupBy is missing or empty.
	 */
	private static function requireGroupBy(string $name, array $source): void {
		if (is_array($source['groupBy'] ?? null) === false || $source['groupBy'] === []) {
			throw new ObservabilityValidationException(sprintf('Metric "%s" zeroLabels needs a groupBy.', $name));
		}
	}//end requireGroupBy()

	/**
	 * Check every zero-label set is a non-empty column map.
	 *
	 * @param string           $name The metric name.
	 * @param list<mixed>      $sets The zero-label sets.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When a set is not a non-empty label object.
	 */
	private static function validateLabelSets(string $name, array $sets): void {
		foreach ($sets as $set) {
			if (is_array($set) === false || $set === []) {
				throw new ObservabilityValidationException(sprintf('Metric "%s" zeroLabels must be a list of label objects.', $name));
			}

			self::validateColumnMap(label: sprintf('Metric "%s" zeroLabels', $name), map: $set);
		}
	}//end validateLabelSets()

	/**
	 * Validate the optional `labelMap` and `labelDefaults` column maps of a table or object source.
	 *
	 * @param string               $name   Metric name (for messages).
	 * @param array<string, mixed> $source Raw source block.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When either map is malformed.
	 */
	private static function validateLabelMaps(string $name, array $source): void {
		foreach (['labelMap', 'labelDefaults'] as $key) {
			self::validateColumnMap(label: sprintf('Metric "%s" %s', $name, $key), map: $source[$key] ?? null);
		}
	}//end validateLabelMaps()

	/**
	 * Validate a `groupBy` list of string field/column names.
	 *
	 * @param string               $name   Metric name.
	 * @param array<string, mixed> $source Source block.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When malformed.
	 */
	private static function validateGroupBy(string $name, array $source): void {
		$fields = self::optionalArray(
			value: $source['groupBy'] ?? null,
			error: sprintf('Metric "%s" groupBy must be an array.', $name)
		);
		foreach ($fields as $field) {
			self::validateFieldName(label: sprintf('Metric "%s" groupBy', $name), field: $field);
		}
	}//end validateGroupBy()

	/**
	 * Validate a `filter` map of field => { operator: value } against the
	 * operator allowlist.
	 *
	 * @param string               $name   Metric name.
	 * @param array<string, mixed> $source Source block.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When an operator is not allowlisted.
	 */
	private static function validateFilter(string $name, array $source): void {
		$filter = self::optionalArray(value: $source['filter'] ?? null, error: sprintf('Metric "%s" filter must be an object.', $name));
		foreach ($filter as $field => $ops) {
			self::validateFieldName(label: sprintf('Metric "%s" filter', $name), field: $field);
			if (is_array($ops) === false) {
				throw new ObservabilityValidationException(sprintf('Metric "%s" filter "%s" must map operators to values.', $name, $field));
			}

			self::validateFilterOperators(name: $name, ops: $ops);
		}
	}//end validateFilter()

	/**
	 * Validate that every operator of one filter field is allowlisted.
	 *
	 * @param string              $name Metric name.
	 * @param array<mixed, mixed> $ops  Operator => value map of one filter field.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When an operator is not allowlisted.
	 */
	private static function validateFilterOperators(string $name, array $ops): void {
		foreach (array_keys($ops) as $operator) {
			if (in_array($operator, MetricDescriptor::FILTER_OPERATORS, true) === false) {
				$shown = DescriptorValue::describe(value: $operator);
				$allowed = implode(', ', MetricDescriptor::FILTER_OPERATORS);
				throw new ObservabilityValidationException(
					sprintf('Metric "%s" filter operator "%s" is not allowed (allowed: %s).', $name, $shown, $allowed)
				);
			}
		}
	}//end validateFilterOperators()

	/**
	 * Validate one `groupBy` or `filter` field name: `[a-zA-Z0-9_.]+`.
	 *
	 * @param string $label Message prefix, e.g. `Metric "x" groupBy`.
	 * @param mixed  $field The field name.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When the name is invalid.
	 */
	private static function validateFieldName(string $label, mixed $field): void {
		if (is_string($field) === false || preg_match('/^[a-zA-Z0-9_.]+$/D', $field) !== 1) {
			$shown = DescriptorValue::describe(value: $field);
			throw new ObservabilityValidationException(sprintf('%s field "%s" is invalid.', $label, $shown));
		}
	}//end validateFieldName()

	/**
	 * Validate a column => string map (labelMap / labelDefaults).
	 *
	 * @param string $label Message prefix, e.g. `Metric "x" labelMap`.
	 * @param mixed  $map   The map, or null when absent.
	 *
	 * @return void
	 *
	 * @throws ObservabilityValidationException When malformed.
	 */
	private static function validateColumnMap(string $label, mixed $map): void {
		foreach (self::optionalArray(value: $map, error: sprintf('%s must be an object.', $label)) as $column => $value) {
			if (is_string($column) === false || preg_match('/^[a-zA-Z0-9_]+$/D', $column) !== 1) {
				$shown = DescriptorValue::describe(value: $column);
				throw new ObservabilityValidationException(sprintf('%s column "%s" is invalid.', $label, $shown));
			}

			if (is_scalar($value) === false) {
				throw new ObservabilityValidationException(sprintf('%s value for "%s" must be scalar.', $label, $column));
			}
		}
	}//end validateColumnMap()

	/**
	 * An optional array-valued source key: absent (null) reads as empty.
	 *
	 * @param mixed  $value The key's value, or null when absent.
	 * @param string $error The message to raise when the value is not an array.
	 *
	 * @return array<mixed, mixed> The array, or [] when absent.
	 *
	 * @throws ObservabilityValidationException When present but not an array.
	 */
	private static function optionalArray(mixed $value, string $error): array {
		if ($value === null) {
			return [];
		}

		if (is_array($value) === false) {
			throw new ObservabilityValidationException($error);
		}

		return $value;
	}//end optionalArray()
}//end class
