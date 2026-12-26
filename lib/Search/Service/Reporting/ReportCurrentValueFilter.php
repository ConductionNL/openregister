<?php

/**
 * Counts a section's rows only when they meet the current value of a related object.
 *
 * A section names `currentValue`: the related schema, the key fields that match a
 * row to its related object, the compared fields and the comparison. A row whose
 * related object is missing is left out. Both schemas are read with the caller's
 * rights, through the same read guard as the section's own rows.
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
 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * Filters a section's rows against the current value of a related object.
 */
class ReportCurrentValueFilter {
	/**
	 * The comparisons a section may use.
	 */
	public const OPERATORS = ['>=', '='];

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
	 * Refuse a malformed `currentValue` declaration.
	 *
	 * @param mixed $declaration The section's `currentValue`.
	 *
	 * @return array{schema: string, register: string|null, match: array<string, string>, compare: array{field: string, relatedField: string, operator: string}}
	 *
	 * @throws InvalidArgumentException When a part is missing or the comparison is unknown.
	 */
	public static function parse(mixed $declaration): array {
		$declaration = is_array($declaration) === true ? $declaration : [];
		$match = ($declaration['match'] ?? null);
		$compare = ($declaration['compare'] ?? null);
		if (is_string($declaration['schema'] ?? null) === false || is_array($match) === false || $match === [] || is_array($compare) === false) {
			throw new InvalidArgumentException('`currentValue` MUST name `schema`, `match` and `compare`');
		}

		$operator = (string)($compare['operator'] ?? '>=');
		if (in_array(needle: $operator, haystack: self::OPERATORS, strict: true) === false) {
			throw new InvalidArgumentException('`currentValue` compares with one of: '.implode(', ', self::OPERATORS));
		}

		if (is_string($compare['field'] ?? null) === false || is_string($compare['relatedField'] ?? null) === false) {
			throw new InvalidArgumentException('`currentValue.compare` MUST name `field` and `relatedField`');
		}

		return [
			'schema' => $declaration['schema'],
			'register' => (is_string($declaration['register'] ?? null) === true) ? $declaration['register'] : null,
			'match' => array_map(static fn (mixed $related): string => (string)$related, $match),
			'compare' => ['field' => $compare['field'], 'relatedField' => $compare['relatedField'], 'operator' => $operator],
		];
	}//end parse()

	/**
	 * The section's rows that meet their related object's current value.
	 *
	 * @param ReportSectionSource  $source The section's source.
	 * @param array<string, mixed> $filter The source filter, narrowed to the period.
	 * @param mixed                $rule   The section's `currentValue`.
	 *
	 * @return list<array<string, mixed>> The rows that count.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read either schema or a property.
	 * @throws InvalidArgumentException When the declaration is malformed or too many objects match.
	 */
	public function rows(ReportSectionSource $source, array $filter, mixed $rule): array {
		$rule = self::parse(declaration: $rule);
		$compare = $rule['compare'];
		$related = $this->related(source: $source, rule: $rule);

		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$fields = array_merge(array_keys($rule['match']), [$compare['field']]);

		$kept = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: $fields) as $row) {
			$current = ($related[self::key(row: $row, fields: array_keys($rule['match']))] ?? null);
			if ($current !== null && self::meets(value: ReportRowFields::valueOf(row: $row, field: $compare['field']), current: $current, operator: $compare['operator']) === true) {
				$kept[] = $row;
			}
		}

		return $kept;
	}//end rows()

	/**
	 * The related objects' compared value by match key, read once.
	 *
	 * @param ReportSectionSource                                                                                                                  $source The section's source.
	 * @param array{schema: string, register: string|null, match: array<string, string>, compare: array{field: string, relatedField: string, operator: string}} $rule   The parsed rule.
	 *
	 * @return array<string, mixed> The compared value per key.
	 */
	private function related(ReportSectionSource $source, array $rule): array {
		[$register, $schema] = $this->reader->pair(registerRef: ($rule['register'] ?? $source->register), schemaRef: $rule['schema']);
		$fields = array_merge(array_values($rule['match']), [$rule['compare']['relatedField']]);

		$values = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: [], fields: $fields) as $row) {
			$value = ReportRowFields::valueOf(row: $row, field: $rule['compare']['relatedField']);
			if ($value !== null) {
				$values[self::key(row: $row, fields: array_values($rule['match']))] = $value;
			}
		}

		return $values;
	}//end related()

	/**
	 * A row's match key: its key fields joined.
	 *
	 * @param array<string, mixed> $row    The object.
	 * @param list<string>         $fields The key fields.
	 *
	 * @return string
	 */
	private static function key(array $row, array $fields): string {
		$parts = [];
		foreach ($fields as $field) {
			$parts[] = (string)ReportRowFields::valueOf(row: $row, field: $field);
		}

		return implode("\x1f", $parts);
	}//end key()

	/**
	 * Whether a row's value meets the related object's current value.
	 *
	 * @param mixed  $value    The row's value.
	 * @param mixed  $current  The related object's value.
	 * @param string $operator The comparison.
	 *
	 * @return boolean
	 */
	private static function meets(mixed $value, mixed $current, string $operator): bool {
		if ($value === null) {
			return false;
		}

		if (is_numeric($value) === true && is_numeric($current) === true) {
			return ($operator === '=') ? ((float)$value === (float)$current) : ((float)$value >= (float)$current);
		}

		return ($operator === '=') ? ((string)$value === (string)$current) : ((string)$value >= (string)$current);
	}//end meets()
}//end class
