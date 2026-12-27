<?php

/**
 * Unit tests for ArchivalAnswerCarrier.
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
use OCA\OpenRegister\Controller\Support\ArchivalAnswerCarrier;
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
use OCA\OpenRegister\Controller\Support\ArchivalOverriddenAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewEntry;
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
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A reviewer's answer is applied to the entry and recorded on the list; a bad answer is a 400, a failure a logged 500.
 */
#[CoversClass(ArchivalAnswerCarrier::class)]
#[UsesClass(ArchivalControllerServices::class)]
#[UsesClass(ArchivalDecisions::class)]
#[UsesClass(ArchivalMappers::class)]
#[UsesClass(ArchivalNomination::class)]
#[UsesClass(ArchivalOverriddenAnswer::class)]
#[UsesClass(ArchivalReviewAnswer::class)]
#[UsesClass(ArchivalReviewEntry::class)]
#[UsesClass(ControllerSession::class)]
#[UsesClass(ReviewerAnswer::class)]
final class ArchivalAnswerCarrierTest extends TestCase {

	/**
	 * The review service.
	 *
	 * @var DestructionReviewServiceInterface&MockObject
	 */
	private DestructionReviewServiceInterface&MockObject $reviews;

	/**
	 * The outcome service.
	 *
	 * @var ReviewOutcomeServiceInterface&MockObject
	 */
	private ReviewOutcomeServiceInterface&MockObject $outcomes;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The class under test.
	 *
	 * @var ArchivalAnswerCarrier
	 */
	private ArchivalAnswerCarrier $carrier;

	/**
	 * Build the carrier over the archival services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->reviews = $this->createMock(DestructionReviewServiceInterface::class);
		$this->outcomes = $this->createMock(ReviewOutcomeServiceInterface::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->carrier = new ArchivalAnswerCarrier(
			new ArchivalControllerServices(
				session: new ControllerSession(
					userSession: $this->createMock(IUserSession::class),
					groupManager: $this->createMock(IGroupManager::class),
					logger: $this->logger
				),
				mappers: new ArchivalMappers(
					objectMapper: $this->createMock(MagicMapperInterface::class),
					lists: $this->createMock(DestructionListRepositoryInterface::class),
					auditMapper: $this->createMock(AuditTrailMapper::class),
					schemaMapper: $this->createMock(SchemaMapperInterface::class)
				),
				decisions: new ArchivalDecisions(
					destructionService: $this->createMock(DestructionServiceInterface::class),
					legalHoldService: $this->createMock(LegalHoldServiceInterface::class),
					reviews: $this->reviews,
					outcomes: $this->outcomes
				),
				nomination: new ArchivalNomination(
					nominations: $this->createMock(ArchivalNominationServiceInterface::class),
					creator: $this->createMock(DestructionListCreatorInterface::class)
				)
			)
		);
	}

	/**
	 * Carry out an `extend` answer by `anna` for entry `e-1`, with one overridden conflict.
	 *
	 * @return array|JSONResponse
	 */
	private function carry(): array|JSONResponse {
		return $this->carrier->carryOutAnswer(
			new ArchivalReviewEntry(list: new ObjectEntity(), entryId: 'e-1', listData: ['title' => 'List 4']),
			new ArchivalOverriddenAnswer(
				answer: new ArchivalReviewAnswer(answer: 'extend', reason: 'still needed', newDate: '2030-01-01', reviewer: 'anna'),
				overridden: ['c-9']
			)
		);
	}

	/**
	 * The answer is built from the reviewer's input, applied to the entry, and recorded with the transfer reference.
	 *
	 * @return void
	 */
	public function testTheAnswerIsAppliedThenRecorded(): void {
		$answer = new ReviewerAnswer('extend', 'still needed', '2030-01-01', 'anna');
		$this->reviews->expects($this->once())->method('reviewerAnswer')
			->with('extend', 'still needed', '2030-01-01', 'anna')->willReturn($answer);
		$this->outcomes->expects($this->once())->method('apply')->with('e-1', $answer)->willReturn('transfer-3');
		$this->reviews->expects($this->once())->method('recordAnswer')
			->with(['title' => 'List 4'], 'e-1', $answer, 'transfer-3', ['c-9'])
			->willReturn(['title' => 'List 4', 'answered' => 1]);

		$this->assertSame(['title' => 'List 4', 'answered' => 1], $this->carry());
	}

	/**
	 * An invalid answer is a 400 carrying the reason, and nothing is applied.
	 *
	 * @return void
	 */
	public function testAnInvalidAnswerIsA400(): void {
		$this->reviews->method('reviewerAnswer')->willThrowException(new InvalidArgumentException('a new date is required'));
		$this->outcomes->expects($this->never())->method('apply');
		$this->logger->expects($this->never())->method('error');

		$response = $this->carry();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'a new date is required'], $response->getData());
	}

	/**
	 * A failure while applying is logged and answered with a 500.
	 *
	 * @return void
	 */
	public function testAFailureIsALogged500(): void {
		$this->reviews->method('reviewerAnswer')->willReturn(new ReviewerAnswer('destroy', 'expired'));
		$this->outcomes->method('apply')->willThrowException(new RuntimeException('transfer failed'));
		$this->reviews->expects($this->never())->method('recordAnswer');
		$this->logger->expects($this->once())->method('error')
			->with('[ArchivalController] Review answer could not be carried out: transfer failed');

		$response = $this->carry();

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'transfer failed'], $response->getData());
	}
}
