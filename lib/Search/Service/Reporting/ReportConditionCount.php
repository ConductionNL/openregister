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
use OCP\IUserSession;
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
	 * The render date once read, so every section of a report reads the same day.
	 *
	 * @var DateTimeImmutable|null
	 */
	private ?DateTimeImmutable $today = null;

	/**
	 * Constructor.
	 *
	 * @param ReportRowReader $reader Reads the section's objects with the caller's rights.
	 * @param IConfig|null    $config Names the instance time zone `TODAY` is read in; UTC without it.
	 * @param IUserSession|null $userSession The signed-in user `ME` stands for; without it, or without a user, `ME` matches nothing.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function __construct(
		private readonly ReportRowReader $reader,
		private readonly ?IConfig $config = null,
		private readonly ?IUserSession $userSession = null,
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
		if ($this->today === null) {
			$this->today = $this->zonedNow();
		}

		return $this->today;
	}//end today()

	/**
	 * The user id of whoever renders the report; null for a scheduled export.
	 *
	 * @return string|null
	 */
	private function readerId(): ?string {
		return $this->userSession?->getUser()?->getUID();
	}//end readerId()

	/**
	 * Now, in the instance time zone (`default_timezone`, else UTC).
	 *
	 * @return DateTimeImmutable
	 */
	private function zonedNow(): DateTimeImmutable {
		$zone = 'UTC';
		if ($this->config !== null) {
			$zone = $this->config->getSystemValueString('default_timezone', 'UTC');
		}

		try {
			return new DateTimeImmutable('now', new DateTimeZone($zone));
		} catch (Throwable $e) {
			return new DateTimeImmutable('now', new DateTimeZone('UTC'));
		}
	}//end zonedNow()

	/**
	 * The number of objects that meet the condition.
	 *
	 * @param ReportReadScope $scope     Where and when to read; its group field is ignored.
	 * @param ReportCondition $condition The condition.
	 *
	 * @return integer
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function count(ReportReadScope $scope, ReportCondition $condition): int {
		return array_sum($this->groupCounts(scope: $scope->groupedBy(groupBy: null), condition: $condition));
	}//end count()

	/**
	 * The number of objects that meet the condition, per value of the scope's group field.
	 *
	 * @param ReportReadScope $scope     Where and when to read, and the field to group by.
	 * @param ReportCondition $condition The condition.
	 *
	 * @return array<string, int> Counts by group key, in the order the groups were met.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function groupCounts(ReportReadScope $scope, ReportCondition $condition): array {
		$counts = [];
		foreach ($this->groupTotals(scope: $scope, condition: $condition) as $key => $totals) {
			if ($totals['matching'] > 0) {
				$counts[$key] = $totals['matching'];
			}
		}

		return $counts;
	}//end groupCounts()

	/**
	 * Per value of the scope's group field, the readable objects and how many of them meet the condition.
	 *
	 * Both numbers are over the objects the reading user may read, so a share of the one over
	 * the other never counts what the user cannot see.
	 *
	 * @param ReportReadScope $scope     Where and when to read, and the field to group by.
	 * @param ReportCondition $condition The condition.
	 *
	 * @return array<string, array{count: int, matching: int}> Totals by group key, in the order the groups were met.
	 *
	 * @spec openspec/changes/report-conditional-share/specs/rapportage-bi-export/spec.md
	 */
	public function groupTotals(ReportReadScope $scope, ReportCondition $condition): array {
		$condition = $condition->forReader(reader: $this->readerId());
		$condition = $condition->withLinked(linked: $this->linkedIds(scope: $scope, condition: $condition));
		$totals    = [];
		foreach ($this->rowsOf(scope: $scope, fields: $condition->fields()) as $row) {
			$key = self::groupKey(row: $row, groupBy: $scope->groupBy());
			$totals[$key] ??= ['count' => 0, 'matching' => 0];
			$totals[$key]['count']++;
			if ($condition->matches(row: $row, today: $scope->today()) === true) {
				$totals[$key]['matching']++;
			}
		}

		return $totals;
	}//end groupTotals()

	/**
	 * For each `NOT EXISTS` test of the condition, the ids a readable related object points at.
	 *
	 * @param ReportReadScope $scope     Where and when to read.
	 * @param ReportCondition $condition The condition, for the reader.
	 *
	 * @return array<int, array<string, true>>
	 */
	private function linkedIds(ReportReadScope $scope, ReportCondition $condition): array {
		$relations = $condition->absentRelations();
		if ($relations === []) {
			return [];
		}

		[$register] = $this->reader->pair(registerRef: $scope->source->register, schemaRef: $scope->source->schema);
		$context    = new ReportAbsentContext(rows: $this->reader, register: $register, today: $scope->today(), reader: $this->readerId());
		$linked     = [];
		foreach ($relations as $index => $relation) {
			$linked[$index] = $relation->linkedIds(context: $context);
		}

		return $linked;
	}//end linkedIds()

	/**
	 * Per group key, the members of the section's objects that no object of `subtract` matches on the key fields.
	 *
	 * Both sources come through the row reader, so objects the reader may not read are neither counted
	 * nor used to subtract. A condition limits the counted objects, for example to those past a deadline.
	 *
	 * @param ReportReadScope      $scope      The read of `from`, grouped or not.
	 * @param ReportDifference     $difference The sources and key fields.
	 * @param ReportCondition|null $condition  The condition a `from` object must meet, or null.
	 *
	 * @return array<string, int> The missing members per group key; a group with none is left out.
	 *
	 * @spec openspec/changes/report-difference-section/specs/rapportage-bi-export/spec.md
	 */
	public function missingCounts(ReportReadScope $scope, ReportDifference $difference, ?ReportCondition $condition): array {
		$fields = $difference->fromFields();
		if ($condition !== null) {
			$condition = $condition->forReader(reader: $this->readerId());
			$condition = $condition->withLinked(linked: $this->linkedIds(scope: $scope, condition: $condition));
			$fields    = array_merge($fields, $condition->fields());
		}

		$present = $this->subtractedKeys(scope: $scope, difference: $difference);
		$counts  = [];
		foreach ($this->rowsOf(scope: $scope, fields: array_values(array_unique($fields))) as $row) {
			if ($condition !== null && $condition->matches(row: $row, today: $scope->today()) === false) {
				continue;
			}

			$missing = array_filter(
				$difference->memberKeys(row: $row),
				static fn (?string $key): bool => $key === null || isset($present[$key]) === false
			);
			if ($missing !== []) {
				$key = self::groupKey(row: $row, groupBy: $scope->groupBy());
				$counts[$key] = (($counts[$key] ?? 0) + count($missing));
			}
		}

		return $counts;
	}//end missingCounts()

	/**
	 * The keys the readable objects of `subtract` cover, in any period.
	 *
	 * @param ReportReadScope  $scope      The read of `from`, for its register when `subtract` names none.
	 * @param ReportDifference $difference The sources and key fields.
	 *
	 * @return array<string, true> The covered keys.
	 */
	private function subtractedKeys(ReportReadScope $scope, ReportDifference $difference): array {
		$subtract = $difference->subtractSource();
		$register = $subtract['register'];
		if ($register === '') {
			$register = $scope->source->register;
		}

		[$related, $schema] = $this->reader->pair(registerRef: $register, schemaRef: $subtract['schema']);
		$read    = ['filter' => [], 'fields' => $difference->subtractFields()];
		$present = [];
		foreach ($this->readRows(source: new ReportRelationSource(register: $related, schema: $schema), read: $read) as $row) {
			foreach ($difference->subtractKeys(row: $row) as $key) {
				$present[$key] = true;
			}
		}

		return $present;
	}//end subtractedKeys()

	/**
	 * The number of objects per group and per label of a classifier.
	 *
	 * Every object counts under exactly one label, so the counts of a group add up
	 * to its number of objects.
	 *
	 * @param ReportReadScope  $scope      Where and when to read; without a group field one group keyed ''.
	 * @param ReportClassifier $classifier The rules.
	 *
	 * @return array<string, array<string, int>> Counts by group key, then by label.
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function labelCounts(ReportReadScope $scope, ReportClassifier $classifier): array {
		$counts = [];
		if ($scope->groupBy() === null) {
			$counts[''] = [];
		}

		foreach ($this->rowsOf(scope: $scope, fields: $classifier->fields()) as $row) {
			$key = self::groupKey(row: $row, groupBy: $scope->groupBy());
			$label = $classifier->labelOf(row: $row, today: $scope->today());
			$counts[$key][$label] = (($counts[$key][$label] ?? 0) + 1);
		}

		return $counts;
	}//end labelCounts()

	/**
	 * The objects of a `rows` section as a table.
	 *
	 * @param ReportReadScope $scope Where and when to read.
	 * @param ReportRowList   $list  The columns, sort and limit.
	 *
	 * @return array{columns: array<int, string>, rows: array<int, array<int, mixed>>}
	 *
	 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-configurable-report-templates
	 */
	public function rowTable(ReportReadScope $scope, ReportRowList $list): array {
		return $list->table(rows: $this->rowsOf(scope: $scope->groupedBy(groupBy: null), fields: $list->fields()), today: $scope->today());
	}//end rowTable()

	/**
	 * The scope's objects with the given fields, plus its group field.
	 *
	 * @param ReportReadScope    $scope  Where and when to read.
	 * @param array<int, string> $fields The fields to read.
	 *
	 * @return iterable<int, array<string, mixed>>
	 */
	private function rowsOf(ReportReadScope $scope, array $fields): iterable {
		[$register, $schema] = $this->reader->pair(registerRef: $scope->source->register, schemaRef: $scope->source->schema);
		if ($scope->groupBy() !== null) {
			$fields[] = $scope->groupBy();
		}

		$read = ['filter' => $scope->filter(), 'fields' => $fields];

		return $this->readRows(source: new ReportRelationSource(register: $register, schema: $schema), read: $read);
	}//end rowsOf()

	/**
	 * The objects of a source, with any `<relation>.<field>` they are asked for filled in.
	 *
	 * The related objects are read once, with the reader's rights; a relation that is
	 * empty or not readable leaves its fields empty. Without relation paths nothing is
	 * buffered.
	 *
	 * @param ReportRelationSource                               $source The register and schema.
	 * @param array{filter: array<string, mixed>, fields: array<int, string>} $read   The filter and the fields to read.
	 *
	 * @return iterable<int, array<string, mixed>>
	 */
	private function readRows(ReportRelationSource $source, array $read): iterable {
		// Built from the reader alone, so the constructor stays within the parameter limit.
		$paths = new ReportRelationPaths(reader: $this->reader);
		$own = $paths->sourceFields(fields: $read['fields']);
		$rows = $this->reader->rows(register: $source->register, schema: $source->schema, filter: $read['filter'], fields: $own);
		$reading = $source->reading(fields: $read['fields']);
		if ($reading->paths() === []) {
			return $rows;
		}

		return $paths->fill(source: $reading, rows: iterator_to_array($rows, false));
	}//end readRows()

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
