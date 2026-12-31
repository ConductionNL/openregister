<?php

/**
 * Unit tests for CalDavWrapperSearch: which VEVENTs the CalDAV wrapper's search keeps.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Calendar
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Calendar;

use OCA\OpenRegister\Calendar\CalDavWrapperSearch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An empty pattern keeps every event, a UID search the event with that UID,
 * a filename search the event named `<UID>.ics`.
 */
#[CoversClass(\OCA\OpenRegister\Calendar\CalDavWrapperSearch::class)]
class CalDavWrapperSearchTest extends TestCase {

	private const EVENT = ['UID' => ['u-1', []], 'SUMMARY' => ['Bezwaar', []]];

	/**
	 * The search keeps what it was given.
	 *
	 * @return void
	 */
	public function testCarriesPatternAndProperties(): void {
		$search = new CalDavWrapperSearch(pattern: 'u-1', properties: ['UID']);

		$this->assertSame(expected: 'u-1', actual: $search->pattern);
		$this->assertSame(expected: ['UID'], actual: $search->properties);
	}//end testCarriesPatternAndProperties()

	/**
	 * An empty pattern matches every event, also one without a UID.
	 *
	 * @return void
	 */
	public function testEmptyPatternMatchesEveryEvent(): void {
		$search = new CalDavWrapperSearch(pattern: '', properties: ['UID']);

		$this->assertTrue(condition: $search->matches(vevent: self::EVENT));
		$this->assertTrue(condition: $search->matches(vevent: []));
	}//end testEmptyPatternMatchesEveryEvent()

	/**
	 * A UID search matches only the event with that UID, never its filename.
	 *
	 * @return void
	 */
	public function testUidSearchMatchesTheUid(): void {
		$this->assertTrue(condition: (new CalDavWrapperSearch(pattern: 'u-1', properties: ['UID']))->matches(vevent: self::EVENT));
		$this->assertFalse(condition: (new CalDavWrapperSearch(pattern: 'u-2', properties: ['UID']))->matches(vevent: self::EVENT));
		$this->assertFalse(condition: (new CalDavWrapperSearch(pattern: 'u-1.ics', properties: ['UID']))->matches(vevent: self::EVENT));
	}//end testUidSearchMatchesTheUid()

	/**
	 * A filename search matches only `<UID>.ics`, never the bare UID.
	 *
	 * @return void
	 */
	public function testFilenameSearchMatchesUidDotIcs(): void {
		$this->assertTrue(condition: (new CalDavWrapperSearch(pattern: 'u-1.ics', properties: ['X-FILENAME']))->matches(vevent: self::EVENT));
		$this->assertFalse(condition: (new CalDavWrapperSearch(pattern: 'u-1', properties: ['X-FILENAME']))->matches(vevent: self::EVENT));
	}//end testFilenameSearchMatchesUidDotIcs()

	/**
	 * A pattern searched in another property matches nothing here.
	 *
	 * @return void
	 */
	public function testOtherPropertyMatchesNothing(): void {
		$search = new CalDavWrapperSearch(pattern: 'Bezwaar', properties: ['SUMMARY']);

		$this->assertFalse(condition: $search->matches(vevent: self::EVENT));
	}//end testOtherPropertyMatchesNothing()
}//end class
