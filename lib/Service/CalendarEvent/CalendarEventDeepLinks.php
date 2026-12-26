<?php

/**
 * CalendarEventDeepLinks
 *
 * Builds the webroot-aware Calendar app link to one stored event.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\CalendarEvent
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-webhookeventlistener-must-extract-structured-payloads-from-all-event-types
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\CalendarEvent;

use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;

/**
 * Builds the webroot-aware Calendar app link to one stored event.
 *
 * Moved out of CalendarEventService, which uses it.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\CalendarEvent
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/calendar-integration/spec.md
 */
final class CalendarEventDeepLinks {

	/**
	 * Constructor.
	 *
	 * @param IUserSession  $userSession  The session whose user owns the calendar
	 * @param IURLGenerator $urlGenerator URL generator (webroot-aware deep links)
	 *
	 * @return void
	 */
	public function __construct(
		private readonly IUserSession $userSession,
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * Build a webroot-aware deep-link to a specific calendar event.
	 *
	 * The Calendar app opens a specific event via its `/edit/{objectId}` route
	 * (`calendar.view.index` postfix `direct.edit`), where `objectId` is the
	 * base64 of the object's full DAV path *including* the `/remote.php/dav/`
	 * prefix — i.e. `{webroot}/remote.php/dav/calendars/{userId}/{calendarUri}/{objectUri}`
	 * (this matches the `objectId` the Calendar UI itself generates; the app
	 * does `atob(objectId)` and fetches that DAV href). NC cannot generate the
	 * postfixed route by name (it yields an empty string), so we resolve the
	 * webroot-aware app base via `calendar.view.index` and append the
	 * `edit/{token}` segment ourselves (token URL-encoded so the base64 `/`/`+`
	 * survive as one path segment).
	 *
	 * Returns null (record gets no `url`) when a required part is missing or the
	 * Calendar app / route is unavailable.
	 *
	 * @param string|null $calendarUri The CalDAV calendar URI owning the event.
	 * @param string|null $objectUri The VEVENT object URI (.ics).
	 *
	 * @return string|null The deep-link URL, or null when not resolvable.
	 *
	 * @spec openspec/specs/calendar-integration/spec.md
	 */
	public function buildEventDeepLink(?string $calendarUri, ?string $objectUri): ?string {
		$user = $this->userSession->getUser();
		if ($this->hasDeepLinkPath(calendarUri: $calendarUri, objectUri: $objectUri) === false) {
			return null;
		}

		return $this->deepLinkOf(user: $user, path: $calendarUri . '/' . $objectUri);
	}//end buildEventDeepLink()

	/**
	 * Whether both the calendar URI and the object URI are present.
	 *
	 * @param string|null $calendarUri The CalDAV calendar URI.
	 * @param string|null $objectUri   The VEVENT object URI.
	 *
	 * @return bool
	 */
	private function hasDeepLinkPath(?string $calendarUri, ?string $objectUri): bool {
		return in_array($calendarUri, [null, ''], true) === false && in_array($objectUri, [null, ''], true) === false;
	}//end hasDeepLinkPath()

	/**
	 * The Calendar app deep-link for a user's event path, or null without a user or Calendar app.
	 *
	 * @param IUser|null $user The current user.
	 * @param string     $path `{calendarUri}/{objectUri}`.
	 *
	 * @return string|null
	 */
	private function deepLinkOf(?IUser $user, string $path): ?string {
		if ($user === null) {
			return null;
		}

		$base = $this->calendarAppBase();
		if ($base === null) {
			return null;
		}

		return rtrim($base, '/') . '/edit/' . $this->eventDavToken(userId: $user->getUID(), path: $path);
	}//end deepLinkOf()

	/**
	 * The Calendar app's objectId for an event: its URL-encoded, base64 DAV href.
	 *
	 * The Calendar app decodes objectId to a DAV href and fetches it, so it
	 * must carry the (webroot-aware) `/remote.php/dav/` prefix.
	 *
	 * @param string $userId The calendar owner's user id.
	 * @param string $path   The `{calendarUri}/{objectUri}` path.
	 *
	 * @return string The token.
	 */
	private function eventDavToken(string $userId, string $path): string {
		$davPath = $this->urlGenerator->getWebroot() . '/remote.php/dav/calendars/' . $userId . '/' . $path;

		return rawurlencode(base64_encode($davPath));
	}//end eventDavToken()

	/**
	 * The webroot-aware base URL of the Calendar app, or null when it is unavailable.
	 *
	 * @return string|null The base URL.
	 */
	private function calendarAppBase(): ?string {
		try {
			$base = $this->urlGenerator->linkToRoute('calendar.view.index');
		} catch (\Throwable $e) {
			return null;
		}

		if ($base === '') {
			return null;
		}

		return $base;
	}//end calendarAppBase()
}//end class
