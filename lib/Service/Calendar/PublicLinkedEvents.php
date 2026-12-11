<?php

/**
 * PublicLinkedEvents
 *
 * The events linked to an object that are meant for the person the object is
 * about, in their own words: only links that carry a public summary, with that
 * summary, the public location and the start and end. Read from the link table
 * alone, so it needs no logged-in user and never opens anyone's calendar
 * (calendar-link-public-words).
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Calendar
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/changes/calendar-link-public-words/specs/calendar-link-public-words/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Calendar;

use DateTime;
use DateTimeInterface;
use OCA\OpenRegister\Db\CalendarLink;
use OCA\OpenRegister\Db\CalendarLinkMapperInterface;

/**
 * Reads an object's public linked events, without a user.
 *
 * @spec openspec/changes/calendar-link-public-words/specs/calendar-link-public-words/spec.md#requirement-an-objects-public-events-can-be-read-without-a-user
 */
class PublicLinkedEvents {

	/**
	 * Constructor.
	 *
	 * @param CalendarLinkMapperInterface $links The link table.
	 */
	public function __construct(
		private readonly CalendarLinkMapperInterface $links,
	) {
	}//end __construct()

	/**
	 * The object's public events, earliest first.
	 *
	 * Each is `{title, location, start, end}`: `title` is the public summary,
	 * `location` the public location ('' when none), `start` and `end` ISO 8601
	 * in UTC ('' when unknown). A link without a public summary is left out, and
	 * so is one without a start, because a date is what such an event is for.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return array<int, array{title: string, location: string, start: string, end: string}>
	 *
	 * @spec openspec/changes/calendar-link-public-words/specs/calendar-link-public-words/spec.md#requirement-an-objects-public-events-can-be-read-without-a-user
	 */
	public function forObject(string $objectUuid): array {
		if (trim($objectUuid) === '') {
			return [];
		}

		$out = [];
		foreach ($this->links->findByObjectUuid(objectUuid: $objectUuid) as $link) {
			$event = $this->publicEvent(link: $link);
			if ($event !== null) {
				$out[] = $event;
			}
		}

		usort($out, static fn (array $one, array $two): int => strcmp($one['start'], $two['start']));

		return $out;
	}//end forObject()

	/**
	 * One link as a public event, or null when it is not public.
	 *
	 * @param CalendarLink $link The link.
	 *
	 * @return array{title: string, location: string, start: string, end: string}|null
	 */
	private function publicEvent(CalendarLink $link): ?array {
		$title = trim((string) $link->getPublicSummary());
		$start = $link->getDtstart();
		if ($title === '' || $start instanceof DateTime === false) {
			return null;
		}

		return [
			'title'    => $title,
			'location' => trim((string) $link->getPublicLocation()),
			'start'    => $start->format(DateTimeInterface::ATOM),
			'end'      => $this->iso(value: $link->getDtend()),
		];
	}//end publicEvent()

	/**
	 * A date as ISO 8601, or '' when there is none.
	 *
	 * @param mixed $value The date.
	 *
	 * @return string
	 */
	private function iso(mixed $value): string {
		if ($value instanceof DateTime === false) {
			return '';
		}

		return $value->format(DateTimeInterface::ATOM);
	}//end iso()
}//end class
