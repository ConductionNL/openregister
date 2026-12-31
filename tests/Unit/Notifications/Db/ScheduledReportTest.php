<?php

/**
 * Unit tests for the ScheduledReport entity: its column types, its decoded
 * fields and its JSON shape.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Db;

use DateTime;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ScheduledReport::class)]
class ScheduledReportTest extends TestCase {

	public function testEveryColumnHasItsType(): void {
		$types = (new ScheduledReport())->getFieldTypes();
		ksort($types);

		$expected = [
			'createdAt' => 'datetime',
			'deliveryFolder' => 'string',
			'deliveryMode' => 'string',
			'enabled' => 'boolean',
			'filters' => 'string',
			'format' => 'string',
			'id' => 'integer',
			'kind' => 'string',
			'lastError' => 'string',
			'lastRunAt' => 'datetime',
			'lastStatus' => 'string',
			'name' => 'string',
			'options' => 'string',
			'owner' => 'string',
			'profileId' => 'integer',
			'recipients' => 'string',
			'registerId' => 'integer',
			'scheduleDayOfMonth' => 'integer',
			'scheduleDayOfWeek' => 'integer',
			'scheduleHour' => 'integer',
			'scheduleType' => 'string',
			'schemaId' => 'integer',
			'updatedAt' => 'datetime',
		];
		ksort($expected);

		$this->assertSame($expected, $types);
	}//end testEveryColumnHasItsType()

	public function testAnEmptyReportSerialisesWithItsDefaults(): void {
		$this->assertSame(
			[
				'id' => null,
				'owner' => null,
				'name' => null,
				'registerId' => null,
				'schemaId' => null,
				'filters' => [],
				'format' => null,
				'profileId' => null,
				'scheduleType' => null,
				'scheduleHour' => null,
				'scheduleDayOfWeek' => null,
				'scheduleDayOfMonth' => null,
				'deliveryFolder' => null,
				'deliveryMode' => 'files',
				'recipients' => [],
				'kind' => 'export',
				'options' => [],
				'enabled' => null,
				'lastRunAt' => null,
				'lastStatus' => null,
				'lastError' => null,
				'createdAt' => null,
				'updatedAt' => null,
			],
			(new ScheduledReport())->jsonSerialize()
		);
	}//end testAnEmptyReportSerialisesWithItsDefaults()

	public function testAFilledReportSerialisesEveryFieldInOrder(): void {
		$report = new ScheduledReport();
		$report->setId(9);
		$report->setOwner('alice');
		$report->setName('Weekly cases');
		$report->setRegisterId(3);
		$report->setSchemaId(7);
		$report->setFilters('{"status":"open"}');
		$report->setFormat('xlsx');
		$report->setProfileId(2);
		$report->setScheduleType('weekly');
		$report->setScheduleHour(8);
		$report->setScheduleDayOfWeek(1);
		$report->setScheduleDayOfMonth(15);
		$report->setDeliveryFolder('/Reports');
		$report->setDeliveryMode('email');
		$report->setRecipients('["a@example.org", 5, "b@example.org"]');
		$report->setKind('connection-health');
		$report->setOptions('{"days":7}');
		$report->setEnabled(false);
		$report->setLastRunAt(new DateTime('2026-12-01T06:00:00+00:00'));
		$report->setLastStatus('failed');
		$report->setLastError('disk full');
		$report->setCreatedAt(new DateTime('2026-11-01T10:00:00+00:00'));
		$report->setUpdatedAt(new DateTime('2026-11-02T11:00:00+00:00'));

		$this->assertSame(
			[
				'id' => 9,
				'owner' => 'alice',
				'name' => 'Weekly cases',
				'registerId' => 3,
				'schemaId' => 7,
				'filters' => ['status' => 'open'],
				'format' => 'xlsx',
				'profileId' => 2,
				'scheduleType' => 'weekly',
				'scheduleHour' => 8,
				'scheduleDayOfWeek' => 1,
				'scheduleDayOfMonth' => 15,
				'deliveryFolder' => '/Reports',
				'deliveryMode' => 'email',
				'recipients' => ['a@example.org', 'b@example.org'],
				'kind' => 'connection-health',
				'options' => ['days' => 7],
				'enabled' => false,
				'lastRunAt' => '2026-12-01T06:00:00+00:00',
				'lastStatus' => 'failed',
				'lastError' => 'disk full',
				'createdAt' => '2026-11-01T10:00:00+00:00',
				'updatedAt' => '2026-11-02T11:00:00+00:00',
			],
			$report->jsonSerialize()
		);
	}//end testAFilledReportSerialisesEveryFieldInOrder()

	public function testJsonThatIsNotAnObjectOrListDecodesToNothing(): void {
		$report = new ScheduledReport();
		$report->setFilters('"text"');
		$report->setRecipients('not json');
		$report->setOptions('');

		$this->assertSame([], $report->getFiltersArray());
		$this->assertSame([], $report->getRecipientsArray());
		$this->assertSame([], $report->getOptionsArray());
	}//end testJsonThatIsNotAnObjectOrListDecodesToNothing()

	public function testAnEmptyKindIsAnExport(): void {
		$report = new ScheduledReport();
		$report->setKind('');

		$this->assertSame(ScheduledReport::KIND_EXPORT, $report->getKindOrDefault());
	}//end testAnEmptyKindIsAnExport()
}//end class
