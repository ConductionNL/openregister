<?php

/**
 * NotificationsUncoveredMethodsTest
 *
 * The public methods in lib/Notifications that no test executed, measured
 * with pcov over every test that names the module:
 * NotificationBroadcastService::listAll, ExampleSetTimelineEntries::revert
 * and EntryClosure (its constructor and closure()).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use DateTime;
use OCA\OpenRegister\Notifications\Db\EntryClosure;
use OCA\OpenRegister\Notifications\Db\NotificationBroadcast;
use OCA\OpenRegister\Notifications\Db\NotificationBroadcastMapper;
use OCA\OpenRegister\Notifications\Db\NotificationBroadcastReceiptMapper;
use OCA\OpenRegister\Notifications\Db\TimelineEntry;
use OCA\OpenRegister\Notifications\Db\TimelineEntryMapper;
use OCA\OpenRegister\Kernel\Contracts\Notifications\TimelineSeedInterface;
use OCA\OpenRegister\Notifications\Service\ExampleSet\ExampleSetTimelineEntries;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use OCA\OpenRegister\Notifications\Service\TimelineSeeds;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationBroadcastService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Broadcast listing with seen counts, an example set's timeline entry revert, and a closure's summary.
 */
class NotificationsUncoveredMethodsTest extends TestCase {

	/**
	 * A broadcast with a uuid and subject.
	 *
	 * @param string $uuid    The uuid.
	 * @param string $subject The subject.
	 *
	 * @return NotificationBroadcast
	 */
	private function broadcast(string $uuid, string $subject): NotificationBroadcast {
		$broadcast = new NotificationBroadcast();
		$broadcast->setUuid($uuid);
		$broadcast->setSubject($subject);
		return $broadcast;
	}//end broadcast()

	/**
	 * Every broadcast is listed with how many people saw it, paged as asked.
	 *
	 * @return void
	 */
	public function testListAllAddsTheSeenCountToEachBroadcast(): void {
		$broadcasts = $this->createMock(NotificationBroadcastMapper::class);
		$broadcasts->expects($this->once())->method('findAllBroadcasts')->with(10, 20)
			->willReturn([$this->broadcast('b-1', 'Onderhoud'), $this->broadcast('b-2', 'Nieuwe versie')]);
		$receipts = $this->createMock(NotificationBroadcastReceiptMapper::class);
		$receipts->method('countFor')->willReturnCallback(static fn (string $broadcastUuid): int => ['b-1' => 3, 'b-2' => 0][$broadcastUuid]);
		$service = new NotificationBroadcastService($broadcasts, $receipts, new NullLogger());

		$rows = $service->listAll(limit: 10, offset: 20);

		$this->assertSame(['b-1', 'b-2'], array_column($rows, 'uuid'));
		$this->assertSame(['Onderhoud', 'Nieuwe versie'], array_column($rows, 'subject'));
		$this->assertSame([3, 0], array_column($rows, 'seenBy'));
	}//end testListAllAddsTheSeenCountToEachBroadcast()

	/**
	 * No broadcasts list nothing.
	 *
	 * @return void
	 */
	public function testListAllOfNothingIsEmpty(): void {
		$broadcasts = $this->createMock(NotificationBroadcastMapper::class);
		$broadcasts->method('findAllBroadcasts')->willReturn([]);
		$receipts = $this->createMock(NotificationBroadcastReceiptMapper::class);
		$receipts->expects($this->never())->method('countFor');

		$this->assertSame([], (new NotificationBroadcastService($broadcasts, $receipts, new NullLogger()))->listAll());
	}//end testListAllOfNothingIsEmpty()

	/**
	 * The writer over a timeline entry mapper, reached through the Notifications timeline seeds.
	 *
	 * @param TimelineEntryMapper $mapper The mapper.
	 *
	 * @return ExampleSetTimelineEntries
	 */
	private function writer(TimelineEntryMapper $mapper): ExampleSetTimelineEntries {
		$seeds     = new TimelineSeeds($mapper, $this->createMock(TimelineKindService::class));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(TimelineSeedInterface::class)->willReturn($seeds);
		return new ExampleSetTimelineEntries(container: $container);
	}//end writer()

	/**
	 * Reverting deletes the entry the set wrote, found by its uuid.
	 *
	 * @return void
	 */
	public function testRevertDeletesTheEntryTheSetWrote(): void {
		$entry = new TimelineEntry();
		$mapper = $this->createMock(TimelineEntryMapper::class);
		$mapper->expects($this->once())->method('findByUuid')->with('t-1')->willReturn($entry);
		$mapper->expects($this->once())->method('delete')->with($entry)->willReturn($entry);

		$this->assertSame('removed', $this->writer($mapper)->revert(['uuid' => 't-1']));
	}//end testRevertDeletesTheEntryTheSetWrote()

	/**
	 * An entry that is already gone counts as removed, and nothing is deleted.
	 *
	 * @return void
	 */
	public function testRevertOfAGoneEntryIsRemoved(): void {
		$mapper = $this->createMock(TimelineEntryMapper::class);
		$mapper->method('findByUuid')->willReturn(null);
		$mapper->expects($this->never())->method('delete');

		$this->assertSame('removed', $this->writer($mapper)->revert(['uuid' => 't-2']));
	}//end testRevertOfAGoneEntryIsRemoved()

	/**
	 * A delete that fails answers failed, not an exception.
	 *
	 * @return void
	 */
	public function testRevertThatFailsSaysFailed(): void {
		$mapper = $this->createMock(TimelineEntryMapper::class);
		$mapper->method('findByUuid')->willReturn(new TimelineEntry());
		$mapper->method('delete')->willThrowException(new RuntimeException('locked'));

		$this->assertSame('failed', $this->writer($mapper)->revert(['uuid' => 't-3']));
	}//end testRevertThatFailsSaysFailed()

	/**
	 * A closure states who closed it, when (ISO 8601) and why.
	 *
	 * @return void
	 */
	public function testClosureStatesByAtAndReason(): void {
		$closure = new EntryClosure();
		$closure->setClosedBy('jan');
		$closure->setClosedAt(new DateTime('2026-11-14T12:00:00+00:00'));
		$closure->setReason('Afgehandeld');

		$this->assertSame(['by' => 'jan', 'at' => '2026-11-14T12:00:00+00:00', 'reason' => 'Afgehandeld'], $closure->closure());
	}//end testClosureStatesByAtAndReason()

	/**
	 * An empty closure states blanks and no moment; its fields are typed for the database.
	 *
	 * @return void
	 */
	public function testAnEmptyClosureStatesBlanks(): void {
		$closure = new EntryClosure();

		$this->assertSame(['by' => '', 'at' => null, 'reason' => ''], $closure->closure());
		$this->assertSame(
			['objectUuid' => 'string', 'closedBy' => 'string', 'closedAt' => 'datetime', 'reason' => 'string'],
			array_intersect_key($closure->getFieldTypes(), array_flip(['objectUuid', 'closedBy', 'closedAt', 'reason']))
		);
	}//end testAnEmptyClosureStatesBlanks()
}//end class
