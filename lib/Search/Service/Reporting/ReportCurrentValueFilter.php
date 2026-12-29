<?php

/**
 * Counts a section's rows only when they meet the current value of a related object.
 *
 * A row whose related object is missing is left out. Both schemas are read with the
 * caller's rights, through the same read guard as the section's own rows.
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

/**
 * Filters a section's rows against the current value of a related object.
 *
 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
 */
class ReportCurrentValueFilter {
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
	 * The section's rows that meet their related object's current value.
	 *
	 * @param ReportSectionSource     $source The section's source.
	 * @param ReportCurrentValueRule $rule   The parsed declaration, with the section and its filter.
	 *
	 * @return list<array<string, mixed>> The rows that count.
	 *
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read either schema or a property.
	 * @throws \InvalidArgumentException When too many objects match.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	public function rows(ReportSectionSource $source, ReportCurrentValueRule $rule): array {
		$related = $this->related(source: $source, rule: $rule);
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$fields = array_merge(array_keys($rule->match), [$rule->field], self::groupField(section: $rule->section()));

		$kept = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $rule->filter(), fields: $fields) as $row) {
			if ($rule->accepts(row: $row, related: $related) === true) {
				$kept[] = $row;
			}
		}

		return $kept;
	}//end rows()

	/**
	 * The group field of a grouped section, so the read guard checks it too; none for a total.
	 *
	 * The groups show that field's values, so the caller must be allowed to read it.
	 *
	 * @param array<string, mixed> $section The section.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private static function groupField(array $section): array {
		$groupBy = (string)($section['groupBy'] ?? '');
		if ((string)($section['type'] ?? 'grouped') === 'total' || $groupBy === '') {
			return [];
		}

		return [$groupBy];
	}//end groupField()

	/**
	 * The related objects' compared value by match key, read once.
	 *
	 * @param ReportSectionSource     $source The section's source.
	 * @param ReportCurrentValueRule $rule   The parsed declaration.
	 *
	 * @return array<string, mixed> The compared value per key.
	 *
	 * @spec openspec/changes/report-current-value-match/specs/rapportage-bi-export/spec.md
	 */
	private function related(ReportSectionSource $source, ReportCurrentValueRule $rule): array {
		[$register, $schema] = $this->reader->pair(registerRef: ($rule->register ?? $source->register), schemaRef: $rule->schema);
		$fields = array_merge(array_values($rule->match), [$rule->relatedField]);

		$values = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: [], fields: $fields) as $row) {
			$value = ReportRowFields::valueOf(row: $row, field: $rule->relatedField);
			if ($value !== null) {
				$values[$rule->relatedKey(row: $row)] = $value;
			}
		}

		return $values;
	}//end related()
}//end class
