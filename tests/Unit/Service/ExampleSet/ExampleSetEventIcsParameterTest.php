<?php

/**
 * ExampleSetEventIcs parameter-value tests
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * The organiser's and attendees' names are quoted parameter values (RFC 5545 section 3.2), not
 * escaped TEXT: no backslash before a comma or a semicolon, and a double quote is left out. The
 * TEXT properties keep their escaping.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-put-appointments-on-its-objects
 */
class ExampleSetEventIcsParameterTest extends TestCase {

	/**
	 * The iCalendar lines of an event owned by an account with this display name.
	 *
	 * @param string               $displayName The owner's display name.
	 * @param array<string, mixed> $fields      Extra appointment fields.
	 *
	 * @return array<int, string>
	 */
	private function lines(string $displayName, array $fields = []): array {
		$owner = $this->createMock(IUser::class);
		$owner->method('getEMailAddress')->willReturn('alice@example.nl');
		$owner->method('getDisplayName')->willReturn($displayName);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->with('alice')->willReturn($owner);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(IUserManager::class)->willReturn($users);

		$data = array_merge(['owner' => 'alice', 'summary' => 'Intake', 'start' => '2026-03-02T09:00:00+01:00'], $fields);

		return explode("\r\n", (new ExampleSetEventIcs($container))->ics('uid-1', $data));
	}//end lines()

	/**
	 * An organiser named with a comma is written without a backslash.
	 *
	 * @return void
	 */
	public function testAnOrganiserWithACommaHasNoBackslash(): void {
		$this->assertContains('ORGANIZER;CN="Alice, Smith":mailto:alice@example.nl', $this->lines('Alice, Smith'));
	}//end testAnOrganiserWithACommaHasNoBackslash()

	/**
	 * Attendee names with a comma or a semicolon stay as written inside the quotes.
	 *
	 * @return void
	 */
	public function testAttendeeNamesWithACommaOrSemicolonStayAsWritten(): void {
		$lines = $this->lines(
			'Alice',
			['attendees' => [['email' => 'bob@example.nl', 'name' => 'Jansen, Bob'], ['email' => 'carol@example.nl', 'name' => 'Carol; team A']]]
		);

		$this->assertContains('ATTENDEE;CN="Jansen, Bob";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:bob@example.nl', $lines);
		$this->assertContains('ATTENDEE;CN="Carol; team A";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:carol@example.nl', $lines);
	}//end testAttendeeNamesWithACommaOrSemicolonStayAsWritten()

	/**
	 * A double quote in a name is left out, for the organiser and for an attendee.
	 *
	 * @return void
	 */
	public function testADoubleQuoteInANameIsLeftOut(): void {
		$lines = $this->lines('Alice "Al" Smith', ['attendees' => [['email' => 'bob@example.nl', 'name' => 'Bob "the builder"']]]);

		$this->assertContains('ORGANIZER;CN="Alice Al Smith":mailto:alice@example.nl', $lines);
		$this->assertContains('ATTENDEE;CN="Bob the builder";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:bob@example.nl', $lines);
	}//end testADoubleQuoteInANameIsLeftOut()

	/**
	 * Summary, location and description keep their TEXT escaping.
	 *
	 * @return void
	 */
	public function testTextPropertiesAreStillEscaped(): void {
		$lines = $this->lines(
			'Alice',
			['summary' => 'Intake, deel 1', 'location' => 'Stadhuis; zaal 2', 'description' => "Pad C:\\map\nRegel 2"]
		);

		$this->assertContains('SUMMARY:Intake\\, deel 1', $lines);
		$this->assertContains('LOCATION:Stadhuis\\; zaal 2', $lines);
		$this->assertContains('DESCRIPTION:Pad C:\\\\map\\nRegel 2', $lines);
	}//end testTextPropertiesAreStillEscaped()

	/**
	 * A parameter value keeps commas, semicolons, backslashes and tabs, and drops quotes and control characters.
	 *
	 * @return void
	 */
	public function testParameterValueDropsOnlyQuotesAndControlCharacters(): void {
		$ics = new ExampleSetEventIcs($this->createMock(ContainerInterface::class));

		$this->assertSame("a,b;c\\d\te", $ics->parameterValue("a,b;c\\d\te"));
		$this->assertSame('ab cd', $ics->parameterValue("a\"b c\nd\r\x00"));
	}//end testParameterValueDropsOnlyQuotesAndControlCharacters()
}//end class
