<?php

/**
 * CalendarEventDeepLinks: the Calendar app link of one event.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\CalendarEvent;

use OCA\OpenRegister\Service\CalendarEvent\CalendarEventDeepLinks;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Covers each way the deep-link resolves or falls back to null.
 */
class CalendarEventDeepLinksTest extends TestCase {

	/**
	 * Links for a session holding `admin`, or nobody.
	 *
	 * @param bool                  $signedIn Whether a user is signed in.
	 * @param string|RuntimeException $base   The Calendar app base, or the route failure.
	 * @param string                $webroot  The webroot.
	 *
	 * @return CalendarEventDeepLinks
	 */
	private function links(bool $signedIn, string|RuntimeException $base, string $webroot = ''): CalendarEventDeepLinks {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($signedIn === true ? $user : null);

		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('getWebroot')->willReturn($webroot);
		if ($base instanceof RuntimeException) {
			$urls->method('linkToRoute')->willThrowException($base);
		} else {
			$urls->method('linkToRoute')->willReturn($base);
		}

		return new CalendarEventDeepLinks($session, $urls);
	}

	public function testBuildsEditLinkWithEncodedDavPath(): void {
		$link = $this->links(true, '/nc/index.php/apps/calendar/', '/nc')->of('personal', 'ev+1.ics');

		$token = rawurlencode(base64_encode('/nc/remote.php/dav/calendars/admin/personal/ev+1.ics'));
		$this->assertSame('/nc/index.php/apps/calendar/edit/' . $token, $link);
	}

	public function testNullWithoutCalendarOrObjectUri(): void {
		$links = $this->links(true, '/index.php/apps/calendar/');

		$this->assertNull($links->of(null, 'ev.ics'));
		$this->assertNull($links->of('', 'ev.ics'));
		$this->assertNull($links->of('personal', null));
		$this->assertNull($links->of('personal', ''));
	}

	public function testNullWithoutUser(): void {
		$this->assertNull($this->links(false, '/index.php/apps/calendar/')->of('personal', 'ev.ics'));
	}

	public function testNullWhenCalendarAppRouteIsEmptyOrMissing(): void {
		$this->assertNull($this->links(true, '')->of('personal', 'ev.ics'));
		$this->assertNull($this->links(true, new RuntimeException('no route'))->of('personal', 'ev.ics'));
	}
}
