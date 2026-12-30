<?php

/**
 * Unit tests for ArchivalEntryReads.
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
use OCA\OpenRegister\Controller\Support\ArchivalEntryReads;
use OCA\OpenRegister\Controller\Support\ArchivalEntryRoute;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
use OCA\OpenRegister\Controller\Support\ControllerSession;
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
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for ArchivalEntryReads: reading one destruction-list entry for the reviewer who must answer it.
 */
class ArchivalEntryReadsTest extends TestCase {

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
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The reads under test.
	 *
	 * @var ArchivalEntryReads
	 */
	private ArchivalEntryReads $reads;

	/**
	 * Wire the reads over mocked lists, reviews and logger.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->lists   = $this->createMock(DestructionListRepositoryInterface::class);
		$this->reviews = $this->createMock(DestructionReviewServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);

		$session = new ControllerSession(
			userSession: $this->createMock(IUserSession::class),
			groupManager: $this->createMock(IGroupManager::class),
			logger: $this->logger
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
					)
				)
			),
			nomination: new ArchivalNomination(
				nominations: $this->createMock(ArchivalNominationServiceInterface::class),
				creator: $this->createMock(DestructionListCreatorInterface::class)
			)
		);
		$this->reads = new ArchivalEntryReads(access: new ArchivalAccess(session: $session, mappers: $mappers), services: $services);
	}

	/**
	 * A stored list whose object is $data.
	 *
	 * @param array $data The list's object.
	 *
	 * @return ObjectEntity
	 */
	private function list(array $data): ObjectEntity {
		$list = $this->createMock(ObjectEntity::class);
		$list->method('getObject')->willReturn($data);
		return $list;
	}

	/**
	 * The route to entry e-1 of list l-1.
	 *
	 * @return ArchivalEntryRoute
	 */
	private function route(): ArchivalEntryRoute {
		return new ArchivalEntryRoute(id: 'l-1', entryId: 'e-1');
	}

	/**
	 * Assert $result is a JSON error with this status and message.
	 *
	 * @param mixed  $result  The result.
	 * @param int    $status  The expected status.
	 * @param string $message The expected error.
	 *
	 * @return void
	 */
	private function assertError(mixed $result, int $status, string $message): void {
		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame($status, $result->getStatus());
		$this->assertSame(['error' => $message], $result->getData());
	}

	/**
	 * The assigned reviewer gets the list, its data and the entry.
	 *
	 * @return void
	 */
	public function testTheAssignedReviewerReadsTheEntry(): void {
		$list = $this->list(['entries' => [['uuid' => 'e-1']]]);
		$this->lists->expects($this->once())->method('find')->with('l-1')->willReturn($list);
		$this->reviews->expects($this->once())->method('entry')
			->with(['entries' => [['uuid' => 'e-1']]], 'e-1')
			->willReturn(['uuid' => 'e-1', 'reviewer' => 'alice']);

		$result = $this->reads->readFor($this->route(), 'alice');

		$this->assertSame(
			['list' => $list, 'listData' => ['entries' => [['uuid' => 'e-1']]], 'entry' => ['uuid' => 'e-1', 'reviewer' => 'alice']],
			$result
		);
	}

	/**
	 * Another user may not answer the entry.
	 *
	 * @return void
	 */
	public function testSomebodyElseIsForbidden(): void {
		$this->lists->method('find')->willReturn($this->list([]));
		$this->reviews->method('entry')->willReturn(['reviewer' => 'alice']);
		$this->assertError($this->reads->readFor($this->route(), 'bob'), Http::STATUS_FORBIDDEN, 'This entry is somebody else\'s to answer');
	}

	/**
	 * An entry without a reviewer, or with a blank or non-string one, is a conflict.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAReviewerIsAConflict(): void {
		$this->lists->method('find')->willReturn($this->list([]));
		$this->reviews->method('entry')->willReturnOnConsecutiveCalls([], ['reviewer' => ''], ['reviewer' => 5]);
		foreach ([1, 2, 3] as $ignored) {
			$this->assertError(
				$this->reads->readFor($this->route(), 'alice'),
				Http::STATUS_CONFLICT,
				'This entry has no reviewer; assign one before it can be answered'
			);
		}
	}

	/**
	 * A list that does not exist is a 404, and its entry is looked up in empty data.
	 *
	 * @return void
	 */
	public function testAMissingListIsNotFound(): void {
		$this->lists->method('find')->willReturn(null);
		$this->reviews->expects($this->once())->method('entry')->with([], 'e-1')->willReturn(null);
		$this->assertError($this->reads->readFor($this->route(), 'alice'), Http::STATUS_NOT_FOUND, 'Destruction list not found');
	}

	/**
	 * A list without that entry is a 404 that says so.
	 *
	 * @return void
	 */
	public function testAMissingEntryIsNotFound(): void {
		$this->lists->method('find')->willReturn($this->list(['entries' => []]));
		$this->reviews->method('entry')->willReturn(null);
		$this->assertError(
			$this->reads->readFor($this->route(), 'alice'),
			Http::STATUS_NOT_FOUND,
			'This destruction list has no entry for that record'
		);
	}

	/**
	 * A list that cannot be read is a logged 500.
	 *
	 * @return void
	 */
	public function testAnUnreadableListIsAServerError(): void {
		$this->lists->method('find')->willThrowException(new RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error')->with($this->stringContains('l-1: db down'));
		$this->assertError(
			$this->reads->readFor($this->route(), 'alice'),
			Http::STATUS_INTERNAL_SERVER_ERROR,
			'Destruction list could not be read'
		);
	}
}
