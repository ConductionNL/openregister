<?php

/**
 * Unit tests for ArchivalListViews.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes;
use OCA\OpenRegister\Controller\Support\ArchivalReview;
use OCA\OpenRegister\Controller\Support\ArchivalDestruction;
use OCA\OpenRegister\Controller\Support\ArchivalListViews;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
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
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for ArchivalListViews: who may read destruction lists, and the overview, summaries and detail.
 */
class ArchivalListViewsTest extends TestCase {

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
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * Mock the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->lists       = $this->createMock(DestructionListRepositoryInterface::class);
		$this->reviews     = $this->createMock(DestructionReviewServiceInterface::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groups      = $this->createMock(IGroupManager::class);
	}

	/**
	 * The views, with or without a conflict refresh.
	 *
	 * @param DestructionListConflictRefresh|null $refresh The conflict refresh.
	 *
	 * @return ArchivalListViews
	 */
	private function views(?DestructionListConflictRefresh $refresh=null): ArchivalListViews {
		$session = new ControllerSession(
			userSession: $this->userSession,
			groupManager: $this->groups,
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
			decisions: new ArchivalDecisions(
				destruction: new ArchivalDestruction(
					destructionService: $this->createMock(DestructionServiceInterface::class),
					legalHoldService: $this->createMock(LegalHoldServiceInterface::class)
				),
				review: new ArchivalReview(
					outcomes: new ArchivalReviewOutcomes(
						reviews: $this->reviews,
						outcomes: $this->createMock(ReviewOutcomeServiceInterface::class)
					),
					conflictRefresh: $refresh
				)
			),
			nomination: new ArchivalNomination(
				nominations: $this->createMock(ArchivalNominationServiceInterface::class),
				creator: $this->createMock(DestructionListCreatorInterface::class)
			)
		);
		return new ArchivalListViews(access: new ArchivalAccess(session: $session, mappers: $mappers), services: $services);
	}

	/**
	 * Sign in alice, archivist or not.
	 *
	 * @param bool $archivist Whether alice is in the archivist group.
	 *
	 * @return void
	 */
	private function signIn(bool $archivist): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groups->method('isInGroup')->with('alice', ArchivalAccess::ARCHIVIST_GROUP)->willReturn($archivist);
		$this->groups->method('isAdmin')->willReturn(false);
	}

	/**
	 * A stored list with this uuid and object.
	 *
	 * @param string $uuid The list's uuid.
	 * @param array  $data The list's object.
	 *
	 * @return ObjectEntity
	 */
	private function list(string $uuid, array $data): ObjectEntity {
		$list = new ObjectEntity();
		$list->setUuid($uuid);
		$list->setObject($data);
		return $list;
	}

	/**
	 * An archivist reads configured lists without refusal.
	 *
	 * @return void
	 */
	public function testAnArchivistMayReadConfiguredLists(): void {
		$this->signIn(archivist: true);
		$this->lists->method('isConfigured')->willReturn(true);
		$this->assertNull($this->views()->refuseListsRead(['results' => []]));
	}

	/**
	 * A user who is neither archivist nor admin is refused; nobody signed in is unauthenticated.
	 *
	 * @return void
	 */
	public function testNonArchivistsAreRefused(): void {
		$this->signIn(archivist: false);
		$this->lists->expects($this->never())->method('isConfigured');
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->views()->refuseListsRead([])->getStatus());

		$this->setUp();
		$this->userSession->method('getUser')->willReturn(null);
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->views()->refuseListsRead([])->getStatus());
	}

	/**
	 * Without a configured list register and schema, the read answers the empty shape, marked not configured.
	 *
	 * @return void
	 */
	public function testAnUnconfiguredInstanceAnswersTheEmptyShape(): void {
		$this->signIn(archivist: true);
		$this->lists->method('isConfigured')->willReturn(false);
		$response = $this->views()->refuseListsRead(['results' => [], 'total' => 0]);
		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['results' => [], 'total' => 0, 'configured' => false, 'error' => 'No destruction list register and schema are configured'],
			$response->getData()
		);
	}

	/**
	 * The overview counts the results and echoes the filter.
	 *
	 * @return void
	 */
	public function testTheOverview(): void {
		$response = $this->views()->listsOverview([['uuid' => 'a'], ['uuid' => 'b']], 'open');
		$this->assertSame(
			['results' => [['uuid' => 'a'], ['uuid' => 'b']], 'total' => 2, 'configured' => true, 'filter' => 'open'],
			$response->getData()
		);
	}

	/**
	 * A summary per list counts its entries, unassigned entries and decisions; a status filters the lists.
	 *
	 * @return void
	 */
	public function testListSummaries(): void {
		$data = ['status' => 'open', 'createdAt' => '2026-12-01', 'createdBy' => 'bob', 'decisions' => [['d' => 1]]];
		$this->lists->expects($this->once())->method('findLists')->with(['open'])->willReturn([$this->list('l-1', $data)]);
		$this->reviews->method('entries')->willReturn([['e' => 1], ['e' => 2], ['e' => 3]]);
		$this->reviews->method('unassignedEntries')->willReturn([['e' => 3]]);

		$this->assertSame(
			[
				[
					'uuid'            => 'l-1',
					'status'          => 'open',
					'createdAt'       => '2026-12-01',
					'createdBy'       => 'bob',
					'entryCount'      => 3,
					'unassignedCount' => 1,
					'decisionCount'   => 1,
				],
			],
			$this->views()->listSummaries('open')
		);
	}

	/**
	 * An empty or non-string status reads every list; missing fields summarise as null and zero.
	 *
	 * @return void
	 */
	public function testListSummariesWithoutAFilter(): void {
		$this->lists->expects($this->exactly(2))->method('findLists')->with(null)->willReturn([$this->list('l-2', [])]);
		$this->reviews->method('entries')->willReturn([]);
		$this->reviews->method('unassignedEntries')->willReturn([]);

		$summary = $this->views()->listSummaries('')[0];
		$this->assertNull($summary['status']);
		$this->assertSame(0, $summary['decisionCount']);
		$this->views()->listSummaries(['open']);
	}

	/**
	 * The detail adds the unassigned entries and the decisions; without a conflict refresh nothing else.
	 *
	 * @return void
	 */
	public function testListDetailWithoutConflictRefresh(): void {
		$this->reviews->method('unassignedEntries')->willReturn([['e' => 1]]);
		$detail = $this->views()->listDetail($this->list('l-3', ['decisions' => [['d' => 1]]]));
		$this->assertSame([['e' => 1]], $detail['unassignedEntries']);
		$this->assertSame([['d' => 1]], $detail['decisions']);
		$this->assertArrayNotHasKey('linkConflictCount', $detail);
	}

	/**
	 * With a conflict refresh, the detail carries the freshly checked entries and their conflict count.
	 *
	 * @return void
	 */
	public function testListDetailRefreshesConflicts(): void {
		$this->reviews->method('entries')->willReturn([['e' => 1]]);
		$this->reviews->method('unassignedEntries')->willReturn([]);
		$refresh = $this->createMock(DestructionListConflictRefresh::class);
		$refresh->expects($this->once())->method('refresh')->with([['e' => 1]])
			->willReturn(['entries' => [['e' => 1, 'conflict' => true]], 'count' => 1, 'checkedAt' => '2026-12-26T18:00:00Z']);

		$detail = $this->views($refresh)->listDetail($this->list('l-4', []));

		$this->assertSame([['e' => 1, 'conflict' => true]], $detail['objects']);
		$this->assertSame(1, $detail['linkConflictCount']);
		$this->assertSame('2026-12-26T18:00:00Z', $detail['linkConflictsCheckedAt']);
		$this->assertSame([], $detail['decisions']);
	}
}
