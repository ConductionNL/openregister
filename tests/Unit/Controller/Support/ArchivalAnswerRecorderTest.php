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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerCarrier;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerChecks;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerRecorder;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerRequest;
use OCA\OpenRegister\Controller\Support\ArchivalOverriddenAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewEntry;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\LinkConflictsNotAcknowledgedException;
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use RuntimeException;

/**
 * A reviewer's answer is checked for acknowledged conflicts, carried out, saved on the list and audited.
 */
#[CoversClass(ArchivalAnswerRecorder::class)]
#[UsesClass(ArchivalAccess::class)]
#[UsesClass(ArchivalAnswerCarrier::class)]
#[UsesClass(ArchivalAnswerChecks::class)]
#[UsesClass(ArchivalAnswerRequest::class)]
#[UsesClass(ArchivalOverriddenAnswer::class)]
#[UsesClass(ArchivalReviewAnswer::class)]
#[UsesClass(ArchivalReviewEntry::class)]
#[UsesClass(ReviewerAnswer::class)]
final class ArchivalAnswerRecorderTest extends ArchivalSupportTestCase {

	/**
	 * The list the answer lands on.
	 *
	 * @var ObjectEntity
	 */
	private ObjectEntity $list;

	/**
	 * Make the list and let the review service turn answers into reviewer answers.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->list = self::listObject(uuid: 'dl-1', listData: []);
		$this->reviews->method('reviewerAnswer')->willReturnCallback(
			static fn (string $answer, string $reason, ?string $newDate, ?string $reviewer): ReviewerAnswer => new ReviewerAnswer(
				answer: $answer,
				reason: $reason,
				newDate: $newDate,
				reviewer: $reviewer
			)
		);
	}//end setUp()

	/**
	 * Record an answer by els on entry e-1.
	 *
	 * @param string                    $answer       The answer.
	 * @param ArchivalAnswerRequest|JSONResponse|null $asked The request as read, or null for the answer above.
	 *
	 * @return JSONResponse
	 */
	private function record(string $answer='retain', ArchivalAnswerRequest|JSONResponse|null $asked=null): JSONResponse {
		$recorder = new ArchivalAnswerRecorder(access: $this->access(), services: $this->services());
		$asked  ??= new ArchivalAnswerRequest(
			answer: new ArchivalReviewAnswer(answer: $answer, reason: 'kept for research', newDate: null, reviewer: 'els'),
			acknowledged: true
		);
		return $recorder->record(
			target: new ArchivalReviewEntry(list: $this->list, entryId: 'e-1', listData: ['decisions' => []]),
			asked: $asked
		);
	}//end record()

	/**
	 * A refusal from reading the answer is passed back untouched.
	 *
	 * @return void
	 */
	public function testARefusedReadIsPassedBack(): void {
		$refusal = new JSONResponse(data: ['error' => 'bad answer'], statusCode: Http::STATUS_BAD_REQUEST);
		$this->lists->expects($this->never())->method('save');

		$this->assertSame($refusal, $this->record(asked: $refusal));
		$this->assertSame([], $this->audited);
	}//end testARefusedReadIsPassedBack()

	/**
	 * Unacknowledged link conflicts are a 422 before the outcome is applied.
	 *
	 * @return void
	 */
	public function testUnacknowledgedConflictsAreA422(): void {
		$this->reviews->method('assertConflictsAcknowledged')
			->willThrowException(new LinkConflictsNotAcknowledgedException(conflicts: [['uuid' => 'x']], truncated: false));
		$this->outcomes->expects($this->never())->method('apply');
		$this->lists->expects($this->never())->method('save');

		$response = $this->record(answer: 'destroy');

		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame([], $this->audited);
	}//end testUnacknowledgedConflictsAreA422()

	/**
	 * An answer that cannot be carried out is answered as the carrier says; nothing is saved.
	 *
	 * @return void
	 */
	public function testAFailedOutcomeIsNotSaved(): void {
		$this->reviews->method('assertConflictsAcknowledged')->willReturn([]);
		$this->outcomes->method('apply')->willThrowException(new RuntimeException('transfer down'));
		$this->lists->expects($this->never())->method('save');

		$response = $this->record();

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['error' => 'transfer down'], $response->getData());
		$this->assertSame([], $this->audited);
	}//end testAFailedOutcomeIsNotSaved()

	/**
	 * A carried-out destroy is saved, audited with the overridden conflict count, and answered with the last decision.
	 *
	 * @return void
	 */
	public function testADestroyIsSavedAuditedAndAnswered(): void {
		$overridden = [['uuid' => 'link-1'], ['uuid' => 'link-2']];
		$this->reviews->expects($this->once())->method('assertConflictsAcknowledged')
			->with('e-1', 'destroy', true)->willReturn($overridden);
		$this->outcomes->method('apply')->willReturn(null);
		$recorded = ['decisions' => [['entry' => 'e-0'], ['entry' => 'e-1', 'answer' => 'destroy']]];
		$this->reviews->expects($this->once())->method('recordAnswer')->willReturnCallback(
			function (array $listData, string $entryUuid, ReviewerAnswer $given, ?string $transferRef, array $overriddenConflicts) use (
				$overridden,
				$recorded
			): array {
				$this->assertSame('e-1', $entryUuid);
				$this->assertSame('destroy', $given->answer);
				$this->assertSame($overridden, $overriddenConflicts);
				return $recorded;
			}
		);
		$this->lists->expects($this->once())->method('save')->with($this->list, $recorded);
		$this->reviews->method('entry')->with($recorded, 'e-1')->willReturn(['uuid' => 'e-1', 'status' => 'decided']);

		$response = $this->record(answer: 'destroy');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['decision' => ['entry' => 'e-1', 'answer' => 'destroy'], 'entry' => ['uuid' => 'e-1', 'status' => 'decided']],
			$response->getData()
		);
		$this->assertCount(1, $this->audited);
		$this->assertSame('archival.review_decided', $this->audited[0]->action);
		$this->assertSame($this->list, $this->audited[0]->object);
		$this->assertSame(
			['entry' => 'e-1', 'answer' => 'destroy', 'reviewer' => 'els', 'overriddenConflicts' => 2],
			$this->audited[0]->context
		);
	}//end testADestroyIsSavedAuditedAndAnswered()

	/**
	 * A list without decisions answers a false decision, as end() of an empty list gives.
	 *
	 * @return void
	 */
	public function testDecidedAnswerWithoutDecisions(): void {
		$this->reviews->method('entry')->willReturn(null);

		$response = (new ArchivalAnswerRecorder(access: $this->access(), services: $this->services()))->decidedAnswer(listData: [], entryId: 'e-9');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['decision' => false, 'entry' => null], $response->getData());
	}//end testDecidedAnswerWithoutDecisions()
}//end class
