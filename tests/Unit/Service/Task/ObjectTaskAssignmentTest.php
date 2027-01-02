<?php

/**
 * Unit tests for the iCalendar lines of a standalone task assignment.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit and static call helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\ObjectTaskAssignment;
use OCA\OpenRegister\Service\Task\TaskParty;
use PHPUnit\Framework\TestCase;

/**
 * The lines a new VTODO gets: the assignee always, organizer and attendee only when they are two people with mail.
 */
final class ObjectTaskAssignmentTest extends TestCase {

	/**
	 * A task assigned to its own creator carries the assignee line only.
	 *
	 * @return void
	 */
	public function testSelfAssignedTasksCarryOnlyTheAssigneeLine(): void {
		$alice = new TaskParty('alice', 'Alice', 'alice@example.org');

		$this->assertSame(['X-OPENREGISTER-ASSIGNEE:alice'], (new ObjectTaskAssignment($alice, $alice))->lines());
	}//end testSelfAssignedTasksCarryOnlyTheAssigneeLine()

	/**
	 * Two people with mail get an organizer and an attendee line.
	 *
	 * @return void
	 */
	public function testAnotherAssigneeWithMailGetsOrganizerAndAttendee(): void {
		$lines = (new ObjectTaskAssignment(
			new TaskParty('bob', 'Bob', 'bob@example.org'),
			new TaskParty('alice', 'Alice', 'alice@example.org')
		))->lines();

		$this->assertSame(
			[
				'X-OPENREGISTER-ASSIGNEE:bob',
				'ORGANIZER;CN="Alice":mailto:alice@example.org',
				'ATTENDEE;CN="Bob";PARTSTAT=NEEDS-ACTION:mailto:bob@example.org',
			],
			$lines
		);
	}//end testAnotherAssigneeWithMailGetsOrganizerAndAttendee()

	/**
	 * Without mail on either side only the assignee line is written.
	 *
	 * @return void
	 */
	public function testNoMailMeansNoOrganizerOrAttendee(): void {
		$assignee = new TaskParty('bob', 'Bob', '');
		$organizer = new TaskParty('alice', 'Alice', 'alice@example.org');

		$this->assertSame(['X-OPENREGISTER-ASSIGNEE:bob'], (new ObjectTaskAssignment($assignee, $organizer))->lines());
		$this->assertSame(
			['X-OPENREGISTER-ASSIGNEE:bob'],
			(new ObjectTaskAssignment(new TaskParty('bob', 'Bob', 'bob@example.org'), new TaskParty('alice', 'Alice', '')))->lines()
		);
	}//end testNoMailMeansNoOrganizerOrAttendee()

	/**
	 * Line breaks and quotes cannot start a property of their own.
	 *
	 * @return void
	 */
	public function testLineBreaksAndQuotesCannotInjectProperties(): void {
		$lines = (new ObjectTaskAssignment(
			new TaskParty("bob\r\nATTENDEE:evil", "Bo\"b\r\nX-EVIL:1", "bob@example.org\r\nX-EVIL:2"),
			new TaskParty('alice', "Al\"ice\n", "alice@example.org\n")
		))->lines();

		$this->assertCount(3, $lines);
		foreach ($lines as $line) {
			$this->assertStringNotContainsString("\r", $line);
			$this->assertStringNotContainsString("\n", $line);
		}
		$this->assertSame('X-OPENREGISTER-ASSIGNEE:bobATTENDEE:evil', $lines[0]);
		$this->assertSame('ORGANIZER;CN="Al\'ice ":mailto:alice@example.org', $lines[1]);
		$this->assertSame('ATTENDEE;CN="Bo\'b  X-EVIL:1";PARTSTAT=NEEDS-ACTION:mailto:bob@example.orgX-EVIL:2', $lines[2]);
	}//end testLineBreaksAndQuotesCannotInjectProperties()
}//end class
