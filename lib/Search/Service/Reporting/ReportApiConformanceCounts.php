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
		// The port narrows to the register, so the rows' own register id is not compared again.
		$filters = $run->source->filter;
		unset($filters['register']);

		$rows = $this->filtered(rows: $this->rows->rows(register: $this->register(run: $run)), filters: $filters);

		return match ($run->type()) {
			'total'   => ['groups' => [['key' => (string)($run->section['title'] ?? 'Total'), 'value' => count($rows)]]],
			'entries' => $this->listed(run: $run, rows: $rows),
			default   => ['groups' => $this->grouped(run: $run, rows: $rows)],
		};
	}//end data()

	/**
	 * The register the rows are narrowed to: the template's `register` filter, else the source's register, else none.
	 *
	 * @param ReportSectionRun $run The section and its source.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private function register(ReportSectionRun $run): ?string {
		$filter = ($run->source->filter['register'] ?? null);
		if (is_scalar($filter) === true) {
			return (string)$filter;
		}

		if ($filter !== null) {
			throw new InvalidArgumentException('A conformance source can name one register: the `register` filter MUST be a single id');
		}

		if ($run->source->register !== '') {
			return $run->source->register;
		}

		return null;
	}//end register()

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
		$field  = $this->groupField(run: $run);
		$counts = array_count_values(array_map(static fn (array $row): string => (string)($row[$field] ?? ''), $rows));

		$groups = [];
		foreach ($counts as $key => $value) {
			$groups[] = ['key' => (string)$key, 'value' => $value];
		}

		usort($groups, static fn (array $left, array $right): int => [$right['value'], $left['key']] <=> [$left['value'], $right['key']]);

		return $groups;
	}//end grouped()

	/**
	 * The field a grouped section groups by.
	 *
	 * @param ReportSectionRun $run The section.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the section is not grouped by one of GROUP_FIELDS.
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private function groupField(ReportSectionRun $run): string {
		$field = (string)($run->section['groupBy'] ?? '');
		if ($run->type() !== 'grouped' || in_array(needle: $field, haystack: self::GROUP_FIELDS, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf('A conformance section MUST be total, entries or grouped by one of: %s', implode(', ', self::GROUP_FIELDS))
			);
		}

		return $field;
	}//end groupField()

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

		return array_values(array_filter($rows, fn (array $row): bool => $this->meets(row: $row, filters: $filters)));
	}//end filtered()

	/**
	 * Whether a row meets every filter.
	 *
	 * @param array<string, mixed> $row     The row.
	 * @param array<string, mixed> $filters The filters; a scalar or a list per field.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/nl-gov-conformance-report-template/specs/rapportage-bi-export/spec.md
	 */
	private function meets(array $row, array $filters): bool {
		$columns = ['register' => 'registerId', 'result' => 'result', 'level' => 'level'];
		foreach ($filters as $field => $wanted) {
			$allowed = array_map(static fn (mixed $value): string => (string)$value, (array)$wanted);
			if (in_array(needle: (string)($row[$columns[$field]] ?? ''), haystack: $allowed, strict: true) === false) {
				return false;
			}
		}

		return true;
	}//end meets()
}//end class
