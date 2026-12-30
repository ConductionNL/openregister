<?php

/**
 * Unit tests for NcWebPushQueue: the job list and user check of the web-push ride-along.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\NcWebPushQueue;
use OCP\BackgroundJob\IJobList;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(NcWebPushQueue::class)]
final class NcWebPushQueueTest extends TestCase {

	/**
	 * Without collaborators no push can be queued and no recipient is checked.
	 *
	 * @return void
	 */
	public function testWithoutCollaboratorsBothAreAbsent(): void {
		$queue = new NcWebPushQueue();

		$this->assertNull($queue->userManager);
		$this->assertNull($queue->jobList);
	}

	/**
	 * Each collaborator is kept as given, and one may come without the other.
	 *
	 * @return void
	 */
	public function testKeepsEachCollaboratorAsGiven(): void {
		$users = $this->createMock(IUserManager::class);
		$jobs  = $this->createMock(IJobList::class);

		$both = new NcWebPushQueue(userManager: $users, jobList: $jobs);
		$this->assertSame($users, $both->userManager);
		$this->assertSame($jobs, $both->jobList);

		$onlyJobs = new NcWebPushQueue(jobList: $jobs);
		$this->assertNull($onlyJobs->userManager);
		$this->assertSame($jobs, $onlyJobs->jobList);
	}
}
