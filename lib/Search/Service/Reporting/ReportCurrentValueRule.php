<?php

/**
 * A section's `currentValue` declaration, parsed: which related object a row matches and how it is compared.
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
 * The related schema, the key fields, the compared fields and the comparison of one section.
 *
 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
 */
final class ReportCurrentValueRule {
	/**
	 * The comparisons a section may use.
	 */
	public const OPERATORS = ['>=', '='];

	/**
	 * The related schema.
	 *
	 * @var string
	 */
	public readonly string $schema;

	/**
	 * The related object's register, or null for the section's own.
	 *
	 * @var string|null
	 */
	public readonly ?string $register;

	/**
	 * The key fields: the row's field to the related object's field.
	 *
	 * @var array<string, string>
	 */
	public readonly array $match;

	/**
	 * The row's compared field.
	 *
	 * @var string
	 */
	public readonly string $field;

	/**
	 * The related object's compared field.
	 *
	 * @var string
	 */
	public readonly string $relatedField;

	/**
	 * The comparison.
	 *
	 * @var string
	 */
	public readonly string $operator;

	/**
	 * Parse a declaration.
	 *
	 * @param mixed                $declaration The section's `currentValue`.
	 * @param array<string, mixed> $context     The section (`section`) and its source filter (`filter`).
	 *
	 * @throws InvalidArgumentException When a part is missing or the comparison is unknown.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	public function __construct(mixed $declaration, private readonly array $context = []) {
		$parts = self::object(value: $declaration);
		$compare = self::object(value: ($parts['compare'] ?? null));
		self::assertMatch(parts: $parts, compare: $compare);
		self::assertOperator(compare: $compare);

		$this->schema = (string)$parts['schema'];
		$this->register = self::optionalString(value: ($parts['register'] ?? null));
		$this->match = array_map(static fn (mixed $related): string => (string)$related, $parts['match']);
		$this->field = (string)$compare['field'];
		$this->relatedField = (string)$compare['relatedField'];
		$this->operator = (string)($compare['operator'] ?? '>=');
	}//end __construct()

	/**
	 * The section this rule belongs to.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	public function section(): array {
		return ($this->context['section'] ?? []);
	}//end section()

	/**
	 * The section's source filter, narrowed to the period.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	public function filter(): array {
		return ($this->context['filter'] ?? []);
	}//end filter()

	/**
	 * The match key of a section row.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	public function rowKey(array $row): string {
		return self::joined(row: $row, fields: array_keys($this->match));
	}//end rowKey()

	/**
	 * The match key of a related object.
	 *
	 * @param array<string, mixed> $row The related object.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	public function relatedKey(array $row): string {
		return self::joined(row: $row, fields: array_values($this->match));
	}//end relatedKey()

	/**
	 * Whether a row counts: its related object exists and the row's value meets that object's.
	 *
	 * @param array<string, mixed> $row     The section row.
	 * @param array<string, mixed> $related The related objects' compared value by match key.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	public function accepts(array $row, array $related): bool {
		$current = ($related[$this->rowKey(row: $row)] ?? null);
		$value = ReportRowFields::valueOf(row: $row, field: $this->field);
		if ($current === null || $value === null) {
			return false;
		}

		if (is_numeric($value) === true && is_numeric($current) === true) {
			return $this->compared(left: (float)$value, right: (float)$current);
		}

		return $this->compared(left: (string)$value, right: (string)$current);
	}//end accepts()

	/**
	 * Compare two values of the same type.
	 *
	 * @param float|string $left  The row's value.
	 * @param float|string $right The related object's value.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private function compared(float|string $left, float|string $right): bool {
		if ($this->operator === '=') {
			return $left === $right;
		}

		return $left >= $right;
	}//end compared()

	/**
	 * A row's key fields joined.
	 *
	 * @param array<string, mixed> $row    The object.
	 * @param list<string>         $fields The key fields.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private static function joined(array $row, array $fields): string {
		$parts = array_map(static fn (string $field): string => (string)ReportRowFields::valueOf(row: $row, field: $field), $fields);

		return implode("\x1f", $parts);
	}//end joined()

	/**
	 * A string part, or null when it is not a string.
	 *
	 * @param mixed $value The part.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private static function optionalString(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end optionalString()

	/**
	 * A declaration part as an array; anything else is empty.
	 *
	 * @param mixed $value The part.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private static function object(mixed $value): array {
		if (is_array($value) === true) {
			return $value;
		}

		return [];
	}//end object()

	/**
	 * Refuse a declaration without its schema, key fields or compared fields.
	 *
	 * @param array<string, mixed> $parts   The declaration.
	 * @param array<string, mixed> $compare Its `compare` part.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a part is missing.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private static function assertMatch(array $parts, array $compare): void {
		$match = ($parts['match'] ?? null);
		if (is_string($parts['schema'] ?? null) === false || is_array($match) === false || $match === []) {
			throw new InvalidArgumentException('`currentValue` MUST name `schema`, `match` and `compare`');
		}

		self::assertFields(compare: $compare);
	}//end assertMatch()

	/**
	 * Refuse a `compare` part without its two fields.
	 *
	 * @param array<string, mixed> $compare The `compare` part.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When a field is missing.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private static function assertFields(array $compare): void {
		if (is_string($compare['field'] ?? null) === false || is_string($compare['relatedField'] ?? null) === false) {
			throw new InvalidArgumentException('`currentValue.compare` MUST name `field` and `relatedField`');
		}
	}//end assertFields()

	/**
	 * Refuse an unknown comparison.
	 *
	 * @param array<string, mixed> $compare The `compare` part.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the comparison is unknown.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private static function assertOperator(array $compare): void {
		if (in_array(needle: (string)($compare['operator'] ?? '>='), haystack: self::OPERATORS, strict: true) === false) {
			throw new InvalidArgumentException('`currentValue` compares with one of: '.implode(', ', self::OPERATORS));
		}
	}//end assertOperator()
}//end class
