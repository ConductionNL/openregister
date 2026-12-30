<?php

/**
 * A report section counted or listed over the NL GOV rule results.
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
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ApiConformanceRowsInterface;

/**
 * Answers a total, grouped or entries section whose template's `dataSource.type` is `apiConformance`.
 *
 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
 */
class ReportApiConformanceCounts {
	/**
	 * The fields a grouped section may group by.
	 */
	public const GROUP_FIELDS = ['result', 'level', 'registerId'];

	/**
	 * The filters a template may put on this source.
	 */
	public const FILTER_FIELDS = ['register', 'result', 'level'];

	/**
	 * The columns an entries section may list.
	 */
	public const COLUMNS = ['id', 'title', 'level', 'result', 'findingCount', 'findings', 'deviation', 'ruleset', 'probedAt', 'registerId'];

	/**
	 * Constructor.
	 *
	 * @param ApiConformanceRowsInterface $rows The rule rows of the judged documents.
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	public function __construct(private readonly ApiConformanceRowsInterface $rows) {
	}//end __construct()

	/**
	 * A section's data in the shape every writer reads.
	 *
	 * @param ReportSectionRun $run The section and its source.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the section type, a grouping, a column or a filter is not one this source answers.
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	public function data(ReportSectionRun $run): array {
		$filters  = $run->source->filter;
		$register = null;
		if ($run->source->register !== '') {
			$register = $run->source->register;
		}

		if (isset($filters['register']) === true && is_scalar($filters['register']) === true) {
			$register = (string)$filters['register'];
		}

		// The port narrows to the register, so the rows' own register id is not compared again.
		unset($filters['register']);

		$rows = $this->filtered(rows: $this->rows->rows(register: $register), filters: $filters);
		$type = $run->type();
		if ($type === 'total') {
			return ['groups' => [['key' => (string)($run->section['title'] ?? 'Total'), 'value' => count($rows)]]];
		}

		if ($type === 'entries') {
			return $this->listed(run: $run, rows: $rows);
		}

		return ['groups' => $this->grouped(run: $run, rows: $rows)];
	}//end data()

	/**
	 * The rule rows as a table of the section's columns.
	 *
	 * @param ReportSectionRun           $run  The section.
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private function listed(ReportSectionRun $run, array $rows): array {
		$columns = array_values(array_map(static fn (mixed $column): string => (string)$column, (array)($run->section['columns'] ?? [])));
		$unknown = array_diff($columns, self::COLUMNS);
		if ($columns === [] || $unknown !== []) {
			throw new InvalidArgumentException(sprintf('A conformance entry list MUST name its columns from: %s', implode(', ', self::COLUMNS)));
		}

		$table = [];
		foreach ($rows as $row) {
			$table[] = array_map(static fn (string $column): string => (string)($row[$column] ?? ''), $columns);
		}

		return ['groups' => [], 'table' => ['columns' => $columns, 'rows' => $table]];
	}//end listed()

	/**
	 * The rows counted per value of the grouping field, largest first and then by key.
	 *
	 * @param ReportSectionRun           $run  The section.
	 * @param list<array<string, mixed>> $rows The rows.
	 *
	 * @return list<array{key: string, value: int}>
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private function grouped(ReportSectionRun $run, array $rows): array {
		$field = (string)($run->section['groupBy'] ?? '');
		if ($run->type() !== 'grouped' || in_array(needle: $field, haystack: self::GROUP_FIELDS, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('A conformance section MUST be total, entries or grouped by one of: %s', implode(', ', self::GROUP_FIELDS))
			);
		}

		$counts = [];
		foreach ($rows as $row) {
			$key = (string)($row[$field] ?? '');
			$counts[$key] = (($counts[$key] ?? 0) + 1);
		}

		$groups = [];
		foreach ($counts as $key => $value) {
			$groups[] = ['key' => (string)$key, 'value' => $value];
		}

		usort($groups, static fn (array $left, array $right): int => [$right['value'], $left['key']] <=> [$left['value'], $right['key']]);

		return $groups;
	}//end grouped()

	/**
	 * Keep the rows that meet the section's filters.
	 *
	 * @param list<array<string, mixed>> $rows    The rows.
	 * @param array<string, mixed>       $filters The filters; a scalar or a list per field.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @throws InvalidArgumentException When a filter names a field the rules cannot answer.
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private function filtered(array $rows, array $filters): array {
		$unknown = array_diff(array_map('strval', array_keys($filters)), self::FILTER_FIELDS);
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				sprintf('A conformance source can filter on %s, not on: %s', implode(', ', self::FILTER_FIELDS), implode(', ', $unknown))
			);
		}

		$columns = ['register' => 'registerId', 'result' => 'result', 'level' => 'level'];
		$kept    = [];
		foreach ($rows as $row) {
			$meets = true;
			foreach ($filters as $field => $wanted) {
				$allowed = array_map(static fn (mixed $value): string => (string)$value, (array)$wanted);
				if (in_array(needle: (string)($row[$columns[$field]] ?? ''), haystack: $allowed, strict: true) === false) {
					$meets = false;
				}
			}

			if ($meets === true) {
				$kept[] = $row;
			}
		}

		return $kept;
	}//end filtered()
}//end class
