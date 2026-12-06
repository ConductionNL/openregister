<?php

/**
 * TaskVtodoDocumentEditTest
 *
 * Direct tests of {@see \OCA\OpenRegister\Service\TaskVtodoDocument}'s read and
 * edit calls (taskOf, withChanges, withStatus), which the TaskService suites
 * only reach through a mocked CalDAV backend.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\TaskLocation;
use OCA\OpenRegister\Service\TaskVtodoDocument;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;

/**
 * Reading a stored task back, and editing its VTODO in place.
 */
final class TaskVtodoDocumentEditTest extends TestCase {

	/**
	 * A stored linked task.
	 *
	 * @return string The calendar data.
	 */
	private function stored(): string {
		return implode(
			"\r\n",
			[
				'BEGIN:VCALENDAR',
				'VERSION:2.0',
				'PRODID:-//OpenRegister//Tasks//EN',
				'BEGIN:VTODO',
				'UID:ABC',
				'DTSTAMP:20260101T000000Z',
				'SUMMARY:Bel de aanvrager',
				'DESCRIPTION:Over de vergunning',
				'STATUS:NEEDS-ACTION',
				'PRIORITY:5',
				'DUE:20260201T090000Z',
				'X-OPENREGISTER-REGISTER:7',
				'X-OPENREGISTER-SCHEMA:9',
				'X-OPENREGISTER-OBJECT:abc-1',
				'X-OPENREGISTER-DATA:' . base64_encode((string) json_encode(['k' => 'v'])),
				'END:VTODO',
				'END:VCALENDAR',
			]
		) . "\r\n";
	}//end stored()

	/**
	 * A stored task reads back with its location, fields and object link.
	 *
	 * @return void
	 */
	public function testTaskOfReadsTheStoredTask(): void {
		$task = (new TaskVtodoDocument())->taskOf($this->stored(), new TaskLocation(calendarId: 4, uri: 'ABC.ics'));

		$this->assertNotNull($task);
		$this->assertSame('ABC.ics', $task['id']);
		$this->assertSame('ABC', $task['uid']);
		$this->assertSame('4', $task['calendarId']);
		$this->assertSame('Bel de aanvrager', $task['summary']);
		$this->assertSame('needs-action', $task['status']);
		$this->assertSame(5, $task['priority']);
		$this->assertSame('abc-1', $task['objectUuid']);
		$this->assertSame(7, $task['registerId']);
		$this->assertSame(9, $task['schemaId']);
		$this->assertSame(['k' => 'v'], $task['fields']);
	}//end testTaskOfReadsTheStoredTask()

	/**
	 * A calendar object without a VTODO is no task.
	 *
	 * @return void
	 */
	public function testTaskOfAnEventIsNull(): void {
		$event = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:x\r\nBEGIN:VEVENT\r\nUID:E\r\nDTSTAMP:20260101T000000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";

		$this->assertNull((new TaskVtodoDocument())->taskOf($event, new TaskLocation(calendarId: 1, uri: 'E.ics')));
	}//end testTaskOfAnEventIsNull()

	/**
	 * WithChanges sets the given properties, stamps completion and keeps the rest.
	 *
	 * @return void
	 */
	public function testWithChangesAppliesOnlyGivenKeys(): void {
		$changed = (new TaskVtodoDocument())->withChanges(
			$this->stored(),
			['summary' => 'Bel opnieuw', 'status' => 'completed', 'priority' => '1', 'fields' => ['k' => 'w']]
		);
		$vtodo = Reader::read($changed)->VTODO;

		$this->assertSame('Bel opnieuw', (string) $vtodo->SUMMARY);
		$this->assertSame('Over de vergunning', (string) $vtodo->DESCRIPTION, 'not given, kept');
		$this->assertSame('COMPLETED', (string) $vtodo->STATUS);
		$this->assertNotNull($vtodo->COMPLETED, 'completing stamps COMPLETED');
		$this->assertSame('1', (string) $vtodo->PRIORITY);
		$this->assertSame('20260201T090000Z', (string) $vtodo->DUE, 'not given, kept');
		$this->assertSame(['k' => 'w'], json_decode(base64_decode((string) $vtodo->{'X-OPENREGISTER-DATA'}), true));
		$this->assertCount(1, $vtodo->select('X-OPENREGISTER-DATA'), 'the data line is replaced, not added');
		$this->assertNotSame('20260101T000000Z', (string) $vtodo->DTSTAMP, 'every change restamps');
		$this->assertSame('abc-1', (string) $vtodo->{'X-OPENREGISTER-OBJECT'});
	}//end testWithChangesAppliesOnlyGivenKeys()

	/**
	 * An empty due date and empty fields remove those lines; another status sets no completion.
	 *
	 * @return void
	 */
	public function testWithChangesClearsDueAndFields(): void {
		$changed = (new TaskVtodoDocument())->withChanges($this->stored(), ['due' => '', 'fields' => [], 'status' => 'in-process']);
		$vtodo   = Reader::read($changed)->VTODO;

		$this->assertNull($vtodo->DUE);
		$this->assertNull($vtodo->{'X-OPENREGISTER-DATA'});
		$this->assertSame('IN-PROCESS', (string) $vtodo->STATUS);
		$this->assertNull($vtodo->COMPLETED);
	}//end testWithChangesClearsDueAndFields()

	/**
	 * A new due date replaces the old one.
	 *
	 * @return void
	 */
	public function testWithChangesSetsANewDue(): void {
		$changed = (new TaskVtodoDocument())->withChanges($this->stored(), ['due' => '2026-03-04T10:00:00Z']);

		$this->assertStringStartsWith('20260304T100000', (string) Reader::read($changed)->VTODO->DUE);
	}//end testWithChangesSetsANewDue()

	/**
	 * WithStatus replaces the one STATUS line, upper-cased.
	 *
	 * @return void
	 */
	public function testWithStatusReplacesTheStatusLine(): void {
		$changed = (new TaskVtodoDocument())->withStatus($this->stored(), 'cancelled');
		$vtodo   = Reader::read($changed)->VTODO;

		$this->assertCount(1, $vtodo->select('STATUS'));
		$this->assertSame('CANCELLED', (string) $vtodo->STATUS);
		$this->assertSame('Bel de aanvrager', (string) $vtodo->SUMMARY);
	}//end testWithStatusReplacesTheStatusLine()

	/**
	 * Both edits refuse a calendar object that holds no VTODO.
	 *
	 * @return void
	 */
	public function testEditsRefuseANonTask(): void {
		$event    = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:x\r\nBEGIN:VEVENT\r\nUID:E\r\nDTSTAMP:20260101T000000Z\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
		$document = new TaskVtodoDocument();

		foreach (['withChanges' => static fn () => $document->withChanges($event, ['summary' => 'x']), 'withStatus' => static fn () => $document->withStatus($event, 'completed')] as $call => $edit) {
			try {
				$edit();
				$this->fail($call . ' must refuse an event.');
			} catch (Exception $exception) {
				$this->assertSame('Calendar object is not a VTODO', $exception->getMessage(), $call);
			}
		}
	}//end testEditsRefuseANonTask()
}//end class
