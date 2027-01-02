<?php

/**
 * Unit tests for TaskInboxCounts.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskInboxCounts;
use OCA\OpenRegister\Controller\Support\TaskInboxCriteriaBuilder;
use OCA\OpenRegister\Controller\Support\TaskSessionCaller;
use OCA\OpenRegister\Db\TaskInboxCriteria;
use OCA\OpenRegister\Service\Task\TaskInboxServiceInterface;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TaskInboxCounts::class)]
class TaskInboxCountsTest extends TestCase {

	/**
	 * Counts over an inbox mock.
	 *
	 * @param TaskInboxServiceInterface $inbox The inbox.
	 *
	 * @return TaskInboxCounts The counts.
	 */
	private function counts(TaskInboxServiceInterface $inbox): TaskInboxCounts {
		return new TaskInboxCounts(
			inbox: $inbox,
			caller: new TaskSessionCaller(userSession: $this->createMock(IUserSession::class), groupManager: null),
			criteria: new TaskInboxCriteriaBuilder(temporal: new TaskTemporalProjection())
		);
	}//end counts()

	/**
	 * The body must be a list within the limit.
	 *
	 * @return void
	 */
	public function testTheBodyMustBeAListWithinTheLimit(): void {
		$counts = $this->counts($this->createMock(TaskInboxServiceInterface::class));

		$this->assertTrue($counts->isCountsList([[], []]));
		$this->assertFalse($counts->isCountsList(['a' => []]));
		$this->assertFalse($counts->isCountsList('x'));
		$this->assertFalse($counts->isCountsList(array_fill(0, TaskInboxCounts::MAX_COUNTS + 1, [])));
		$this->assertSame(400, $counts->malformed()->getStatus());
	}//end testTheBodyMustBeAListWithinTheLimit()

	/**
	 * Each entry is counted once in order with its errors.
	 *
	 * @return void
	 */
	public function testEachEntryIsCountedOnceInOrderWithItsErrors(): void {
		$inbox = $this->createMock(TaskInboxServiceInterface::class);
		$inbox->expects($this->exactly(2))->method('count')->willReturnCallback(
			static fn (TaskInboxCriteria $criteria): int => ['candidate' => 3][$criteria->scope] ?? 7
		);

		$results = $this->counts($inbox)->countEach(
			uid: 'alice',
			entries: [['scope' => 'candidate'], 'not an object', ['dueBefore' => 'nope'], ['scope' => 'candidate'], []]
		);

		$this->assertSame(['count' => 3], $results[0]);
		$this->assertNull($results[1]['count']);
		$this->assertSame(['count' => null, 'error' => 'dueBefore is not a valid instant'], $results[2]);
		$this->assertSame(['count' => 3], $results[3]);
		$this->assertSame(['count' => 7], $results[4]);
	}//end testEachEntryIsCountedOnceInOrderWithItsErrors()
}//end class
