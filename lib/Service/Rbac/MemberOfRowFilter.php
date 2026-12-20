<?php

/**
 * Which of a caller's membership rows count for a `$memberOf` operand: its `where` filters and its validity window.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\OperatorEvaluator;

/**
 * Filters membership rows by the operand's `where` and window.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
final class MemberOfRowFilter {

	/**
	 * Constructor.
	 *
	 * @param OperatorEvaluator $operators Evaluates the operand's `where` filters.
	 */
	public function __construct(
		private readonly OperatorEvaluator $operators,
	) {
	}//end __construct()

	/**
	 * The rows' data that count for the operand: its `where` and its window.
	 *
	 * @param array<int, mixed>    $rows The rows the search returned.
	 * @param array<string, mixed> $spec The normalised operand.
	 *
	 * @return array<int, array<string, mixed>> The counted rows' data.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function countedRows(array $rows, array $spec): array {
		$kept = [];
		foreach ($rows as $row) {
			$data = $row;
			if ($row instanceof ObjectEntity === true) {
				$data = $row->getObject();
			}

			if (is_array($data) === true && $this->rowCounts(data: $data, spec: $spec) === true) {
				$kept[] = $data;
			}
		}

		return $kept;
	}//end countedRows()

	/**
	 * Whether a membership row passes the operand's filters and window.
	 *
	 * @param array<string, mixed> $data The row's data.
	 * @param array                $spec The normalised operand.
	 *
	 * @return bool True when the row counts.
	 */
	private function rowCounts(array $data, array $spec): bool {
		foreach ($spec['where'] as $field => $expected) {
			if ($this->fieldPasses(actual: ($data[$field] ?? null), expected: $expected) === false) {
				return false;
			}
		}

		return $this->inWindow(data: $data, current: $spec['current']);
	}//end rowCounts()

	/**
	 * Whether one field of a membership row passes its `where` filter.
	 *
	 * @param mixed $actual   The row's value, null when absent.
	 * @param mixed $expected The filter: an operator map, or a value to equal.
	 *
	 * @return bool True when the value passes.
	 */
	private function fieldPasses(mixed $actual, mixed $expected): bool {
		if (is_array($expected) === true) {
			return $this->operators->valueMatchesOperator(value: $actual, operators: $expected) !== false;
		}

		return $actual === $expected;
	}//end fieldPasses()

	/**
	 * Whether a membership row is current today, by the operand's validity window.
	 *
	 * @param array<string, mixed>                    $data    The row's data.
	 * @param array{from: string, until: string}|null $current The window's field names, or null for no window.
	 *
	 * @return bool True when there is no window, or today falls inside it.
	 */
	private function inWindow(array $data, ?array $current): bool {
		if ($current === null) {
			return true;
		}

		$today = date('Y-m-d');
		$from  = $this->dayOf(value: ($data[$current['from']] ?? null));
		$until = $this->dayOf(value: ($data[$current['until']] ?? null));

		return self::startedBy(from: $from, today: $today) && self::notEndedBy(until: $until, today: $today);
	}//end inWindow()

	/**
	 * Whether a window's start day is absent or on or before today.
	 *
	 * @param string $from  The start day, '' when there is none.
	 * @param string $today Today, `Y-m-d`.
	 *
	 * @return bool True when the window has started.
	 */
	private static function startedBy(string $from, string $today): bool {
		return $from === '' || $from <= $today;
	}//end startedBy()

	/**
	 * Whether a window's end day is absent or on or after today.
	 *
	 * @param string $until The end day, '' when there is none.
	 * @param string $today Today, `Y-m-d`.
	 *
	 * @return bool True when the window has not ended.
	 */
	private static function notEndedBy(string $until, string $today): bool {
		return $until === '' || $until >= $today;
	}//end notEndedBy()

	/**
	 * The `Y-m-d` day of a stored date, or '' when there is none.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string The day.
	 */
	private function dayOf(mixed $value): string {
		if (is_string($value) === false) {
			return '';
		}

		return substr(trim($value), 0, 10);
	}//end dayOf()
}//end class
