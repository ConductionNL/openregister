<?php

/**
 * Unit tests for ArchivalAnswerRecorder.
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
use OCA\OpenRegister\Controller\Support\ArchivalAnswerCarrier;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerChecks;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerRecorder;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerRequest;
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalDecisions;
use OCA\OpenRegister\Controller\Support\ArchivalMappers;
use OCA\OpenRegister\Controller\Support\ArchivalNomination;
use OCA\OpenRegister\Controller\Support\ArchivalOverriddenAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewEntry;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Service\Archival\AnswerOutcome;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionListCreatorInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCA\OpenRegister\Service\Archival\LinkConflictsNotAcknowledgedException;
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

/**
 * A reviewer's answer is checked for acknowledged conflicts, carried out, saved on the list and audited;
 * every refusal on the way is answered as it is and nothing is saved.
 */
#[CoversClass(ArchivalAnswerRecorder::class)]
#[UsesClass(ArchivalAccess::class)]
#[UsesClass(ArchivalAnswerCarrier::class)]
#[UsesClass(ArchivalAnswerChecks::class)]
#[UsesClass(ArchivalAnswerRequest::class)]
#[UsesClass(ArchivalControllerServices::class)]
#[UsesClass(ArchivalDecisions::class)]
#[UsesClass(ArchivalMappers::class)]
#[UsesClass(ArchivalNomination::class)]
#[UsesClass(ArchivalOverriddenAnswer::class)]
#[UsesClass(ArchivalReviewAnswer::class)]
#[UsesClass(ArchivalReviewEntry::class)]
#[UsesClass(ControllerSession::class)]
#[UsesClass(LinkConflictsNotAcknowledgedException::class)]
#[UsesClass(ObjectAuditEvent::class)]
#[UsesClass(ReviewerAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalDestruction::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReview::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReviewOutcomes::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\AnswerOutcome::class)]
final class ArchivalAnswerRecorderTest extends TestCase {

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
	 * @var ArchivalAnswerRecorder
	 */
	private ArchivalAnswerRecorder $recorder;

	/**
	 * The list the answers are recorded on.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $list;

	/**
	 * Build the recorder over the archival services.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->lists = $this->createMock(DestructionListRepositoryInterface::class);
		$this->reviews = $this->createMock(DestructionReviewServiceInterface::class);
		$this->auditMapper = $this->createMock(AuditTrailMapper::class);
		$session = new ControllerSession(
			userSession: $this->createMock(IUserSession::class),
			groupManager: $this->createMock(IGroupManager::class),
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
		$this->recorder = new ArchivalAnswerRecorder(new ArchivalAccess($session, $mappers), $services);
		$this->list = new ObjectEntity();
		$this->list->setUuid('l-1');
		$this->reviews->method('reviewerAnswer')->willReturnCallback(
			static fn (string $answer, string $reason, ?string $newDate, ?string $reviewer): ReviewerAnswer => new ReviewerAnswer($answer, $reason, $newDate, $reviewer)
		);
	}

	/**
	 * The entry `e-1` of list `l-1`.
	 *
	 * @return ArchivalReviewEntry
	 */
	private function target(): ArchivalReviewEntry {
		return new ArchivalReviewEntry(list: $this->list, entryId: 'e-1', listData: ['objects' => [['uuid' => 'e-1']]]);
	}

	/**
	 * An answer by `anna`.
	 *
	 * @param string $answer The answer.
	 *
	 * @return ArchivalAnswerRequest
	 */
	private static function asked(string $answer): ArchivalAnswerRequest {
		return new ArchivalAnswerRequest(
			answer: new ArchivalReviewAnswer(answer: $answer, reason: 'past retention', newDate: null, reviewer: 'anna'),
			acknowledged: true
		);
	}

	/**
	 * A refusal from reading the request is answered unchanged and nothing is touched.
	 *
	 * @return void
	 */
	public function testEarlierRefusalIsPassedThrough(): void {
		$refusal = new JSONResponse(['error' => 'bad answer'], 400);
		$this->reviews->expects($this->never())->method('assertConflictsAcknowledged');
		$this->lists->expects($this->never())->method('save');

		$this->assertSame($refusal, $this->recorder->record($this->target(), $refusal));
	}

	/**
	 * A destroy over unacknowledged conflicts is a 422 with the conflicts, and nothing is carried out or saved.
	 *
	 * @return void
	 */
	public function testUnacknowledgedConflictsAreRefused(): void {
		$this->reviews->method('assertConflictsAcknowledged')
			->willThrowException(new LinkConflictsNotAcknowledgedException([['uuid' => 'z-1']], false));
		$this->reviews->expects($this->never())->method('recordAnswer');
		$this->lists->expects($this->never())->method('save');
		$this->auditMapper->expects($this->never())->method('recordObjectEvent');

		$response = $this->recorder->record($this->target(), self::asked('destroy'));

		$this->assertSame(422, $response->getStatus());
		$this->assertSame([['uuid' => 'z-1']], $response->getData()['linkConflicts']);
	}

	/**
	 * An answer the review service refuses is a 400, and nothing is saved or audited.
	 *
	 * @return void
	 */
	public function testRefusedAnswerIsNotSaved(): void {
		$this->reviews->method('assertConflictsAcknowledged')->willReturn([]);
		$this->reviews->method('recordAnswer')->willThrowException(new \InvalidArgumentException('Not your entry'));
		$this->lists->expects($this->never())->method('save');
		$this->auditMapper->expects($this->never())->method('recordObjectEvent');

		$response = $this->recorder->record($this->target(), self::asked('retain'));

		$this->assertSame([400, ['error' => 'Not your entry']], [$response->getStatus(), $response->getData()]);
	}

	/**
	 * A destroy over acknowledged conflicts is saved, audited with the overridden count, and answered
	 * with the last decision and the entry.
	 *
	 * @return void
	 */
	public function testDestroyIsSavedAuditedAndAnswered(): void {
		$overridden = [['uuid' => 'z-1'], ['uuid' => 'z-2']];
		$this->reviews->expects($this->once())->method('assertConflictsAcknowledged')
			->with('e-1', ['answer' => 'destroy', 'acknowledged' => true])->willReturn($overridden);
		$after = ['decisions' => [['answer' => 'first'], ['answer' => 'destroy', 'by' => 'anna']]];
		$this->reviews->expects($this->once())->method('recordAnswer')->with(
			['objects' => [['uuid' => 'e-1']]],
			'e-1',
			$this->isInstanceOf(ReviewerAnswer::class),
			new AnswerOutcome(transferRef: null, overriddenConflicts: $overridden)
		)->willReturn($after);
		$this->reviews->method('entry')->with($after, 'e-1')->willReturn(['uuid' => 'e-1', 'state' => 'answered']);
		$this->lists->expects($this->once())->method('save')->with($this->list, $after);
		$this->auditMapper->expects($this->once())->method('recordObjectEvent')->with(
			$this->callback(
				fn (ObjectAuditEvent $e): bool => $e->object === $this->list
					&& $e->action === 'archival.review_decided'
					&& $e->context === ['entry' => 'e-1', 'answer' => 'destroy', 'reviewer' => 'anna', 'overriddenConflicts' => 2]
			)
		);

		$response = $this->recorder->record($this->target(), self::asked('destroy'));

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(
			['decision' => ['answer' => 'destroy', 'by' => 'anna'], 'entry' => ['uuid' => 'e-1', 'state' => 'answered']],
			$response->getData()
		);
	}

	/**
	 * The decided answer of a list without decisions carries `false` as the decision.
	 *
	 * @return void
	 */
	public function testDecidedAnswerWithoutDecisions(): void {
		$this->reviews->method('entry')->willReturn(null);

		$this->assertSame(['decision' => false, 'entry' => null], $this->recorder->decidedAnswer([], 'e-1')->getData());
	}
}
