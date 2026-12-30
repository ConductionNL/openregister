<?php

/**
 * OpenRegister ReportLastItem
 *
 * The `last` option of a `rows` column: a field of the last entry of a list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/report-rows-last-item/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;

/**
 * A column `{field, last, otherwise}` shows the `last` field of the final entry
 * of the list in `field`, for example the latest decision in a decision log.
 * When the list is missing, empty or not a list, or its final entry is not a
 * record, the column shows `otherwise` (empty when the column names none).
 *
 * @spec openspec/changes/report-rows-last-item/specs/rapportage-bi-export/spec.md
 */
final class ReportLastItem {

	/**
	 * Constructor.
	 *
	 * @param string                     $field     The field of the entry to show.
	 * @param int|float|string|bool|null $otherwise The value when there is no entry.
	 */
	private function __construct(
		public readonly string $field,
		public readonly int|float|string|bool|null $otherwise,
	) {
	}//end __construct()

	/**
	 * The option of a column, checked; null when the column has no `last`.
	 *
	 * @param mixed $column The configured column.
	 *
	 * @return self|null
	 *
	 * @throws InvalidArgumentException When `last` is not a field name or `otherwise` is not a single value.
	 *
	 * @spec openspec/changes/report-rows-last-item/specs/rapportage-bi-export/spec.md
	 */
	public static function of(mixed $column): ?self {
		if (is_array($column) === false || array_key_exists('last', $column) === false) {
			return null;
		}

		return new self(field: self::fieldOf(last: $column['last']), otherwise: self::otherwiseOf(otherwise: ($column['otherwise'] ?? null)));
	}//end of()

	/**
	 * The `last` field name, checked.
	 *
	 * @param mixed $last The configured value.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When it is not a non-empty string.
	 */
	private static function fieldOf(mixed $last): string {
		if (is_string($last) === false || $last === '') {
			throw new InvalidArgumentException('`last` of a rows column names a field of the list entries');
		}

		return $last;
	}//end fieldOf()

	/**
	 * The `otherwise` value, checked.
	 *
	 * @param mixed $otherwise The configured value, or null.
	 *
	 * @return int|float|string|bool|null
	 *
	 * @throws InvalidArgumentException When it is not a single value.
	 */
	private static function otherwiseOf(mixed $otherwise): int|float|string|bool|null {
		if ($otherwise !== null && is_scalar($otherwise) === false) {
			throw new InvalidArgumentException('`otherwise` of a rows column is a single value');
		}

		return $otherwise;
	}//end otherwiseOf()

	/**
	 * The value the column shows for a list.
	 *
	 * @param mixed $list The value of the column's list field.
	 *
	 * @return mixed The entry's field, or `otherwise` when there is no entry.
	 *
	 * @spec openspec/changes/report-rows-last-item/specs/rapportage-bi-export/spec.md
	 */
	public function valueOf(mixed $list): mixed {
		if (is_array($list) === false || $list === []) {
			return $this->otherwise;
		}

		$entry = end($list);
		if (is_array($entry) === false) {
			return $this->otherwise;
		}

		return ($entry[$this->field] ?? null);
	}//end valueOf()
}//end class
