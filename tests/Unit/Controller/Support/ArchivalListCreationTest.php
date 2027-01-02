<?php

/**
 * Unit tests for ArchivalListCreation.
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
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalListCreation;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A destruction list is created from 1 to 1000 uuids: 201 with the list, 422 when all were refused, 409 when unconfigured.
 */
#[CoversClass(ArchivalListCreation::class)]
#[UsesClass(ArchivalControllerServices::class)]
#[UsesClass(ArchivalDecisions::class)]
#[UsesClass(ArchivalMappers::class)]
#[UsesClass(ArchivalNomination::class)]
#[UsesClass(ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalDestruction::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReview::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes::class)]
final class ArchivalListCreationTest extends TestCase {

	/**
	 * The list creator.
	 *
	 * @var DestructionListCreatorInterface&MockObject
	 */
	private DestructionListCreatorInterface&MockObject $creator;

	/**
	 * The class under test.
	 *
	 * @var ArchivalListCreation
	 */
	private ArchivalListCreation $creation;

	/**
	 * Build the creation desk over the archival services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->creator = $this->createMock(DestructionListCreatorInterface::class);
		$this->creation = new ArchivalListCreation(
			new ArchivalControllerServices(
				session: new ControllerSession(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->createMock(LoggerInterface::class)
				),
				mappers: new ArchivalMappers(
					objectMapper: $this->createMock(MagicMapperInterface::class),
					lists: $this->createMock(DestructionListRepositoryInterface::class),
					auditMapper: $this->createMock(AuditTrailMapper::class),
					schemaMapper: $this->createMock(SchemaMapperInterface::class)
				),
				decisions: new ArchivalDecisions(destruction: new \OCA\OpenRegister\Controller\Support\ArchivalDestruction(destructionService: $this->createMock(DestructionServiceInterface::class), legalHoldService: $this->createMock(LegalHoldServiceInterface::class)), review: new \OCA\OpenRegister\Controller\Support\ArchivalReview(outcomes: new \OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes(reviews: $this->createMock(DestructionReviewServiceInterface::class), outcomes: $this->createMock(ReviewOutcomeServiceInterface::class)))),
				nomination: new ArchivalNomination(
					nominations: $this->createMock(ArchivalNominationServiceInterface::class),
					creator: $this->creator
				)
			)
		);
	}

	/**
	 * Bodies that are not a list of 1 to 1000 non-blank uuids.
	 *
	 * @return array<string, array{mixed}>
	 */
	public static function badBodies(): array {
		return [
			'not a list' => ['abc'],
			'null' => [null],
			'empty list' => [[]],
			'blank uuid' => [['u-1', '  ']],
			'non-string' => [['u-1', 42]],
			'over the limit' => [array_fill(0, ArchivalListCreation::CREATE_LIST_LIMIT + 1, 'u')],
		];
	}

	/**
	 * A bad body is a 400 naming the limit, and the creator is never asked.
	 *
	 * @param mixed $body The posted `objects`.
	 *
	 * @return void
	 */
	#[DataProvider('badBodies')]
	public function testBadBodyIsRefusedWithoutCreating(mixed $body): void {
		$this->creator->expects($this->never())->method('createFor');

		$response = $this->creation->createFrom($body);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('Send "objects" as a list of 1 to 1000 object uuids.', $response->getData()['error']);
	}

	/**
	 * Exactly the limit is accepted, and keyed input is passed on as a plain list.
	 *
	 * @return void
	 */
	public function testLimitIsAcceptedAndKeysAreDropped(): void {
		$uuids = array_fill(0, ArchivalListCreation::CREATE_LIST_LIMIT, 'u');
		$this->creator->expects($this->once())->method('createFor')->with(array_values($uuids))
			->willReturn(['list' => ['uuid' => 'l-1', 'status' => 'in_review', 'objects' => []], 'refused' => []]);
		$this->assertSame(201, $this->creation->createFrom($uuids)->getStatus());
	}

	/**
	 * Keys of the posted map are not passed to the creator.
	 *
	 * @return void
	 */
	public function testKeyedBodyIsReindexed(): void {
		$this->creator->expects($this->once())->method('createFor')->with(['a', 'b'])
			->willReturn(['list' => ['uuid' => 'l-1'], 'refused' => []]);
		$this->creation->createFrom(['x' => 'a', 'y' => 'b']);
	}

	/**
	 * A created list answers 201 with its uuid, status, entry count and the refusals.
	 *
	 * @return void
	 */
	public function testCreatedListIsA201(): void {
		$refused = [['uuid' => 'u-3', 'reason' => 'legal hold']];
		$this->creator->method('createFor')->willReturn(
			['list' => ['uuid' => 'l-1', 'status' => 'in_review', 'objects' => ['u-1', 'u-2']], 'refused' => $refused]
		);

		$response = $this->creation->createFrom(['u-1', 'u-2', 'u-3']);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(
			['uuid' => 'l-1', 'status' => 'in_review', 'entryCount' => 2, 'refused' => $refused],
			$response->getData()
		);
	}

	/**
	 * A list without uuid, status or objects still answers, with nulls and a zero count.
	 *
	 * @return void
	 */
	public function testSparseListAnswersNullsAndZero(): void {
		$this->creator->method('createFor')->willReturn(['list' => [], 'refused' => []]);

		$this->assertSame(
			['uuid' => null, 'status' => null, 'entryCount' => 0, 'refused' => []],
			$this->creation->createFrom(['u-1'])->getData()
		);
	}

	/**
	 * When every object was refused, no list exists: 422 with the refusals.
	 *
	 * @return void
	 */
	public function testAllRefusedIsA422(): void {
		$refused = [['uuid' => 'u-1', 'reason' => 'not yet due']];
		$this->creator->method('createFor')->willReturn(['list' => null, 'refused' => $refused]);

		$response = $this->creation->createFrom(['u-1']);

		$this->assertSame(422, $response->getStatus());
		$this->assertSame(
			['error' => 'None of the objects may be destroyed now, so no list was created.', 'refused' => $refused],
			$response->getData()
		);
	}

	/**
	 * An unconfigured instance (the creator throws) is a 409 with `configured: false`.
	 *
	 * @return void
	 */
	public function testUnconfiguredIsA409(): void {
		$this->creator->method('createFor')->willThrowException(new InvalidArgumentException('No destruction register configured'));

		$response = $this->creation->createFrom(['u-1']);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['error' => 'No destruction register configured', 'configured' => false], $response->getData());
	}
}
