<?php

/**
 * The rows of the `apiConformance` report data source: one row per NL GOV rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Oas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Oas;

use InvalidArgumentException;

/**
 * Turns a judged API document into the flat rows a report template counts and lists.
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */
final class ApiConformanceRows {
	/**
	 * The filters a template may put on this source.
	 */
	public const FILTERS = ['register', 'result', 'level'];

	/**
	 * One row per rule of a judged document.
	 *
	 * @param array<string, mixed> $report     The judged document, as `NlGovConformanceReport::build` returns it.
	 * @param string|null          $registerId The register the document was judged for, or null for the combined document.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	public static function fromReport(array $report, ?string $registerId=null): array {
		$rows = [];
		foreach (($report['rules'] ?? []) as $rule) {
			$rows[] = [
				'id'           => $rule['id'],
				'title'        => $rule['title'],
				'level'        => $rule['kind'],
				'result'       => $rule['result'],
				'findingCount' => count($rule['findings'] ?? []),
				'registerId'   => $registerId,
			];
		}

		return $rows;
	}//end fromReport()

	/**
	 * Keep the rows that meet the template's filters.
	 *
	 * @param list<array<string, mixed>> $rows    The rows.
	 * @param array<string, mixed>       $filters The template's `filters`; a scalar or a list per field.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When a filter names a field the rules cannot answer.
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	public static function filtered(array $rows, array $filters): array {
		foreach (array_keys($filters) as $field) {
			if (in_array(needle: (string)$field, haystack: self::FILTERS, strict: true) === false) {
				throw new InvalidArgumentException('The apiConformance source cannot filter on `'.$field.'`; it takes: '.implode(', ', self::FILTERS));
			}
		}

		$kept = [];
		foreach ($rows as $row) {
			if (self::meets(row: $row, filters: $filters) === true) {
				$kept[] = $row;
			}
		}

		return $kept;
	}//end filtered()

	/**
	 * Whether a row meets every filter.
	 *
	 * @param array<string, mixed> $row     The row.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private static function meets(array $row, array $filters): bool {
		$fields = ['register' => 'registerId', 'result' => 'result', 'level' => 'level'];
		foreach ($filters as $field => $wanted) {
			$allowed = array_map(static fn (mixed $value): string => (string)$value, (array)$wanted);
			if (in_array(needle: (string)($row[$fields[$field]] ?? ''), haystack: $allowed, strict: true) === false) {
				return false;
			}
		}

		return true;
	}//end meets()
}//end class
