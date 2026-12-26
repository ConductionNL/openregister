<?php

/**
 * OpenRegister ReportRelationGroups
 *
 * Counts a grouped section per value of a related object's field.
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
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Search\Service\Aggregation\AggregationQuery;

/**
 * A grouped section whose `groupBy` is a relation path, counted over the rows.
 *
 * The related objects are read once per section (ReportRelationPaths). An
 * object without a readable related value counts under `unknown`.
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportRelationGroups {

	/**
	 * The group an object without a readable related value counts under.
	 */
	public const UNKNOWN = 'unknown';

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader     $reader Reads the section's objects with the caller's rights.
	 * @param ReportRelationPaths $paths  Fills the relation path on those objects.
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ReportRelationPaths $paths,
	) {
	}//end __construct()

	/**
	 * Whether a section's `groupBy` is a relation path this class counts.
	 *
	 * @param string $groupBy The field the section groups by.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReportRelationPaths::split() is a pure parse of the name, without state.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public static function groupsBy(string $groupBy): bool {
		return ReportRelationPaths::split(field: $groupBy) !== null;
	}//end groupsBy()

	/**
	 * The count per value of the section's relation path, as `[{key, value}]`, keys sorted, `unknown` last.
	 *
	 * @param ReportSectionSource  $source  Where the section counts.
	 * @param array<string, mixed> $section The section; its `groupBy` is a relation path.
	 * @param array<string, mixed> $filter  The source filter, narrowed to the period.
	 *
	 * @return list<array{key: string, value: int}>
	 *
	 * @throws InvalidArgumentException When the section asks for another metric than a count.
	 * @throws \OCA\OpenRegister\Exception\NotAuthorizedException When the caller may not read the source schema or relation.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groups(ReportSectionSource $source, array $section, array $filter): array {
		$metric = (string)($section['metric'] ?? AggregationQuery::METRIC_COUNT);
		if ($metric !== AggregationQuery::METRIC_COUNT) {
			throw new InvalidArgumentException('A section grouped by a relation path counts objects; its metric must be "count"');
		}

		$path = (string)$section['groupBy'];
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$rows = iterator_to_array(
			$this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: $this->paths->sourceFields(fields: [$path])),
			false
		);
		$rows = $this->paths->fill(register: $register, schema: $schema, rows: $rows, fields: [$path]);

		$counts = [];
		foreach ($rows as $row) {
			$key = self::groupKey(value: ($row[$path] ?? null));
			$counts[$key] = (($counts[$key] ?? 0) + 1);
		}

		$unknown = ($counts[self::UNKNOWN] ?? null);
		unset($counts[self::UNKNOWN]);
		ksort($counts, SORT_STRING);
		if ($unknown !== null) {
			$counts[self::UNKNOWN] = $unknown;
		}

		$groups = [];
		foreach ($counts as $key => $count) {
			$groups[] = ['key' => (string)$key, 'value' => $count];
		}

		return $groups;
	}//end groups()

	/**
	 * The group a related value counts under; empty and non-scalar values are `unknown`.
	 *
	 * @param mixed $value The related value.
	 *
	 * @return string
	 */
	private static function groupKey(mixed $value): string {
		if ($value === true) {
			return 'true';
		}

		if ($value === false) {
			return 'false';
		}

		if (is_scalar($value) === false || (string)$value === '') {
			return self::UNKNOWN;
		}

		return (string)$value;
	}//end groupKey()
}//end class
