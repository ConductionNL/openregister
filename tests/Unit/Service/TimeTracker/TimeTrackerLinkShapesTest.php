<?php

/**
 * Unit tests for TimeTrackerLinkShapes.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\TimeTracker
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TimeTracker;

use DateTime;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Service\TimeTracker\TimeTrackerLinkShapes;
use PHPUnit\Framework\TestCase;

/**
 * The row a stored link becomes, the entry it names, its staleness and the copy of fresh metadata onto it.
 *
 * @covers \OCA\OpenRegister\Service\TimeTracker\TimeTrackerLinkShapes
 * @uses   \OCA\OpenRegister\Db\TimeTrackerLink
 */
final class TimeTrackerLinkShapesTest extends TestCase
{
	/**
	 * A task link becomes a row naming the task id, its deep link and the cached columns.
	 *
	 * @return void
	 */
	public function testATaskLinkBecomesItsRow(): void {
		$link = new TimeTrackerLink();
		$link->setEntryType('task');
		$link->setTaskId('tsk-1');
		$link->setName('Design');
		$link->setDuration(90);
		$link->setBillable(true);
		$link->setStartedAt(new DateTime('2026-03-04T10:00:00+00:00'));

		$row = (new TimeTrackerLinkShapes())->rowFromLink(link: $link);

		self::assertSame(expected: 'tsk-1', actual: $row['id']);
		self::assertSame(expected: 'task', actual: $row['kind']);
		self::assertSame(expected: 'task', actual: $row['type']);
		self::assertSame(expected: 'Design', actual: $row['title']);
		self::assertSame(expected: 'Design', actual: $row['name']);
		self::assertSame(expected: 'tsk-1', actual: $row['taskId']);
		self::assertNull(actual: $row['clientId']);
		self::assertSame(expected: 90, actual: $row['duration']);
		self::assertTrue(condition: $row['billable']);
		self::assertSame(expected: '2026-03-04T10:00:00+00:00', actual: $row['startedAt']);
		self::assertSame(expected: '/index.php/apps/timemanager/tasks/tsk-1', actual: $row['url']);
		self::assertSame(expected: $link->jsonSerialize(), actual: $row['data']);
	}//end testATaskLinkBecomesItsRow()

	/**
	 * A time link names its time id and the times deep link; any other kind names the client.
	 *
	 * @return void
	 */
	public function testTheEntryIdAndDeepLinkFollowTheKind(): void {
		$shapes = new TimeTrackerLinkShapes();
		$time   = new TimeTrackerLink();
		$time->setEntryType('time');
		$time->setTimeId('tim-9');
		$client = new TimeTrackerLink();
		$client->setEntryType('client');
		$client->setClientId('cli-2');

		self::assertSame(expected: 'tim-9', actual: $shapes->entryId(link: $time));
		self::assertSame(expected: 'cli-2', actual: $shapes->entryId(link: $client));
		self::assertSame(expected: '/index.php/apps/timemanager/times/tim-9', actual: $shapes->entryDeepLink(entryType: 'time', id: 'tim-9'));
		self::assertSame(expected: '/index.php/apps/timemanager/clients/cli-2', actual: $shapes->entryDeepLink(entryType: 'client', id: 'cli-2'));
	}//end testTheEntryIdAndDeepLinkFollowTheKind()

	/**
	 * A link never refreshed, or refreshed more than a day ago, is stale; one refreshed just now is not.
	 *
	 * @return void
	 */
	public function testStalenessIsOneDay(): void {
		$shapes = new TimeTrackerLinkShapes();
		$never  = new TimeTrackerLink();
		$old    = new TimeTrackerLink();
		$old->setLinkedAt(new DateTime('-2 days'));
		$fresh = new TimeTrackerLink();
		$fresh->setLinkedAt(new DateTime());

		self::assertTrue(condition: $shapes->isStale(link: $never));
		self::assertTrue(condition: $shapes->isStale(link: $old));
		self::assertFalse(condition: $shapes->isStale(link: $fresh));
	}//end testStalenessIsOneDay()

	/**
	 * Fresh metadata replaces the cached values; an empty name or a missing value keeps what was cached.
	 *
	 * @return void
	 */
	public function testFreshMetadataKeepsWhatItDoesNotCarry(): void {
		$link = new TimeTrackerLink();
		$link->setName('Old');
		$link->setDuration(30);
		$link->setBillable(false);

		(new TimeTrackerLinkShapes())->applyCachedInfo(link: $link, info: ['name' => '', 'duration' => 45]);

		self::assertSame(expected: 'Old', actual: $link->getName());
		self::assertSame(expected: 45, actual: $link->getDuration());
		self::assertFalse(condition: $link->getBillable());
		self::assertNull(actual: $link->getStartedAt());
	}//end testFreshMetadataKeepsWhatItDoesNotCarry()
}//end class
