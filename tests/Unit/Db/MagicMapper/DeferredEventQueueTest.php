<?php

/**
 * DeferredEventQueueTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Db\AfterCommitQueue;
use OCA\OpenRegister\Db\MagicMapper\DeferredEventQueue;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * An object event is queued as a background job after the transaction commits, carrying the acting user; without a
 * job list, or when queueing fails, it is dispatched inline instead, and a failure is logged.
 */
#[UsesClass(\OCA\OpenRegister\Db\AfterCommitQueue::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeferredEventQueue::class)]
class DeferredEventQueueTest extends TestCase {

	protected function tearDown(): void {
		$queue = new AfterCommitQueue();
		while ($queue->isOpen() === true) {
			$queue->rollBack();
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * A session signed in as this user, or signed out for null.
	 *
	 * @param string|null $uid The user id.
	 *
	 * @return IUserSession
	 */
	private function session(?string $uid): IUserSession {
		$session = $this->createMock(IUserSession::class);
		if ($uid === null) {
			$session->method('getUser')->willReturn(null);
			return $session;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end session()

	public function testTheEventIsQueuedAfterCommitWithTheActingUser(): void {
		$added   = [];
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willReturnCallback(
			static function (mixed $job, mixed $argument) use (&$added): void {
				$added[] = [$job, $argument];
			}
		);
		$inline = false;
		$queue  = new DeferredEventQueue(jobList: $jobList, userSession: $this->session('alice'), logger: $this->createMock(LoggerInterface::class));

		$transaction = new AfterCommitQueue();
		$transaction->open();
		$queue->afterCommit(argument: ['uuid' => 'u-1', 'event' => 'created'], inline: static function () use (&$inline): void {
			$inline = true;
		});
		$this->assertSame([], $added, 'Nothing is queued before the commit.');
		$transaction->commit();

		$this->assertTrue($queue->available());
		$this->assertSame([[JobHandles::DEFERRED_OBJECT_EVENT, ['uuid' => 'u-1', 'event' => 'created', 'user' => 'alice']]], $added);
		$this->assertFalse($inline);
	}//end testTheEventIsQueuedAfterCommitWithTheActingUser()

	public function testWithoutAJobListTheEventIsDispatchedInlineAtOnce(): void {
		$inline = 0;
		$queue  = new DeferredEventQueue(jobList: null, userSession: $this->session(null), logger: $this->createMock(LoggerInterface::class));

		(new AfterCommitQueue())->open();
		$queue->afterCommit(argument: ['uuid' => 'u-1'], inline: static function () use (&$inline): void {
			$inline++;
		});

		$this->assertFalse($queue->available());
		$this->assertSame(1, $inline);
	}//end testWithoutAJobListTheEventIsDispatchedInlineAtOnce()

	public function testAFailedQueueingFallsBackInlineAndIsLogged(): void {
		$jobList = $this->createMock(IJobList::class);
		$jobList->method('add')->willThrowException(new RuntimeException('jobs table locked'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[MagicMapper] Could not defer an object event; dispatching inline instead: jobs table locked',
			$this->callback(static fn (array $context): bool => $context['uuid'] === 'u-9')
		);
		$inline = 0;

		(new DeferredEventQueue(jobList: $jobList, userSession: $this->session(null), logger: $logger))->afterCommit(
			argument: ['uuid' => 'u-9'],
			inline: static function () use (&$inline): void {
				$inline++;
			}
		);

		$this->assertSame(1, $inline);
	}//end testAFailedQueueingFallsBackInlineAndIsLogged()
}//end class
