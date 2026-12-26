<?php

/**
 * CalendarEventService: the deep-link edge cases and a failing unlink.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use OCA\DAV\CalDAV\CalDavBackend;
use OCA\OpenRegister\Service\CalendarEventService;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCP\IConfig;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Events read for an object: when no deep link can be built, and when unlinking one fails.
 *
 * @covers \OCA\OpenRegister\Service\CalendarEventService
 * @uses \OCA\OpenRegister\Service\CalendarEvent\CalendarEventDeepLinks
 * @uses \OCA\OpenRegister\Service\CalendarEvent\CalendarEventScan
 * @uses \OCA\OpenRegister\Service\CalendarEvent\CalendarObjectAddress
 * @uses \OCA\OpenRegister\Service\CalendarEvent\UserCalendarSelector
 * @uses \OCA\OpenRegister\Service\CalendarEvent\VeventCodec
 * @uses \OCA\OpenRegister\Service\CalendarScanRun
 * @uses \OCA\OpenRegister\Service\LinkSessionRuntime
 * @uses \OCA\OpenRegister\Service\StoredEvent
 */
class CalendarEventServiceDeepLinkTest extends TestCase {

	private CalDavBackend&MockObject $calDavBackend;

	private IUserSession&MockObject $userSession;

	private LoggerInterface&MockObject $logger;

	private IURLGenerator&MockObject $urlGenerator;

	private IUser&MockObject $user;

	/**
	 * Fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->calDavBackend = $this->createMock(CalDavBackend::class);
		$this->userSession   = $this->createMock(IUserSession::class);
		$this->logger        = $this->createMock(LoggerInterface::class);
		$this->urlGenerator  = $this->createMock(IURLGenerator::class);
		$this->urlGenerator->method('linkToRoute')->willReturn('/index.php/apps/calendar/');
		$this->user = $this->createMock(IUser::class);
		$this->user->method('getUID')->willReturn('admin');
		$this->calDavBackend->method('getCalendarObjects')->willReturn([['uri' => 'event1.ics']]);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @return CalendarEventService The service.
	 */
	private function service(): CalendarEventService {
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnCallback(static fn ($u, $a, $k, $default = '') => $default);

		return new CalendarEventService(
			$this->calDavBackend,
			new LinkSessionRuntime($this->userSession, $this->logger),
			new \OCA\OpenRegister\Service\CalendarEvent\UserCalendarSelector(config: $config, logger: $this->logger),
			new \OCA\OpenRegister\Service\CalendarEvent\CalendarEventDeepLinks($this->userSession, $this->urlGenerator)
		);
	}//end service()

	/**
	 * One calendar, with or without a URI.
	 *
	 * @param string|null $uri The calendar URI.
	 *
	 * @return void
	 */
	private function calendar(?string $uri): void {
		$calendar = ['id' => 1, '{urn:ietf:params:xml:ns:caldav}supported-calendar-component-set' => 'VEVENT'];
		if ($uri !== null) {
			$calendar['uri'] = $uri;
		}

		$this->calDavBackend->method('getCalendarsForUser')->willReturn([$calendar]);
	}//end calendar()

	/**
	 * An iCalendar event linked to the object.
	 *
	 * @param string $objectUuid The object UUID.
	 *
	 * @return string The iCalendar data.
	 */
	private function vevent(string $objectUuid): string {
		return "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nBEGIN:VEVENT\r\nUID:TEST-UID\r\nSUMMARY:Test\r\n"
			."DTSTART:20260325T130000Z\r\nDTEND:20260325T150000Z\r\nX-OPENREGISTER-REGISTER:5\r\n"
			."X-OPENREGISTER-SCHEMA:12\r\nX-OPENREGISTER-OBJECT:{$objectUuid}\r\nEND:VEVENT\r\nEND:VCALENDAR\r\n";
	}//end vevent()

	/**
	 * A calendar with an empty URI gives no deep link, but the event is still listed.
	 *
	 * @return void
	 */
	public function testACalendarWithEmptyUriListsTheEventWithoutUrl(): void {
		$this->userSession->method('getUser')->willReturn($this->user);
		$this->urlGenerator->method('getWebroot')->willReturn('');
		$this->calendar(uri: '');
		$this->calDavBackend->method('getCalendarObject')->willReturn(['calendardata' => $this->vevent('abc-123')]);

		$events = $this->service()->getEventsForObject('abc-123');

		$this->assertCount(1, $events);
		$this->assertSame('event1.ics', $events[0]['id']);
		$this->assertArrayNotHasKey('url', $events[0]);
	}//end testACalendarWithEmptyUriListsTheEventWithoutUrl()

	/**
	 * A session that loses its user after the calendar lookup gives no deep link.
	 *
	 * @return void
	 */
	public function testASessionWithoutUserAtLinkTimeGivesNoUrl(): void {
		$this->userSession->method('getUser')->willReturnOnConsecutiveCalls($this->user, null, null, null);
		$this->urlGenerator->expects($this->never())->method('getWebroot');
		$this->calendar(uri: 'personal');
		$this->calDavBackend->method('getCalendarObject')->willReturn(['calendardata' => $this->vevent('abc-123')]);

		$events = $this->service()->getEventsForObject('abc-123');

		$this->assertCount(1, $events);
		$this->assertArrayNotHasKey('url', $events[0]);
	}//end testASessionWithoutUserAtLinkTimeGivesNoUrl()

	/**
	 * A deep link that throws while it is built drops the event and logs it under its URI.
	 *
	 * @return void
	 */
	public function testAFailingDeepLinkDropsTheEventAndLogs(): void {
		$this->userSession->method('getUser')->willReturn($this->user);
		$this->urlGenerator->method('getWebroot')->willThrowException(new Exception('webroot unknown'));
		$this->calendar(uri: 'personal');
		$this->calDavBackend->method('getCalendarObject')->willReturn(['calendardata' => $this->vevent('abc-123')]);
		$this->logger->expects($this->once())->method('warning')
			->with('Failed to parse calendar event: webroot unknown', ['uri' => 'event1.ics']);

		$this->assertSame([], $this->service()->getEventsForObject('abc-123'));
	}//end testAFailingDeepLinkDropsTheEventAndLogs()

	/**
	 * An event that vanishes between listing and unlinking is logged and skipped.
	 *
	 * @return void
	 */
	public function testAnUnlinkThatFailsIsLoggedAndSkipped(): void {
		$this->userSession->method('getUser')->willReturn($this->user);
		$this->urlGenerator->method('getWebroot')->willReturn('');
		$this->calendar(uri: 'personal');
		$this->calDavBackend->method('getCalendarObject')
			->willReturnOnConsecutiveCalls(['calendardata' => $this->vevent('abc-123')], null);
		$this->calDavBackend->expects($this->never())->method('updateCalendarObject');
		$this->logger->expects($this->once())->method('warning')
			->with('Failed to unlink event event1.ics from object abc-123: Calendar event not found');

		$this->service()->unlinkEventsForObject('abc-123');
	}//end testAnUnlinkThatFailsIsLoggedAndSkipped()
}//end class
