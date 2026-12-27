<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalDesks;
use OCA\OpenRegister\Controller\Support\ArchivalListCreation;
use OCA\OpenRegister\Controller\Support\ArchivalListViews;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
use OCA\OpenRegister\Controller\Support\ArchivalNominationDesk;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAssignments;
use OCA\OpenRegister\Controller\Support\ArchivalReviewDesk;
use OCA\OpenRegister\Controller\Support\ArchivalReviewQueue;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionListCreatorInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins how the archival controller's desks are wired: seven desks over one
 * services bundle, and every desk that checks access sharing the same
 * ArchivalAccess, so one access rule covers lists, reviews, assignments,
 * the queue and nominations alike.
 */
final class ArchivalDesksTest extends TestCase {

	private DestructionListCreatorInterface $creator;

	private ArchivalDesks $desks;

	protected function setUp(): void {
		$this->creator = $this->createMock(DestructionListCreatorInterface::class);

		$this->desks = new ArchivalDesks(
			services: new ArchivalControllerServices(
				session: new ControllerSession(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->createMock(LoggerInterface::class),
				),
				mappers: new ArchivalMappers(
					objectMapper: $this->createMock(MagicMapperInterface::class),
					lists: $this->createMock(DestructionListRepositoryInterface::class),
					auditMapper: $this->createMock(AuditTrailMapper::class),
					schemaMapper: $this->createMock(SchemaMapperInterface::class),
				),
				decisions: new ArchivalDecisions(
					destructionService: $this->createMock(DestructionServiceInterface::class),
					legalHoldService: $this->createMock(LegalHoldServiceInterface::class),
					reviews: $this->createMock(DestructionReviewServiceInterface::class),
					outcomes: $this->createMock(ReviewOutcomeServiceInterface::class),
				),
				nomination: new ArchivalNomination(
					nominations: $this->createMock(ArchivalNominationServiceInterface::class),
					creator: $this->creator,
				),
			)
		);
	}

	private static function property(object $object, string $name): mixed {
		return (new \ReflectionProperty($object, $name))->getValue($object);
	}

	public function testItBuildsEveryDesk(): void {
		$this->assertInstanceOf(ArchivalAccess::class, $this->desks->access);
		$this->assertInstanceOf(ArchivalListViews::class, $this->desks->views);
		$this->assertInstanceOf(ArchivalListCreation::class, $this->desks->creation);
		$this->assertInstanceOf(ArchivalReviewDesk::class, $this->desks->reviewDesk);
		$this->assertInstanceOf(ArchivalReviewAssignments::class, $this->desks->assignments);
		$this->assertInstanceOf(ArchivalReviewQueue::class, $this->desks->queue);
		$this->assertInstanceOf(ArchivalNominationDesk::class, $this->desks->nominationDesk);
	}

	public function testEveryAccessCheckingDeskSharesOneAccess(): void {
		foreach ([$this->desks->views, $this->desks->reviewDesk, $this->desks->assignments, $this->desks->queue, $this->desks->nominationDesk] as $desk) {
			$this->assertSame($this->desks->access, self::property($desk, 'access'), get_class($desk) . ' has its own access');
		}
	}

	public function testListCreationUsesTheNominationCreator(): void {
		$this->assertSame($this->creator, self::property($this->desks->creation, 'creator'));
	}
}
