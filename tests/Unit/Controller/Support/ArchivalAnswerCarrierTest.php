<?php

/**
 * Unit tests for ArchivalAnswerCarrier.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerCarrier;
use OCA\OpenRegister\Controller\Support\ArchivalOverriddenAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewEntry;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\AnswerOutcome;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * The carrier records an answer with what carrying it out led to.
 *
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Controller\Support\ArchivalAnswerCarrier::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalOverriddenAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ArchivalReviewEntry::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ReviewerAnswer::class)]
final class ArchivalAnswerCarrierTest extends TestCase {

	private const CONFLICT = ['object' => 'linked-1', 'retainedUntil' => '2040-01-01'];

	/**
	 * The transfer list the outcome returns and the overridden conflicts reach recordAnswer as one AnswerOutcome.
	 *
	 * @return void
	 */
	public function testTheTransferListAndTheOverriddenConflictsAreRecorded(): void {
		$given = new ReviewerAnswer(answer: 'destroy', reason: 'Termijn verstreken', reviewer: 'els');
		$reviews = $this->createMock(DestructionReviewServiceInterface::class);
		$reviews->method('reviewerAnswer')->with('destroy', 'Termijn verstreken', null, 'els')->willReturn($given);
		$reviews->expects($this->once())->method('recordAnswer')
			->with(
				['objects' => []],
				'obj-1',
				$given,
				$this->callback(
					static fn (AnswerOutcome $outcome): bool => $outcome->transferRef === 'tl-9' && $outcome->overriddenConflicts === [self::CONFLICT]
				)
			)
			->willReturn(['recorded' => true]);
		$outcomes = $this->createMock(ReviewOutcomeServiceInterface::class);
		$outcomes->expects($this->once())->method('apply')->with('obj-1', $given)->willReturn('tl-9');

		$result = $this->carrier(reviews: $reviews, outcomes: $outcomes)->carryOutAnswer(target: $this->target(), given: $this->answer());

		$this->assertSame(['recorded' => true], $result);
	}//end testTheTransferListAndTheOverriddenConflictsAreRecorded()

	/**
	 * An answer the review service refuses is a 400, and nothing is carried out.
	 *
	 * @return void
	 */
	public function testARefusedAnswerIsABadRequest(): void {
		$reviews = $this->createMock(DestructionReviewServiceInterface::class);
		$reviews->method('reviewerAnswer')->willThrowException(new InvalidArgumentException('A reason is required'));
		$reviews->expects($this->never())->method('recordAnswer');
		$outcomes = $this->createMock(ReviewOutcomeServiceInterface::class);
		$outcomes->expects($this->never())->method('apply');

		$result = $this->carrier(reviews: $reviews, outcomes: $outcomes)->carryOutAnswer(target: $this->target(), given: $this->answer());

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(400, $result->getStatus());
		$this->assertSame(['error' => 'A reason is required'], $result->getData());
	}//end testARefusedAnswerIsABadRequest()

	/**
	 * A carrier over the given services, built without the controller's service bundle.
	 *
	 * @param DestructionReviewServiceInterface $reviews  The review service.
	 * @param ReviewOutcomeServiceInterface     $outcomes The outcome service.
	 *
	 * @return ArchivalAnswerCarrier The carrier.
	 */
	private function carrier(DestructionReviewServiceInterface $reviews, ReviewOutcomeServiceInterface $outcomes): ArchivalAnswerCarrier {
		$carrier = (new ReflectionClass(ArchivalAnswerCarrier::class))->newInstanceWithoutConstructor();
		$logger  = $this->createMock(LoggerInterface::class);
		\Closure::bind(
			function () use ($reviews, $outcomes, $logger): void {
				$this->reviews  = $reviews;
				$this->outcomes = $outcomes;
				$this->logger   = $logger;
			},
			$carrier,
			ArchivalAnswerCarrier::class
		)();

		return $carrier;
	}//end carrier()

	/**
	 * The entry obj-1 of an empty list.
	 *
	 * @return ArchivalReviewEntry The entry.
	 */
	private function target(): ArchivalReviewEntry {
		return new ArchivalReviewEntry(list: new ObjectEntity(), entryId: 'obj-1', listData: ['objects' => []]);
	}//end target()

	/**
	 * A destroy by els that overrides one link conflict.
	 *
	 * @return ArchivalOverriddenAnswer The answer.
	 */
	private function answer(): ArchivalOverriddenAnswer {
		return new ArchivalOverriddenAnswer(
			answer: new ArchivalReviewAnswer(answer: 'destroy', reason: 'Termijn verstreken', newDate: null, reviewer: 'els'),
			overridden: [self::CONFLICT]
		);
	}//end answer()
}//end class
