<?php

/**
 * Base for the archival Support desk tests: the services over interface mocks.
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
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes;
use OCA\OpenRegister\Controller\Support\ArchivalReview;
use OCA\OpenRegister\Controller\Support\ArchivalDestruction;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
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
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Holds the mocks behind one set of archival controller services and builds the services over them.
 */
abstract class ArchivalSupportTestCase extends TestCase {

	/**
	 * The session.
	 *
	 * @var IUserSession&MockObject
	 */
	protected IUserSession&MockObject $userSession;

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	protected IGroupManager&MockObject $groupManager;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	protected LoggerInterface&MockObject $logger;

	/**
	 * The destruction list repository.
	 *
	 * @var DestructionListRepositoryInterface&MockObject
	 */
	protected DestructionListRepositoryInterface&MockObject $lists;

	/**
	 * The audit mapper.
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	protected AuditTrailMapper&MockObject $auditMapper;

	/**
	 * The review service.
	 *
	 * @var DestructionReviewServiceInterface&MockObject
	 */
	protected DestructionReviewServiceInterface&MockObject $reviews;

	/**
	 * The outcome service.
	 *
	 * @var ReviewOutcomeServiceInterface&MockObject
	 */
	protected ReviewOutcomeServiceInterface&MockObject $outcomes;

	/**
	 * The list creator.
	 *
	 * @var DestructionListCreatorInterface&MockObject
	 */
	protected DestructionListCreatorInterface&MockObject $creator;

	/**
	 * The object mapper.
	 *
	 * @var MagicMapperInterface&MockObject
	 */
	protected MagicMapperInterface&MockObject $objectMapper;

	/**
	 * The schema mapper.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	protected SchemaMapperInterface&MockObject $schemaMapper;

	/**
	 * The nomination service.
	 *
	 * @var ArchivalNominationServiceInterface&MockObject
	 */
	protected ArchivalNominationServiceInterface&MockObject $nominations;

	/**
	 * The audit events recorded through the audit mapper, in order.
	 *
	 * @var list<ObjectAuditEvent>
	 */
	protected array $audited = [];

	/**
	 * Make the mocks; the audit mapper keeps every event it is given.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->userSession  = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->logger       = $this->createMock(LoggerInterface::class);
		$this->lists        = $this->createMock(DestructionListRepositoryInterface::class);
		$this->auditMapper  = $this->createMock(AuditTrailMapper::class);
		$this->reviews      = $this->createMock(DestructionReviewServiceInterface::class);
		$this->outcomes     = $this->createMock(ReviewOutcomeServiceInterface::class);
		$this->creator      = $this->createMock(DestructionListCreatorInterface::class);
		$this->objectMapper = $this->createMock(MagicMapperInterface::class);
		$this->schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$this->nominations  = $this->createMock(ArchivalNominationServiceInterface::class);
		$this->audited      = [];
		$this->auditMapper->method('recordObjectEvent')->willReturnCallback(
			function (ObjectAuditEvent $event) {
				$this->audited[] = $event;
				return new AuditTrail();
			}
		);
	}//end setUp()

	/**
	 * The services over the mocks.
	 *
	 * @param DestructionListConflictRefresh|null $conflictRefresh The conflict refresh, or none.
	 *
	 * @return ArchivalControllerServices
	 */
	protected function services(?DestructionListConflictRefresh $conflictRefresh=null): ArchivalControllerServices {
		return new ArchivalControllerServices(
			session: $this->session(),
			mappers: $this->mappers(),
			decisions: new ArchivalDecisions(
				destruction: new ArchivalDestruction(
					destructionService: $this->createMock(DestructionServiceInterface::class),
					legalHoldService: $this->createMock(LegalHoldServiceInterface::class)
				),
				review: new ArchivalReview(
					outcomes: new ArchivalReviewOutcomes(
						reviews: $this->reviews,
						outcomes: $this->outcomes
					),
					conflictRefresh: $conflictRefresh
				)
			),
			nomination: new ArchivalNomination(
				nominations: $this->nominations,
				creator: $this->creator
			)
		);
	}//end services()

	/**
	 * The access helper over the same session and mappers.
	 *
	 * @return ArchivalAccess
	 */
	protected function access(): ArchivalAccess {
		return new ArchivalAccess(session: $this->session(), mappers: $this->mappers());
	}//end access()

	/**
	 * Sign in a user, or nobody with null.
	 *
	 * @param string|null $uid       The user's uid, or null for nobody.
	 * @param bool        $archivist Whether the user is in the archivist group.
	 *
	 * @return void
	 */
	protected function signIn(?string $uid, bool $archivist=false): void {
		if ($uid === null) {
			$this->userSession->method('getUser')->willReturn(null);
			return;
		}

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isInGroup')->willReturnCallback(
			static fn (string $who, string $group): bool => $archivist === true && $who === $uid && $group === ArchivalAccess::ARCHIVIST_GROUP
		);
		$this->groupManager->method('isAdmin')->willReturn(false);
	}//end signIn()

	/**
	 * A destruction list object with a uuid and its list data.
	 *
	 * @param string               $uuid     The list uuid.
	 * @param array<string, mixed> $listData The list data.
	 *
	 * @return ObjectEntity
	 */
	protected static function listObject(string $uuid, array $listData): ObjectEntity {
		$list = new ObjectEntity();
		$list->setUuid($uuid);
		$list->setObject($listData);
		return $list;
	}//end listObject()

	/**
	 * The session over the mocks.
	 *
	 * @return ControllerSession
	 */
	private function session(): ControllerSession {
		return new ControllerSession(userSession: $this->userSession, groupManager: $this->groupManager, logger: $this->logger);
	}//end session()

	/**
	 * The mappers over the mocks.
	 *
	 * @return ArchivalMappers
	 */
	private function mappers(): ArchivalMappers {
		return new ArchivalMappers(
			objectMapper: $this->objectMapper,
			lists: $this->lists,
			auditMapper: $this->auditMapper,
			schemaMapper: $this->schemaMapper
		);
	}//end mappers()
}//end class
