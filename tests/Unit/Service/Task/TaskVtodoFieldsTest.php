<?php

/**
 * TaskVtodoFields: the engine fields read from a stored VTODO, and nothing from data that holds none.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskVtodoFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Task\TaskVtodoFields::class)]
final class TaskVtodoFieldsTest extends TestCase {

	/**
	 * A VCALENDAR wrapping one VTODO with the given lines.
	 *
	 * @param string $lines The VTODO's property lines
	 *
	 * @return string
	 */
	private function calendar(string $lines): string {
		return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\nBEGIN:VTODO\r\nUID:t-1\r\n" . $lines . "END:VTODO\r\nEND:VCALENDAR\r\n";
	}//end calendar()

	/**
	 * Every field comes from its own property, the status trimmed and upper-cased.
	 *
	 * @return void
	 */
	public function testReadsEveryEngineField(): void {
		$data = $this->calendar(
			"X-OPENREGISTER-TASK:task-uuid\r\nSTATUS:needs-action\r\nSUMMARY:Review the file\r\n"
			. "DESCRIPTION:Check the attachments\r\nDUE:20270115T100000Z\r\nPRIORITY:3\r\n"
			. "X-OPENREGISTER-TASK-ASSIGNEE:alice\r\n"
		);

		$fields = (new TaskVtodoFields())->engineFields(calendarData: $data);

		$this->assertSame(
			[
				'task'        => 'task-uuid',
				'status'      => 'NEEDS-ACTION',
				'summary'     => 'Review the file',
				'description' => 'Check the attachments',
				'due'         => (string) (new \DateTimeImmutable('2027-01-15T10:00:00Z'))->getTimestamp(),
				'priority'    => '3',
				'assignee'    => 'alice',
			],
			$fields
		);
	}//end testReadsEveryEngineField()

	/**
	 * A property that is absent reads as an empty string, a missing DUE included.
	 *
	 * @return void
	 */
	public function testAbsentPropertiesAreEmpty(): void {
		$fields = (new TaskVtodoFields())->engineFields(calendarData: $this->calendar("SUMMARY:Only a summary\r\n"));

		$this->assertSame('Only a summary', $fields['summary']);
		$this->assertSame('', $fields['task']);
		$this->assertSame('', $fields['status']);
		$this->assertSame('', $fields['due']);
		$this->assertSame('', $fields['assignee']);
	}//end testAbsentPropertiesAreEmpty()

	/**
	 * A date-only DUE still becomes a timestamp.
	 *
	 * @return void
	 */
	public function testDateOnlyDueIsATimestamp(): void {
		$fields = (new TaskVtodoFields())->engineFields(calendarData: $this->calendar("DUE;VALUE=DATE:20270115\r\n"));

		$this->assertMatchesRegularExpression('/^\d+$/', $fields['due']);
		$this->assertSame('2027-01-15', gmdate('Y-m-d', ((int) $fields['due'] + 43200)));
	}//end testDateOnlyDueIsATimestamp()

	/**
	 * Data that does not parse, is not a calendar, or holds no VTODO gives null.
	 *
	 * @return void
	 */
	public function testNoVtodoGivesNull(): void {
		$reader = new TaskVtodoFields();

		$this->assertNull($reader->engineFields(calendarData: 'not a calendar at all'));
		$this->assertNull($reader->engineFields(calendarData: "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:Alice\r\nEND:VCARD\r\n"));
		$this->assertNull(
			$reader->engineFields(
				calendarData: "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//test//EN\r\n"
					. "BEGIN:VEVENT\r\nUID:e\r\nDTSTART:20270101T000000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n"
			)
		);
	}//end testNoVtodoGivesNull()
}//end class
