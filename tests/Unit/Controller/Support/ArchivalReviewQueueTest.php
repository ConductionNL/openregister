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

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
use OCA\OpenRegister\Controller\Support\ArchivalReviewQueue;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListCreatorInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCA\OpenRegister\Service\Archival\PendingReviewQuery;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A reviewer's queue gathers their pending entries from every open list, with the link conflicts refreshed when it can.
 */
#[CoversClass(ArchivalReviewQueue::class)]
#[UsesClass(ArchivalAccess::class)]
#[UsesClass(ArchivalControllerServices::class)]
#[UsesClass(ArchivalDecisions::class)]
#[UsesClass(ArchivalMappers::class)]
#[UsesClass(ArchivalNomination::class)]
#[UsesClass(ControllerSession::class)]
#[UsesClass(PendingReviewQuery::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalDestruction::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReview::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ArchivalReviewQueueTest extends TestCase {

	/**
	 * The signed-in user.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The destruction lists.
	 *
	 * @var DestructionListRepositoryInterface&MockObject
	 */
	private DestructionListRepositoryInterface&MockObject $lists;

	/**
	 * The review service.
	 *
	 * @var DestructionReviewServiceInterface&MockObject
	 */
	private DestructionReviewServiceInterface&MockObject $reviews;

	/**
	 * Build the queue, with or without a conflict refresh.
	 *
	 * @param DestructionListConflictRefresh|null $refresh The conflict refresh, if any.
	 *
	 * @return ArchivalReviewQueue
	 */
	private function queue(?DestructionListConflictRefresh $refresh = null): ArchivalReviewQueue {
		$session = new ControllerSession(
			userSession: $this->userSession,
			groupManager: $this->createMock(IGroupManager::class),
			logger: $this->createMock(LoggerInterface::class)
		);
		$mappers = new ArchivalMappers(
			objectMapper: $this->createMock(MagicMapperInterface::class),
			lists: $this->lists,
			auditMapper: $this->createMock(AuditTrailMapper::class),
			schemaMapper: $this->createMock(SchemaMapperInterface::class)
		);
		$services = new ArchivalControllerServices(
			session: $session,
			mappers: $mappers,
			decisions: new ArchivalDecisions(destruction: new \OCA\OpenRegister\Controller\Support\ArchivalDestruction(destructionService: $this->createMock(DestructionServiceInterface::class), legalHoldService: $this->createMock(LegalHoldServiceInterface::class)), review: new \OCA\OpenRegister\Controller\Support\ArchivalReview(outcomes: new \OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes(reviews: $this->reviews, outcomes: $this->createMock(ReviewOutcomeServiceInterface::class)), conflictRefresh: $refresh)),
			nomination: new ArchivalNomination(
				nominations: $this->createMock(ArchivalNominationServiceInterface::class),
				creator: $this->createMock(DestructionListCreatorInterface::class)
			)
		);

		return new ArchivalReviewQueue(new ArchivalAccess($session, $mappers), $services);
	}

	/**
	 * Set up the mocks every test shares.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->userSession = $this->createMock(IUserSession::class);
		$this->lists = $this->createMock(DestructionListRepositoryInterface::class);
		$this->reviews = $this->createMock(DestructionReviewServiceInterface::class);
	}

	/**
	 * Sign in `bob`.
	 *
	 * @return void
	 */
	private function signInBob(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$this->userSession->method('getUser')->willReturn($user);
	}

	/**
	 * An open list with a uuid and data.
	 *
	 * @param string $uuid The list's uuid.
	 *
	 * @return ObjectEntity
	 */
	private static function openList(string $uuid): ObjectEntity {
		$list = new ObjectEntity();
		$list->setUuid($uuid);
		$list->setObject(['status' => 'in_review']);

		return $list;
	}

	/**
	 * Two open lists that each hold one entry pending for `bob`.
	 *
	 * @return void
	 */
	private function twoListsWithPending(): void {
		$this->lists->expects($this->once())->method('findLists')
			->with(DestructionListRepositoryInterface::OPEN_STATUSES)
			->willReturn([self::openList('l-1'), self::openList('l-2')]);
		$this->reviews->method('pendingEntries')->willReturnCallback(
			static fn (array $data, PendingReviewQuery $q): array => $q->reviewer === 'bob' && $q->waitingSince === null
				? [['list' => $q->listUuid, 'entry' => 'e-' . $q->listUuid]]
				: []
		);
	}

	/**
	 * Without a signed-in user the queue is a 401 and no list is read.
	 *
	 * @return void
	 */
	public function testAnonymousIsRefused(): void {
		$this->lists->expects($this->never())->method('findLists');

		$response = $this->queue()->pendingFor();

		$this->assertSame(401, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}

	/**
	 * The pending entries of every open list are gathered in order, with the reviewer and the total.
	 *
	 * @return void
	 */
	public function testGathersPendingFromEveryOpenList(): void {
		$this->signInBob();
		$this->twoListsWithPending();

		$response = $this->queue()->pendingFor();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			[
				'reviewer' => 'bob',
				'results' => [['list' => 'l-1', 'entry' => 'e-l-1'], ['list' => 'l-2', 'entry' => 'e-l-2']],
				'total' => 2,
			],
			$response->getData()
		);
	}

	/**
	 * With a conflict refresh, the pending entries are answered as the refresh returns them.
	 *
	 * @return void
	 */
	public function testRefreshReplacesTheEntries(): void {
		$this->signInBob();
		$this->twoListsWithPending();
		$refresh = $this->createMock(DestructionListConflictRefresh::class);
		$refresh->expects($this->once())->method('refresh')
			->with([['list' => 'l-1', 'entry' => 'e-l-1'], ['list' => 'l-2', 'entry' => 'e-l-2']])
			->willReturn(['entries' => [['entry' => 'refreshed']], 'partial' => false]);

		$data = $this->queue($refresh)->pendingFor()->getData();

		$this->assertSame([['entry' => 'refreshed']], $data['results']);
		$this->assertSame(1, $data['total']);
	}

	/**
	 * An empty queue is not refreshed and answers a zero total.
	 *
	 * @return void
	 */
	public function testEmptyQueueIsNotRefreshed(): void {
		$this->signInBob();
		$this->lists->method('findLists')->willReturn([]);
		$refresh = $this->createMock(DestructionListConflictRefresh::class);
		$refresh->expects($this->never())->method('refresh');

		$this->assertSame(
			['reviewer' => 'bob', 'results' => [], 'total' => 0],
			$this->queue($refresh)->pendingFor()->getData()
		);
	}

	/**
	 * Each list's own data and uuid go to the review service.
	 *
	 * @return void
	 */
	public function testEachListIsAskedWithItsOwnData(): void {
		$this->signInBob();
		$list = self::openList('l-7');
		$this->lists->method('findLists')->willReturn([$list]);
		$this->reviews->expects($this->once())->method('pendingEntries')->with(
			$list->getObject(),
			$this->callback(static fn (PendingReviewQuery $q): bool => $q->listUuid === 'l-7')
		)->willReturn([]);

		$this->queue()->pendingFor();
	}
}
