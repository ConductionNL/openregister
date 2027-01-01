<?php

/**
 * NotificationStatisticsTest: the statistics port asks the history and counts the queue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationStatisticsInterface;
use OCA\OpenRegister\Notifications\Db\NotificationHistoryMapperInterface;
use OCA\OpenRegister\Notifications\Db\QueuedNotification;
use OCA\OpenRegister\Notifications\Db\QueuedNotificationMapperInterface;
use OCA\OpenRegister\Notifications\Service\NotificationStatistics;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The counts per status are the history's answer, unchanged; the queued count
 * is the number of rows the queue lists, as the operations console counted it.
 */
final class NotificationStatisticsTest extends TestCase {

	private NotificationHistoryMapperInterface&MockObject $history;

	private QueuedNotificationMapperInterface&MockObject $queue;

	private NotificationStatistics $statistics;

	protected function setUp(): void {
		$this->history = $this->createMock(NotificationHistoryMapperInterface::class);
		$this->queue = $this->createMock(QueuedNotificationMapperInterface::class);
		$this->statistics = new NotificationStatistics(history: $this->history, queue: $this->queue);
	}//end setUp()

	public function testItIsThePort(): void {
		self::assertInstanceOf(NotificationStatisticsInterface::class, $this->statistics);
	}//end testItIsThePort()

	public function testCountByStatusAsksTheHistory(): void {
		$since = new DateTime('2026-12-01T00:00:00+00:00');
		$this->history->expects(self::once())->method('countByStatus')->with($since)->willReturn(['sent' => 4, 'failed' => 1]);
		$this->queue->expects(self::never())->method('findAll');

		self::assertSame(['sent' => 4, 'failed' => 1], $this->statistics->countByStatus(since: $since));
	}//end testCountByStatusAsksTheHistory()

	public function testCountByStatusDefaultsToNoWindow(): void {
		$this->history->expects(self::once())->method('countByStatus')->with(null)->willReturn([]);

		self::assertSame([], $this->statistics->countByStatus());
	}//end testCountByStatusDefaultsToNoWindow()

	public function testQueuedCountCountsTheQueuedRows(): void {
		$this->queue->expects(self::once())->method('findAll')->willReturn([new QueuedNotification(), new QueuedNotification(), new QueuedNotification()]);
		$this->history->expects(self::never())->method('countByStatus');

		self::assertSame(3, $this->statistics->queuedCount());
	}//end testQueuedCountCountsTheQueuedRows()

	public function testAnEmptyQueueCountsZero(): void {
		$this->queue->method('findAll')->willReturn([]);

		self::assertSame(0, $this->statistics->queuedCount());
	}//end testAnEmptyQueueCountsZero()
}//end class
