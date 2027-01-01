<?php

/**
 * Tests for ReportTaskCounts: a report section over the caller's readable tasks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\TaskSourceReaderInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportPeriod;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionRun;
use OCA\OpenRegister\Search\Service\Reporting\ReportSectionSource;
use OCA\OpenRegister\Search\Service\Reporting\ReportTaskCounts;
use PHPUnit\Framework\TestCase;

/**
 * The tasks section counts only what the (faked) reader returns for the caller.
 */
class ReportTaskCountsTest extends TestCase {

	/**
	 * A faked task store: the caller's readable tasks, or none at all.
	 *
	 * @param bool $available Whether there is a task store.
	 *
	 * @return TaskSourceReaderInterface
	 */
	private function reader(bool $available = true): TaskSourceReaderInterface {
		$reader = $this->createStub(TaskSourceReaderInterface::class);
		$reader->method('isAvailable')->willReturn($available);
		$reader->method('rows')->willReturn([
			['object' => 'c1', 'status' => 'NEEDS-ACTION', 'summary' => 'Advice A', 'due' => '2027-01-10', 'completed' => '', 'created' => '2026-12-01'],
			['object' => 'c1', 'status' => 'COMPLETED', 'summary' => 'Advice B', 'due' => '2027-01-05', 'completed' => '2027-01-04', 'created' => '2026-12-02'],
			['object' => 'c2', 'status' => 'NEEDS-ACTION', 'summary' => 'Advice C', 'due' => '2027-02-10', 'completed' => '', 'created' => '2026-12-03'],
		]);

		return $reader;
	}

	/**
	 * A run of one section over a `tasks` source in January 2027.
	 *
	 * @param array<string, mixed> $section   The section.
	 * @param string               $dateField The source's date window.
	 *
	 * @return ReportSectionRun
	 */
	private function sectionRun(array $section, string $dateField = 'none'): ReportSectionRun {
		$template = ['dataSource' => ['type' => 'tasks', 'register' => 'dossiq', 'schema' => 'consultation'], 'dateField' => $dateField];
		$source   = new ReportSectionSource(template: $template, section: $section);

		return new ReportSectionRun(source: $source, section: $section, period: new ReportPeriod(from: '2027-01-01', to: '2027-01-31'));
	}

	/**
	 * Tasks are rows: a total counts them, a grouped section counts per status.
	 *
	 * @return void
	 */
	public function testTasksAreRowsOfADataSource(): void {
		$counts = new ReportTaskCounts(tasks: $this->reader());

		$total = $counts->data(run: $this->sectionRun(section: ['type' => 'total', 'title' => 'Tasks']));
		$this->assertSame([['key' => 'Tasks', 'value' => 3]], $total['groups']);

		$grouped = $counts->data(run: $this->sectionRun(section: ['type' => 'grouped', 'groupBy' => 'status']));
		$values  = array_column($grouped['groups'], 'value', 'key');
		$this->assertSame(2, $values['NEEDS-ACTION']);
		$this->assertSame(1, $values['COMPLETED']);
	}

	/**
	 * An entries section lists each task as a row in the named columns.
	 *
	 * @return void
	 */
	public function testAnEntriesSectionListsTheTasks(): void {
		$data = (new ReportTaskCounts(tasks: $this->reader()))->data(run: $this->sectionRun(section: ['type' => 'entries', 'columns' => ['object', 'status', 'completed']]));

		$this->assertSame(['object', 'status', 'completed'], $data['table']['columns']);
		$this->assertSame(
			[['c1', 'NEEDS-ACTION', ''], ['c1', 'COMPLETED', '2027-01-04'], ['c2', 'NEEDS-ACTION', '']],
			$data['table']['rows']
		);
	}

	/**
	 * An entries column that is not a task field is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownEntriesColumnIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new ReportTaskCounts(tasks: $this->reader()))->data(run: $this->sectionRun(section: ['type' => 'entries', 'columns' => ['assignee']]));
	}

	/**
	 * The date window keeps only the tasks whose date falls in the period.
	 *
	 * @return void
	 */
	public function testTheDateWindowNarrowsTheTasks(): void {
		$counts = new ReportTaskCounts(tasks: $this->reader());

		$total = $counts->data(run: $this->sectionRun(section: ['type' => 'total', 'title' => 'Due'], dateField: 'due'));

		$this->assertSame(2, $total['groups'][0]['value']);
	}

	/**
	 * Without a task store the section is empty with a reason, not an error.
	 *
	 * @return void
	 */
	public function testNoTaskStoreIsAnEmptyResultWithAReason(): void {
		$data = (new ReportTaskCounts(tasks: $this->reader(available: false)))->data(run: $this->sectionRun(section: ['type' => 'total']));

		$this->assertSame([], $data['groups']);
		$this->assertSame(ReportTaskCounts::NO_TASK_STORE, $data['note']);
	}

	/**
	 * A section grouped by a field a task does not group on is refused.
	 *
	 * @return void
	 */
	public function testAnUnknownGroupFieldIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);

		(new ReportTaskCounts(tasks: $this->reader()))->data(run: $this->sectionRun(section: ['type' => 'grouped', 'groupBy' => 'summary']));
	}
}
