<?php

/**
 * The archivist gate on the read and approve endpoints of ArchivalController.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ArchivalController;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Archival\ArchivalNominationService;
use OCA\OpenRegister\Service\Archival\DestructionListCreator;
use OCA\OpenRegister\Service\Archival\DestructionListRepository;
use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use OCA\OpenRegister\Service\Archival\DestructionService;
use OCA\OpenRegister\Service\Archival\LegalHoldService;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ArchivalControllerFactory;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A non-archivist and an anonymous caller are refused before anything is read or written.
 */
#[CoversClass(\OCA\OpenRegister\Controller\ArchivalController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalDecisions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalMappers::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalNomination::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\DestructionReviewService::class)]
class ArchivalControllerGateTailW12Test extends TestCase {

	private IUserSession&MockObject $userSession;

	private IGroupManager&MockObject $groupManager;

	private LegalHoldService&MockObject $holds;

	private DestructionListRepository&MockObject $lists;

	private DestructionService&MockObject $destruction;

	private ArchivalController $controller;

	protected function setUp(): void {
		parent::setUp();
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->holds = $this->createMock(LegalHoldService::class);
		$this->lists = $this->createMock(DestructionListRepository::class);
		$this->destruction = $this->createMock(DestructionService::class);
		$objectMapper = $this->getMockBuilder(MagicMapper::class)->disableOriginalConstructor()->onlyMethods(['update', 'find'])->getMock();
		$objectMapper->expects($this->never())->method($this->anything());
		$schemaMapper = $this->getMockBuilder(SchemaMapper::class)->disableOriginalConstructor()->onlyMethods(['find'])->getMock();

		$this->controller = ArchivalControllerFactory::create(
			'openregister',
			$this->createMock(IRequest::class),
			$this->destruction,
			$this->holds,
			$objectMapper,
			$this->userSession,
			$this->groupManager,
			$this->createMock(LoggerInterface::class),
			$this->lists,
			new DestructionReviewService(),
			$this->createMock(ReviewOutcomeService::class),
			$this->createMock(AuditTrailMapper::class),
			$this->createMock(ArchivalNominationService::class),
			$schemaMapper,
			$this->createMock(DestructionListCreator::class)
		);
	}//end setUp()

	public function testANonArchivistIsRefusedOnEveryReadAndApproveEndpoint(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');
		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isInGroup')->with('bob', 'archivaris')->willReturn(false);
		$this->groupManager->method('isAdmin')->with('bob')->willReturn(false);
		$this->holds->expects($this->never())->method($this->anything());
		$this->lists->expects($this->never())->method($this->anything());
		$this->destruction->expects($this->never())->method($this->anything());

		$refusal = ['error' => 'Insufficient rights: the archivist role is required'];
		foreach ([
			$this->controller->getDestructionList('dl-1'),
			$this->controller->approveDestructionList('dl-1'),
			$this->controller->listLegalHolds(),
			$this->controller->listCertificates(),
		] as $response) {
			$this->assertSame(403, $response->getStatus());
			$this->assertSame($refusal, $response->getData());
		}
	}//end testANonArchivistIsRefusedOnEveryReadAndApproveEndpoint()

	public function testAnAnonymousCallerIsRefusedOnEveryReadAndApproveEndpoint(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->groupManager->expects($this->never())->method('isInGroup');

		$this->assertSame(401, $this->controller->getDestructionList('dl-1')->getStatus());
		$this->assertSame(401, $this->controller->approveDestructionList('dl-1')->getStatus());
		$this->assertSame(401, $this->controller->listLegalHolds()->getStatus());
		$this->assertSame(401, $this->controller->listCertificates()->getStatus());
	}//end testAnAnonymousCallerIsRefusedOnEveryReadAndApproveEndpoint()
}//end class
