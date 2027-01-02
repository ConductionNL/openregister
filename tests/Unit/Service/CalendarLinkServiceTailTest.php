<?php

/**
 * Tail tests for CalendarLinkService: a component set given as a list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/generic-integrations/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Db\CalendarLinkMapper;
use OCA\OpenRegister\Service\CalendarEventService;
use OCA\OpenRegister\Service\CalendarLinkService;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A calendar whose component list names no VEVENT is not offered.
 */
#[CoversClass(\OCA\OpenRegister\Service\CalendarLinkService::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkSessionRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\CalendarVeventReader::class)]
final class CalendarLinkServiceTailTest extends TestCase {

	/**
	 * Of two list-valued component sets only the one naming VEVENT (any case) is available.
	 *
	 * @return void
	 */
	public function testAComponentListWithoutVeventIsNotOffered(): void {
		$dav = $this->createMock(CalDavBackend::class);
		$dav->method('getCalendarsForUser')->willReturn(
			[
				['id' => 1, 'uri' => 'tasks', '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => ['VTODO', 'VJOURNAL']],
				['id' => 2, 'uri' => 'work', '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => ['vtodo', 'vevent']],
			]
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$service = new CalendarLinkService(
			$this->createMock(CalendarLinkMapper::class),
			$this->createMock(CalendarEventService::class),
			$dav,
			new LinkSessionRuntime($session, $this->createMock(LoggerInterface::class))
		);

		$this->assertSame(['work'], array_column($service->getAvailableCalendars(), 'uri'));
	}//end testAComponentListWithoutVeventIsNotOffered()
}//end class
