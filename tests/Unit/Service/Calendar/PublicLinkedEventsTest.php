<?php

/**
 * Unit tests for PublicLinkedEvents.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calendar
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calendar;

use DateTime;
use DateTimeZone;
use OCA\OpenRegister\Db\CalendarLink;
use OCA\OpenRegister\Db\CalendarLinkMapperInterface;
use OCA\OpenRegister\Service\Calendar\PublicLinkedEvents;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An object's public events: only links with public words, earliest first.
 */
#[CoversClass(\OCA\OpenRegister\Service\Calendar\PublicLinkedEvents::class)]
#[UsesClass(\OCA\OpenRegister\Db\CalendarLink::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class PublicLinkedEventsTest extends TestCase {

	/**
	 * A link with the given words and moments.
	 *
	 * @param string|null $title    The public summary.
	 * @param string|null $location The public location.
	 * @param string|null $start    The start, UTC.
	 * @param string|null $end      The end, UTC.
	 *
	 * @return CalendarLink
	 */
	private function link(?string $title, ?string $location, ?string $start, ?string $end=null): CalendarLink {
		$link = new CalendarLink();
		$link->setSummary('Internal words');
		$link->setPublicSummary($title);
		$link->setPublicLocation($location);
		$utc = new DateTimeZone('UTC');
		$link->setDtstart($start === null ? null : new DateTime($start, $utc));
		$link->setDtend($end === null ? null : new DateTime($end, $utc));

		return $link;
	}//end link()

	/**
	 * The reader over the given links.
	 *
	 * @param array<int, CalendarLink> $links The object's links.
	 *
	 * @return PublicLinkedEvents
	 */
	private function reader(array $links): PublicLinkedEvents {
		$mapper = $this->createMock(CalendarLinkMapperInterface::class);
		$mapper->method('findByObjectUuid')->willReturn($links);

		return new PublicLinkedEvents(links: $mapper);
	}//end reader()

	/**
	 * Public links come back in their public words, earliest first; internal ones and undated ones do not.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/calendar-link-public-words/specs/calendar-link-public-words/spec.md#requirement-an-objects-public-events-can-be-read-without-a-user
	 */
	public function testOnlyPublicDatedLinksComeBackEarliestFirst(): void {
		$reader = $this->reader(links: [
			$this->link(title: 'Tweede gesprek', location: null, start: '2026-12-09 10:00:00'),
			$this->link(title: null, location: 'balie 1', start: '2026-12-01 09:00:00'),
			$this->link(title: '  ', location: null, start: '2026-12-01 09:00:00'),
			$this->link(title: 'Zonder datum', location: null, start: null),
			$this->link(title: 'Identiteitscontrole', location: 'Kantoor Utrecht, balie 2', start: '2026-11-30 10:00:00', end: '2026-11-30 10:30:00'),
		]);

		$this->assertSame(
			[
				['title' => 'Identiteitscontrole', 'location' => 'Kantoor Utrecht, balie 2', 'start' => '2026-11-30T10:00:00+00:00', 'end' => '2026-11-30T10:30:00+00:00'],
				['title' => 'Tweede gesprek', 'location' => '', 'start' => '2026-12-09T10:00:00+00:00', 'end' => ''],
			],
			$reader->forObject(objectUuid: 'case-1')
		);
	}//end testOnlyPublicDatedLinksComeBackEarliestFirst()

	/**
	 * A blank object id asks nothing.
	 *
	 * @return void
	 */
	public function testABlankObjectHasNoEvents(): void {
		$mapper = $this->createMock(CalendarLinkMapperInterface::class);
		$mapper->expects($this->never())->method('findByObjectUuid');

		$this->assertSame([], (new PublicLinkedEvents(links: $mapper))->forObject(objectUuid: ' '));
	}//end testABlankObjectHasNoEvents()

	/**
	 * A link written before public words existed has none, and is not a public event.
	 *
	 * The link is built as the old write path built it: internal summary and
	 * location and a start, with no public summary or public location set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/calendar-link-public-words/spec.md#scenario-an-existing-link-stays-internal
	 */
	public function testAnExistingLinkStaysInternal(): void {
		$existing = new CalendarLink();
		$existing->setSummary('Intake met de aanvrager');
		$existing->setLocation('Spreekkamer 3');
		$existing->setDtstart(new DateTime('2026-12-01 09:00:00', new DateTimeZone('UTC')));

		$this->assertNull(actual: $existing->getPublicSummary());
		$this->assertNull(actual: $existing->getPublicLocation());
		$this->assertSame(expected: [], actual: $this->reader(links: [$existing])->forObject(objectUuid: 'case-1'));
	}//end testAnExistingLinkStaysInternal()
}//end class
