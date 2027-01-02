<?php

/**
 * Unit tests for ArchivalReviewAssignments.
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

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalEntryRoute;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAssignments;
use OCA\OpenRegister\Controller\Support\ArchivalReviewEntry;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionListCreatorInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewerAssignment;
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
 * Only an archivist assigns a reviewer; the entry is saved, audited and answered with the entries still unassigned.
 */
#[CoversClass(ArchivalReviewAssignments::class)]
#[UsesClass(ArchivalAccess::class)]
#[UsesClass(ArchivalControllerServices::class)]
#[UsesClass(ArchivalDecisions::class)]
#[UsesClass(ArchivalEntryRoute::class)]
#[UsesClass(ArchivalMappers::class)]
#[UsesClass(ArchivalNomination::class)]
#[UsesClass(ArchivalReviewEntry::class)]
#[UsesClass(ControllerSession::class)]
#[UsesClass(ObjectAuditEvent::class)]
#[UsesClass(ReviewerAssignment::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalDestruction::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReview::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
final class ArchivalReviewAssignmentsTest extends TestCase {

	/**
	 * The signed-in user.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Group membership.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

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
	 * The audit trail.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper&MockObject $auditMapper;

	/**
	 * The class under test.
	 *
	 * @var ArchivalReviewAssignments
	 */
	private ArchivalReviewAssignments $assignments;

	/**
	 * Build the assignment desk over the archival services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->lists = $this->createMock(DestructionListRepositoryInterface::class);
		$this->reviews = $this->createMock(DestructionReviewServiceInterface::class);
		$this->auditMapper = $this->createMock(AuditTrailMapper::class);
		$session = new ControllerSession(
			userSession: $this->userSession,
			groupManager: $this->groupManager,
			logger: $this->createMock(LoggerInterface::class)
		);
		$mappers = new ArchivalMappers(
			objectMapper: $this->createMock(MagicMapperInterface::class),
			lists: $this->lists,
			auditMapper: $this->auditMapper,
			schemaMapper: $this->createMock(SchemaMapperInterface::class)
		);
		$services = new ArchivalControllerServices(
			session: $session,
			mappers: $mappers,
			decisions: new ArchivalDecisions(destruction: new \OCA\OpenRegister\Controller\Support\ArchivalDestruction(destructionService: $this->createMock(DestructionServiceInterface::class), legalHoldService: $this->createMock(LegalHoldServiceInterface::class)), review: new \OCA\OpenRegister\Controller\Support\ArchivalReview(outcomes: new \OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes(reviews: $this->reviews, outcomes: $this->createMock(ReviewOutcomeServiceInterface::class)))),
			nomination: new ArchivalNomination(
				nominations: $this->createMock(ArchivalNominationServiceInterface::class),
				creator: $this->createMock(DestructionListCreatorInterface::class)
			)
		);
		$this->assignments = new ArchivalReviewAssignments(new ArchivalAccess($session, $mappers), $services);
	}

	/**
	 * Sign in `anna`, an archivist or not.
	 *
	 * @param bool $archivist Whether `anna` is in the archivist group.
	 *
	 * @return void
	 */
	private function signIn(bool $archivist): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isInGroup')->with('anna', ArchivalAccess::ARCHIVIST_GROUP)->willReturn($archivist);
		$this->groupManager->method('isAdmin')->willReturn(false);
	}

	/**
	 * A stored list `l-1` holding entry `e-1`.
	 *
	 * @return ObjectEntity
	 */
	private function storedList(): ObjectEntity {
		$list = new ObjectEntity();
		$list->setUuid('l-1');
		$list->setObject(['objects' => [['uuid' => 'e-1']]]);
		$this->lists->method('find')->with('l-1')->willReturn($list);

		return $list;
	}

	/**
	 * Without a signed-in user the answer is a 401 and nothing is read.
	 *
	 * @return void
	 */
	public function testAnonymousIsRefused(): void {
		$this->lists->expects($this->never())->method('find');

		$response = $this->assignments->assignReviewerFor(new ArchivalEntryRoute('l-1', 'e-1'), 'bob');

		$this->assertSame(401, $response->getStatus());
	}

	/**
	 * A signed-in user outside the archivist group is a 403 and nothing is read.
	 *
	 * @return void
	 */
	public function testNonArchivistIsForbidden(): void {
		$this->signIn(false);
		$this->lists->expects($this->never())->method('find');

		$response = $this->assignments->assignReviewerFor(new ArchivalEntryRoute('l-1', 'e-1'), 'bob');

		$this->assertSame(403, $response->getStatus());
	}

	/**
	 * An unknown list is a 404.
	 *
	 * @return void
	 */
	public function testUnknownListIsNotFound(): void {
		$this->signIn(true);
		$this->lists->method('find')->willReturn(null);

		$response = $this->assignments->assignReviewerFor(new ArchivalEntryRoute('l-9', 'e-1'), 'bob');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Destruction list not found'], $response->getData());
	}

	/**
	 * A reviewer that is neither a string nor null is a 400 and nothing is assigned.
	 *
	 * @return void
	 */
	public function testNonStringReviewerIsRefused(): void {
		$this->signIn(true);
		$this->storedList();
		$this->reviews->expects($this->never())->method('assignReviewer');

		$response = $this->assignments->assignReviewerFor(new ArchivalEntryRoute('l-1', 'e-1'), ['bob']);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'A reviewer is a user id, or null to unassign'], $response->getData());
	}

	/**
	 * An assignment is saved, audited and answered with the entry and the unassigned entries.
	 *
	 * @return void
	 */
	public function testAssignmentIsSavedAuditedAndAnswered(): void {
		$this->signIn(true);
		$list = $this->storedList();
		$after = ['objects' => [['uuid' => 'e-1', 'reviewer' => 'bob']]];
		$this->reviews->expects($this->once())->method('assignReviewer')->with(
			$list->getObject(),
			$this->callback(static fn (ReviewerAssignment $a): bool => $a->entryUuid === 'e-1' && $a->reviewer === 'bob')
		)->willReturn($after);
		$this->reviews->method('entry')->with($after, 'e-1')->willReturn(['uuid' => 'e-1', 'reviewer' => 'bob']);
		$this->reviews->method('unassignedEntries')->with($after)->willReturn([['uuid' => 'e-2']]);
		$this->lists->expects($this->once())->method('save')->with($list, $after);
		$this->auditMapper->expects($this->once())->method('recordObjectEvent')->with(
			$this->callback(
				static fn (ObjectAuditEvent $e): bool => $e->object === $list
					&& $e->action === 'archival.review_assigned'
					&& $e->context === ['entry' => 'e-1', 'reviewer' => 'bob']
			)
		);

		$response = $this->assignments->assignReviewerFor(new ArchivalEntryRoute('l-1', 'e-1'), 'bob');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['entry' => ['uuid' => 'e-1', 'reviewer' => 'bob'], 'unassignedEntries' => [['uuid' => 'e-2']]],
			$response->getData()
		);
	}

	/**
	 * Null unassigns: the assignment carries a null reviewer and the audit says so.
	 *
	 * @return void
	 */
	public function testNullUnassigns(): void {
		$this->signIn(true);
		$this->storedList();
		$this->reviews->expects($this->once())->method('assignReviewer')->with(
			$this->anything(),
			$this->callback(static fn (ReviewerAssignment $a): bool => $a->reviewer === null)
		)->willReturn([]);
		$this->auditMapper->expects($this->once())->method('recordObjectEvent')->with(
			$this->callback(static fn (ObjectAuditEvent $e): bool => $e->context === ['entry' => 'e-1', 'reviewer' => null])
		);

		$this->assertSame(200, $this->assignments->assignReviewerFor(new ArchivalEntryRoute('l-1', 'e-1'), null)->getStatus());
	}

	/**
	 * An entry the list does not hold is a 400 with the service's message; nothing is saved or audited.
	 *
	 * @return void
	 */
	public function testUnknownEntryIsRefusedWithoutSaving(): void {
		$this->signIn(true);
		$this->storedList();
		$this->reviews->method('assignReviewer')->willThrowException(new InvalidArgumentException('No entry e-9 on this list'));
		$this->lists->expects($this->never())->method('save');
		$this->auditMapper->expects($this->never())->method('recordObjectEvent');

		$response = $this->assignments->assignReviewerFor(new ArchivalEntryRoute('l-1', 'e-9'), 'bob');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'No entry e-9 on this list'], $response->getData());
	}
}
