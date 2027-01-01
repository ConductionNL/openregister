<?php

/**
 * ReportTaskCounts: a report section over the Nextcloud tasks linked to register objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\TaskSourceReaderInterface;

/**
 * Counts the caller's readable tasks of a `tasks` data source: a total, or grouped by a task field.
 * The rows come from the task reader, which reads only the caller's own calendars.
 *
 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
 */
final class ReportTaskCounts {

	/**
	 * The fields a task row carries, and the ones a section may group by.
	 */
	public const FIELDS = ['object', 'status', 'summary', 'due', 'completed', 'created'];

	public const GROUP_FIELDS = ['object', 'status'];

	/**
	 * The dates a `tasks` source may window on.
	 */
	public const DATE_FIELDS = ['due', 'completed', 'created'];

	/**
	 * The most tasks one section reads.
	 */
	public const MAX_ENTRIES = 50000;

	/**
	 * The reason an empty section gives when there is no task store.
	 */
	public const NO_TASK_STORE = 'no task store';

	/**
	 * Constructor.
	 *
	 * @param TaskSourceReaderInterface $tasks The task reader.
	 */
	public function __construct(
		private readonly TaskSourceReaderInterface $tasks,
	) {
	}//end __construct()

	/**
	 * The section's data: groups, or an empty result with a reason when there is no task store.
	 *
	 * @param ReportSectionRun $run The section, its source and its period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When the section cannot run over tasks.
	 *
	 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
	 */
	public function data(ReportSectionRun $run): array {
		if ($this->tasks->isAvailable() === false) {
			return ['groups' => [], 'note' => self::NO_TASK_STORE];
		}

		$rows = $this->inPeriod(rows: $this->rows(run: $run), run: $run);
		if ($run->type() === 'total') {
			return ['groups' => [['key' => (string)($run->section['title'] ?? 'Total'), 'value' => count($rows)]]];
		}

		$field  = $this->groupField(run: $run);
		$values = array_map(static fn (array $row): string => (string)($row[$field] ?? ''), $rows);

		return ['groups' => (new ReportRankedGroups())->fromCounts(counts: array_count_values($values))];
	}//end data()

	/**
	 * The rows of the source, refused past the cap.
	 *
	 * @param ReportSectionRun $run The section run.
	 *
	 * @return list<array<string, string>>
	 *
	 * @throws InvalidArgumentException When there are more rows than the cap.
	 */
	private function rows(ReportSectionRun $run): array {
		$rows = $this->tasks->rows(register: $run->source->register, schema: $run->source->schema, limit: (self::MAX_ENTRIES + 1));
		if (count($rows) > self::MAX_ENTRIES) {
			throw new InvalidArgumentException(sprintf('A tasks section reads at most %d tasks; narrow the source.', self::MAX_ENTRIES));
		}

		return $rows;
	}//end rows()

	/**
	 * The rows whose date field falls in the period; all rows when the source has no date window.
	 *
	 * @param list<array<string, string>> $rows The rows.
	 * @param ReportSectionRun            $run  The section run.
	 *
	 * @return list<array<string, string>>
	 *
	 * @throws InvalidArgumentException When the date field is not a task date.
	 */
	private function inPeriod(array $rows, ReportSectionRun $run): array {
		$field = $run->source->dateField;
		if ($field === ReportDateWindow::NONE) {
			return $rows;
		}

		if (in_array(needle: $field, haystack: self::DATE_FIELDS, strict: true) === false) {
			throw new InvalidArgumentException(sprintf('A tasks source windows on one of: %s', implode(', ', self::DATE_FIELDS)));
		}

		$from = $run->period->from;
		$to   = $run->period->to;

		return array_values(
			array_filter(
				$rows,
				static fn (array $row): bool => ($row[$field] ?? '') !== '' && substr($row[$field], 0, 10) >= $from && substr($row[$field], 0, 10) <= $to
			)
		);
	}//end inPeriod()

	/**
	 * The field a grouped section groups by.
	 *
	 * @param ReportSectionRun $run The section run.
	 *
	 * @return string
	 *
	 * @throws InvalidArgumentException When the section is not grouped by a task field.
	 */
	private function groupField(ReportSectionRun $run): string {
		$field = (string)($run->section['groupBy'] ?? '');
		if ($run->type() !== 'grouped' || in_array(needle: $field, haystack: self::GROUP_FIELDS, strict: true) === false) {
			throw new InvalidArgumentException(sprintf('A tasks section MUST be total or grouped by one of: %s', implode(', ', self::GROUP_FIELDS)));
		}

		return $field;
	}//end groupField()
}//end class
