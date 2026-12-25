<?php

/**
 * OpenRegister ReportConditionCount
 *
 * Counts the objects of a report section that meet a condition.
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

use DateTimeImmutable;
use DateTimeZone;
use OCP\IConfig;
use Throwable;

/**
 * Counts the objects of a report section that meet a condition.
 *
 * A condition can compare two fields of one object or a field with `TODAY`,
 * which the aggregation query cannot express, so the objects are read through
 * the row reader: it applies the reading user's rights and the row cap, and
 * objects the user may not read are never counted.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
 */
class ReportConditionCount {

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $reader Reads the section's objects with the caller's rights.
	 * @param IConfig|null    $config Names the instance time zone `TODAY` is read in; UTC without it.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ?IConfig $config = null,
	) {
	}//end __construct()

	/**
	 * The render date, in the instance time zone (`default_timezone`, else UTC).
	 *
	 * @return DateTimeImmutable
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function today(): DateTimeImmutable {
		$zone = 'UTC';
		if ($this->config !== null) {
			$zone = $this->config->getSystemValueString('default_timezone', 'UTC');
		}

		try {
			return new DateTimeImmutable('now', new DateTimeZone($zone));
		} catch (Throwable $e) {
			return new DateTimeImmutable('now', new DateTimeZone('UTC'));
		}
	}//end today()

	/**
	 * The number of objects that meet the condition.
	 *
	 * @param ReportSectionSource  $source    The section's data source.
	 * @param array<string, mixed> $filter    The source filter, narrowed to the period.
	 * @param ReportCondition      $condition The condition.
	 * @param DateTimeImmutable    $today     The render date.
	 *
	 * @return integer
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function count(ReportSectionSource $source, array $filter, ReportCondition $condition, DateTimeImmutable $today): int {
		$groups = $this->groupCounts(source: $source, filter: $filter, condition: $condition, groupBy: null, today: $today);

		return array_sum($groups);
	}//end count()

	/**
	 * The number of objects that meet the condition, per value of a field.
	 *
	 * @param ReportSectionSource  $source    The section's data source.
	 * @param array<string, mixed> $filter    The source filter, narrowed to the period.
	 * @param ReportCondition      $condition The condition.
	 * @param string|null          $groupBy   The field to group by, or null for one total.
	 * @param DateTimeImmutable    $today     The render date.
	 *
	 * @return array<string, int> Counts by group key, in the order the groups were met.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groupCounts(
		ReportSectionSource $source,
		array $filter,
		ReportCondition $condition,
		?string $groupBy,
		DateTimeImmutable $today
	): array {
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$fields = $condition->fields();
		if ($groupBy !== null) {
			$fields[] = $groupBy;
		}

		$counts = [];
		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: $fields) as $row) {
			if ($condition->matches(row: $row, today: $today) === false) {
				continue;
			}

			$key = self::groupKey(row: $row, groupBy: $groupBy);
			$counts[$key] = (($counts[$key] ?? 0) + 1);
		}

		return $counts;
	}//end groupCounts()

	/**
	 * The number of objects per group and per label of a classifier.
	 *
	 * Every object counts under exactly one label, so the counts of a group add up
	 * to its number of objects.
	 *
	 * @param ReportSectionSource  $source     The section's data source.
	 * @param array<string, mixed> $filter     The source filter, narrowed to the period.
	 * @param ReportClassifier     $classifier The rules.
	 * @param string|null          $groupBy    The field to group by, or null for one group keyed ''.
	 * @param DateTimeImmutable    $today      The render date.
	 *
	 * @return array<string, array<string, int>> Counts by group key, then by label.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function labelCounts(
		ReportSectionSource $source,
		array $filter,
		ReportClassifier $classifier,
		?string $groupBy,
		DateTimeImmutable $today
	): array {
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);
		$fields = $classifier->fields();
		if ($groupBy !== null) {
			$fields[] = $groupBy;
		}

		$counts = [];
		if ($groupBy === null) {
			$counts[''] = [];
		}

		foreach ($this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: $fields) as $row) {
			$key = self::groupKey(row: $row, groupBy: $groupBy);
			$label = $classifier->labelOf(row: $row, today: $today);
			$counts[$key][$label] = (($counts[$key][$label] ?? 0) + 1);
		}

		return $counts;
	}//end labelCounts()

	/**
	 * The objects of a `rows` section as a table.
	 *
	 * @param ReportSectionSource  $source The section's data source.
	 * @param array<string, mixed> $filter The source filter, narrowed to the period.
	 * @param ReportRowList        $list   The columns, sort and limit.
	 * @param DateTimeImmutable    $today  The render date.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function rowTable(ReportSectionSource $source, array $filter, ReportRowList $list, DateTimeImmutable $today): array {
		[$register, $schema] = $this->reader->pair(registerRef: $source->register, schemaRef: $source->schema);

		return $list->table(
			rows: $this->reader->rows(register: $register, schema: $schema, filter: $filter, fields: $list->fields()),
			today: $today
		);
	}//end rowTable()

	/**
	 * The group key of one object: its value of the group field, or empty text.
	 *
	 * @param array<string, mixed> $row     The object.
	 * @param string|null          $groupBy The field to group by.
	 *
	 * @return string
	 */
	private static function groupKey(array $row, ?string $groupBy): string {
		if ($groupBy === null) {
			return '';
		}

		$value = ReportRowFields::valueOf(row: $row, field: $groupBy);
		if (is_scalar($value) === false) {
			return '';
		}

		return (string) $value;
	}//end groupKey()
}//end class
