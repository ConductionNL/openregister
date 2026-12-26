<?php

/**
 * Tests for TaskVtodoFields, the VTODO parsing half of the task calendar projection.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskVtodoFields;
use PHPUnit\Framework\TestCase;

/**
 * A VTODO document in, its engine-owned fields out; anything else gives null.
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-projection-is-idempotent-and-does-not-feed-itself
 */
final class TaskVtodoFieldsTest extends TestCase {

	/**
	 * Builds a VCALENDAR document around the given VTODO lines.
	 *
	 * @param string $lines The VTODO's property lines, CRLF-separated.
	 *
	 * @return string The document.
	 */
	private function calendar(string $lines): string {
		return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Test//EN\r\nBEGIN:VTODO\r\nUID:todo-1\r\n"
			.$lines."END:VTODO\r\nEND:VCALENDAR\r\n";
	}//end calendar()

	/**
	 * Every engine-owned field is read; the status is trimmed and upper-cased, DUE becomes a timestamp.
	 *
	 * @return void
	 */
	public function testReadsEveryEngineField(): void {
		$document = $this->calendar(
			lines: "X-OPENREGISTER-TASK:task-uuid-1\r\nSTATUS:needs-action\r\nSUMMARY:Check the permit\r\n"
				."DESCRIPTION:Read the file\r\nDUE:20270115T120000Z\r\nPRIORITY:5\r\nX-OPENREGISTER-TASK-ASSIGNEE:alice\r\n"
		);

		$fields = (new TaskVtodoFields())->engineFields(calendarData: $document);

		self::assertSame(
			expected: [
				'task' => 'task-uuid-1',
				'status' => 'NEEDS-ACTION',
				'summary' => 'Check the permit',
				'description' => 'Read the file',
				'due' => '1800014400',
				'priority' => '5',
				'assignee' => 'alice',
			],
			actual: $fields
		);
	}//end testReadsEveryEngineField()

	/**
	 * Absent properties come back as empty strings, not as missing keys.
	 *
	 * @return void
	 */
	public function testAbsentPropertiesAreEmptyStrings(): void {
		$fields = (new TaskVtodoFields())->engineFields(calendarData: $this->calendar(lines: "SUMMARY:Only a title\r\n"));

		self::assertSame(expected: 'Only a title', actual: $fields['summary']);
		self::assertSame(expected: '', actual: $fields['task']);
		self::assertSame(expected: '', actual: $fields['status']);
		self::assertSame(expected: '', actual: $fields['due']);
		self::assertSame(expected: '', actual: $fields['assignee']);
	}//end testAbsentPropertiesAreEmptyStrings()

	/**
	 * A DUE that is not a date keeps its raw value.
	 *
	 * @return void
	 */
	public function testUnparseableDueKeepsItsRawValue(): void {
		$fields = (new TaskVtodoFields())->engineFields(calendarData: $this->calendar(lines: "DUE:not-a-date\r\n"));

		self::assertSame(expected: 'not-a-date', actual: $fields['due']);
	}//end testUnparseableDueKeepsItsRawValue()

	/**
	 * A calendar without a VTODO, and text that is no calendar at all, give null.
	 *
	 * @return void
	 */
	public function testNoVtodoGivesNull(): void {
		$event = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//Test//EN\r\nBEGIN:VEVENT\r\nUID:e-1\r\n"
			."DTSTART:20270115T120000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
		$fields = new TaskVtodoFields();

		self::assertNull(actual: $fields->engineFields(calendarData: $event));
		self::assertNull(actual: $fields->engineFields(calendarData: 'not a calendar'));
		self::assertNull(actual: $fields->engineFields(calendarData: "BEGIN:VCARD\r\nVERSION:3.0\r\nFN:A\r\nEND:VCARD\r\n"));
	}//end testNoVtodoGivesNull()
}//end class
