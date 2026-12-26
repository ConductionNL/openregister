<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The iCalendar text an example-set appointment is written as: times in UTC,
 * optional end, location and description only when given, the owner as
 * organiser when they have an email address, each attendee with their
 * participation state, and text escaped as RFC 5545 asks.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetEventIcs;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

class ExampleSetEventIcsTest extends TestCase
{
    private function ics(?IUser $owner): ExampleSetEventIcs
    {
        $users = $this->createMock(IUserManager::class);
        $users->method('get')->with('alice')->willReturn($owner);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with(IUserManager::class)->willReturn($users);

        return new ExampleSetEventIcs($container);
    }

    private function owner(string $email): IUser
    {
        $user = $this->createMock(IUser::class);
        $user->method('getEMailAddress')->willReturn($email);
        $user->method('getDisplayName')->willReturn('Alice, Smith');

        return $user;
    }

    private function lines(string $ics): array
    {
        return explode("\r\n", $ics);
    }

    public function testAFullEventIsWrittenInUtcWithOrganiserAndAttendees(): void
    {
        $ics = $this->ics($this->owner('alice@example.nl'))->ics('appt-1', [
            'summary'     => 'Intake; dossier 12',
            'start'       => '2026-03-02T10:00:00+01:00',
            'end'         => '2026-03-02T11:30:00+01:00',
            'location'    => 'Room 4, floor 2',
            'description' => "Bring:\nID",
            'owner'       => 'alice',
            'attendees'   => [
                ['email' => 'bob@example.nl', 'name' => 'Bob', 'status' => 'accepted'],
                ['email' => 'carol@example.nl'],
            ],
        ]);
        $lines = $this->lines($ics);

        self::assertStringEndsWith("END:VEVENT\r\nEND:VCALENDAR\r\n", $ics);
        self::assertSame(
            ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//OpenRegister//Example set//EN', 'BEGIN:VEVENT', 'UID:appt-1'],
            array_slice($lines, 0, 5)
        );
        self::assertMatchesRegularExpression('/^DTSTAMP:\d{8}T\d{6}Z$/', $lines[5]);
        self::assertContains('SUMMARY:Intake\\; dossier 12', $lines);
        self::assertContains('DTSTART:20260302T090000Z', $lines);
        self::assertContains('DTEND:20260302T103000Z', $lines);
        self::assertContains('LOCATION:Room 4\\, floor 2', $lines);
        self::assertContains('DESCRIPTION:Bring:\\nID', $lines);
        self::assertContains('ORGANIZER;CN="Alice\\, Smith":mailto:alice@example.nl', $lines);
        self::assertContains('ATTENDEE;CN="Bob";ROLE=REQ-PARTICIPANT;PARTSTAT=ACCEPTED:mailto:bob@example.nl', $lines);
        self::assertContains(
            'ATTENDEE;CN="carol@example.nl";ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION:mailto:carol@example.nl',
            $lines,
            'an attendee without a name or status is named by their email and still has to answer'
        );
    }

    public function testOptionalLinesAndAnOrganiserWithoutEmailAreLeftOut(): void
    {
        $ics = $this->ics($this->owner(''))->ics('appt-2', [
            'summary'     => 'Call',
            'start'       => '2026-03-02T10:00:00Z',
            'end'         => '',
            'location'    => '   ',
            'description' => null,
            'owner'       => 'alice',
        ]);

        foreach (['DTEND', 'LOCATION', 'DESCRIPTION', 'ORGANIZER', 'ATTENDEE'] as $property) {
            self::assertStringNotContainsString($property, $ics);
        }

        self::assertStringContainsString("DTSTART:20260302T100000Z\r\nEND:VEVENT", $ics);
    }

    public function testAnUnknownOwnerIsNoOrganiser(): void
    {
        $ics = $this->ics(null)->ics('appt-3', ['summary' => 'x', 'start' => '2026-03-02T10:00:00Z', 'owner' => 'alice']);

        self::assertStringNotContainsString('ORGANIZER', $ics);
    }

    public function testTheFieldReaders(): void
    {
        $ics = $this->ics(null);

        self::assertNull($ics->dateOrNull(null));
        self::assertNull($ics->dateOrNull(''));
        self::assertSame('2026-03-02', $ics->dateOrNull('2026-03-02T10:00:00Z')->format('Y-m-d'));
        self::assertNull($ics->textOrNull('  '));
        self::assertNull($ics->textOrNull(5));
        self::assertSame(' a ', $ics->textOrNull(' a '));
        self::assertSame('a\\\\b\\;c\\,d\\ne', $ics->escape("a\\b;c,d\ne"));
    }
}
