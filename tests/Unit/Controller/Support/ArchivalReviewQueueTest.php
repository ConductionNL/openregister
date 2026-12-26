<?php

/**
 * Unit tests for ArchivalReviewQueue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalReviewQueue;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\PendingReviewQuery;
use OCP\AppFramework\Http;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * A reviewer's queue: the entries waiting for them across every open list, with their link conflicts made current.
 */
#[CoversClass(ArchivalReviewQueue::class)]
#[UsesClass(ArchivalAccess::class)]
#[UsesClass(PendingReviewQuery::class)]
final class ArchivalReviewQueueTest extends ArchivalSupportTestCase {

	/**
	 * Nobody signed in is a 401 and no list is read.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsA401(): void {
		$this->signIn(uid: null);
		$this->lists->expects($this->never())->method('findLists');

		$response = (new ArchivalReviewQueue(access: $this->access(), services: $this->services()))->pendingFor();

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testNobodySignedInIsA401()

	/**
	 * The pending entries of every open list are gathered for the signed-in reviewer, in list order.
	 *
	 * @return void
	 */
	public function testPendingEntriesOfEveryOpenListAreGathered(): void {
		$this->signIn(uid: 'els');
		$first  = self::listObject(uuid: 'dl-1', listData: ['name' => 'first']);
		$second = self::listObject(uuid: 'dl-2', listData: ['name' => 'second']);
		$this->lists->expects($this->once())->method('findLists')
			->with(DestructionListRepositoryInterface::OPEN_STATUSES)
			->willReturn([$first, $second]);
		$asked = [];
		$this->reviews->method('pendingEntries')->willReturnCallback(
			function (array $listData, PendingReviewQuery $query) use (&$asked): array {
				$asked[] = [$listData['name'], $query->listUuid, $query->reviewer, $query->waitingSince];
				return [['uuid' => 'e-' . $query->listUuid]];
			}
		);

		$response = (new ArchivalReviewQueue(access: $this->access(), services: $this->services()))->pendingFor();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['reviewer' => 'els', 'results' => [['uuid' => 'e-dl-1'], ['uuid' => 'e-dl-2']], 'total' => 2],
			$response->getData()
		);
		$this->assertSame([['first', 'dl-1', 'els', null], ['second', 'dl-2', 'els', null]], $asked);
	}//end testPendingEntriesOfEveryOpenListAreGathered()

	/**
	 * With a conflict refresh, the pending entries are answered with their conflicts recomputed.
	 *
	 * @return void
	 */
	public function testPendingEntriesGetCurrentConflicts(): void {
		$this->signIn(uid: 'els');
		$this->lists->method('findLists')->willReturn([self::listObject(uuid: 'dl-1', listData: [])]);
		$this->reviews->method('pendingEntries')->willReturn([['uuid' => 'e-1']]);
		$refresh = $this->createMock(DestructionListConflictRefresh::class);
		$refresh->expects($this->once())->method('refresh')->with([['uuid' => 'e-1']])->willReturn(
			['entries' => [['uuid' => 'e-1', 'linkConflicts' => ['x']]], 'checkedAt' => '2026-12-26T00:00:00+00:00', 'count' => 1]
		);

		$response = (new ArchivalReviewQueue(access: $this->access(), services: $this->services(conflictRefresh: $refresh)))->pendingFor();

		$this->assertSame([['uuid' => 'e-1', 'linkConflicts' => ['x']]], $response->getData()['results']);
		$this->assertSame(1, $response->getData()['total']);
	}//end testPendingEntriesGetCurrentConflicts()

	/**
	 * An empty queue is not sent to the conflict refresh.
	 *
	 * @return void
	 */
	public function testAnEmptyQueueSkipsTheRefresh(): void {
		$this->signIn(uid: 'els');
		$this->lists->method('findLists')->willReturn([]);
		$refresh = $this->createMock(DestructionListConflictRefresh::class);
		$refresh->expects($this->never())->method('refresh');

		$response = (new ArchivalReviewQueue(access: $this->access(), services: $this->services(conflictRefresh: $refresh)))->pendingFor();

		$this->assertSame(['reviewer' => 'els', 'results' => [], 'total' => 0], $response->getData());
	}//end testAnEmptyQueueSkipsTheRefresh()
}//end class
