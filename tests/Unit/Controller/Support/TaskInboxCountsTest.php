<?php

/**
 * The totals of several inbox queries unit test
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\TaskInboxCounts;
use OCA\OpenRegister\Controller\Support\TaskSessionCaller;
use OCA\OpenRegister\Service\Task\TaskInboxServiceInterface;
use OCA\OpenRegister\Service\Task\TaskTemporalProjection;
use OCP\AppFramework\Http;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A counts request is a short list of inbox queries, each answered with the inbox total for the session user.
 */
#[CoversClass(TaskInboxCounts::class)]
#[UsesClass(TaskSessionCaller::class)]
#[UsesClass(TaskTemporalProjection::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskInboxRequest::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TaskInboxQueryReader::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxAudience::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxCriteria::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxDueWindow::class)]
#[UsesClass(\OCA\OpenRegister\Db\TaskInboxSelection::class)]
final class TaskInboxCountsTest extends TestCase {

	/**
	 * Only a list of at most fifty entries is a counts body.
	 *
	 * @return void
	 */
	public function testOnlyAListOfAtMostFiftyEntriesIsACountsBody(): void {
		$counts = $this->counts(inbox: $this->createMock(TaskInboxServiceInterface::class));

		$this->assertTrue(condition: $counts->isList(entries: [[], []]));
		$this->assertTrue(condition: $counts->isList(entries: array_fill(0, 50, [])));
		$this->assertFalse(condition: $counts->isList(entries: array_fill(0, 51, [])));
		$this->assertFalse(condition: $counts->isList(entries: ['a' => []]));
		$this->assertFalse(condition: $counts->isList(entries: 'counts'));
	}//end testOnlyAListOfAtMostFiftyEntriesIsACountsBody()

	/**
	 * The refusal of a malformed body is a 400 that names the limit.
	 *
	 * @return void
	 */
	public function testAMalformedBodyIsA400ThatNamesTheLimit(): void {
		$response = $this->counts(inbox: $this->createMock(TaskInboxServiceInterface::class))->malformed();

		$this->assertSame(expected: Http::STATUS_BAD_REQUEST, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'counts must be a list of at most 50 inbox queries'], actual: $response->getData());
	}//end testAMalformedBodyIsA400ThatNamesTheLimit()

	/**
	 * Every entry is counted in order; identical entries are counted once and an entry that is not an object reads as no count.
	 *
	 * @return void
	 */
	public function testEveryEntryIsCountedInOrderAndIdenticalEntriesOnce(): void {
		$inbox = $this->createMock(TaskInboxServiceInterface::class);
		$inbox->expects($this->once())->method('count')->willReturn(4);

		$results = $this->counts(inbox: $inbox)->countEach(uid: 'anna', entries: [[], 'nope', []]);

		$this->assertSame(expected: ['count' => 4], actual: $results[0]);
		$this->assertSame(expected: ['count' => null, 'error' => 'an entry is an object of inbox query parameters'], actual: $results[1]);
		$this->assertSame(expected: ['count' => 4], actual: $results[2]);
	}//end testEveryEntryIsCountedInOrderAndIdenticalEntriesOnce()

	/**
	 * Counts over a session user.
	 *
	 * @param TaskInboxServiceInterface $inbox The inbox double.
	 *
	 * @return TaskInboxCounts
	 */
	private function counts(TaskInboxServiceInterface $inbox): TaskInboxCounts {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new TaskInboxCounts(inbox: $inbox, caller: new TaskSessionCaller(userSession: $session, groupManager: null, temporal: new TaskTemporalProjection()));
	}//end counts()
}//end class
