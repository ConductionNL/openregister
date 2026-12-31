<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\TimeTracker
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the time-tracker entry cache (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TimeTracker;

use DateTime;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Service\TimeTracker\TimeTrackerEntryInfo;
use PHPUnit\Framework\TestCase;

/**
 * Reading a Timetracker row and refreshing the cached copy on a link.
 */
class TimeTrackerEntryInfoTest extends TestCase {

	/**
	 * A link caching an entry.
	 *
	 * @return TimeTrackerLink The link.
	 */
	private static function cachedLink(): TimeTrackerLink {
		$link = new TimeTrackerLink();
		$link->setName('Intake');
		$link->setDuration(3600);
		$link->setBillable(true);
		$link->setStartedAt(new DateTime('2026-03-01 09:00:00'));
		$link->resetUpdatedFields();

		return $link;
	}//end cachedLink()

	/**
	 * Nothing changes, and nothing is reported, when the entry says what the link holds.
	 *
	 * @return void
	 */
	public function testAnUnchangedEntryChangesNothing(): void {
		$link = self::cachedLink();
		$info = ['name' => 'Intake', 'duration' => '3600', 'billable' => 1, 'startedAt' => new DateTime('2026-03-01 09:00:00')];

		$this->assertFalse(condition: (new TimeTrackerEntryInfo())->applyTo(link: $link, info: $info));
		$this->assertSame(expected: [], actual: $link->getUpdatedFields());
	}//end testAnUnchangedEntryChangesNothing()

	/**
	 * Every field that differs is written and reported.
	 *
	 * @return void
	 */
	public function testEveryChangedFieldIsWritten(): void {
		$link = self::cachedLink();
		$info = ['name' => 'Intake call', 'duration' => 1800, 'billable' => false, 'startedAt' => new DateTime('2026-03-02 10:00:00')];

		$this->assertTrue(condition: (new TimeTrackerEntryInfo())->applyTo(link: $link, info: $info));
		$this->assertSame(expected: 'Intake call', actual: $link->getName());
		$this->assertSame(expected: 1800, actual: $link->getDuration());
		$this->assertFalse(condition: $link->getBillable());
		$this->assertEquals(expected: new DateTime('2026-03-02 10:00:00'), actual: $link->getStartedAt());
	}//end testEveryChangedFieldIsWritten()

	/**
	 * One changed field is enough to report a change, and the others stay.
	 *
	 * @return void
	 */
	public function testOneChangedFieldIsReported(): void {
		$link = self::cachedLink();

		$this->assertTrue(condition: (new TimeTrackerEntryInfo())->applyTo(link: $link, info: ['billable' => 0]));
		$this->assertFalse(condition: $link->getBillable());
		$this->assertSame(expected: 'Intake', actual: $link->getName());
		$this->assertSame(expected: ['billable' => true], actual: $link->getUpdatedFields());
	}//end testOneChangedFieldIsReported()

	/**
	 * A missing name, duration, billable flag or start leaves the cached value.
	 *
	 * @return void
	 */
	public function testMissingValuesLeaveTheCache(): void {
		$link = self::cachedLink();

		$this->assertFalse(condition: (new TimeTrackerEntryInfo())->applyTo(link: $link, info: ['name' => '', 'startedAt' => '2026-03-02']));
		$this->assertSame(expected: 3600, actual: $link->getDuration());
	}//end testMissingValuesLeaveTheCache()

	/**
	 * An empty link takes every value of the entry.
	 *
	 * @return void
	 */
	public function testAnEmptyLinkTakesTheEntry(): void {
		$link = new TimeTrackerLink();

		$this->assertTrue(condition: (new TimeTrackerEntryInfo())->applyTo(link: $link, info: ['startedAt' => new DateTime('2026-01-01')]));
		$this->assertEquals(expected: new DateTime('2026-01-01'), actual: $link->getStartedAt());
	}//end testAnEmptyLinkTakesTheEntry()

	/**
	 * A Timetracker row reads as name, duration, billable and start; payed=0 means billable.
	 *
	 * @return void
	 */
	public function testFromRowReadsATimetrackerRow(): void {
		$row  = (object) ['name' => 'Review', 'duration' => '900', 'payed' => '0', 'billable' => false, 'start' => '2026-04-01 08:30:00'];
		$info = (new TimeTrackerEntryInfo())->fromRow(row: $row);

		$this->assertSame(expected: 'Review', actual: $info['name']);
		$this->assertSame(expected: 900, actual: $info['duration']);
		$this->assertTrue(condition: $info['billable']);
		$this->assertEquals(expected: new DateTime('2026-04-01 08:30:00'), actual: $info['startedAt']);
	}//end testFromRowReadsATimetrackerRow()

	/**
	 * Without payed the billable flag is read; missing or unreadable values are null.
	 *
	 * @return void
	 */
	public function testFromRowLeavesOutWhatTheRowLacks(): void {
		$reader = new TimeTrackerEntryInfo();

		$this->assertSame(
			expected: ['name' => '', 'duration' => null, 'billable' => true, 'startedAt' => null],
			actual: $reader->fromRow(row: (object) ['duration' => '', 'billable' => 1, 'start' => 'not a date'])
		);
		$this->assertSame(
			expected: ['name' => '', 'duration' => null, 'billable' => null, 'startedAt' => null],
			actual: $reader->fromRow(row: (object) [])
		);
		$this->assertFalse(condition: $reader->fromRow(row: (object) ['payed' => 1])['billable']);
	}//end testFromRowLeavesOutWhatTheRowLacks()
}//end class
