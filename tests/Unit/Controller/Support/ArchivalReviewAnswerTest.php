<?php

/**
 * Unit tests for ArchivalReviewAnswer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A reviewer's answer as the request gave it: its validated form and its audit context.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
#[CoversClass(ArchivalReviewAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ReviewerAnswer::class)]
final class ArchivalReviewAnswerTest extends TestCase {
	/**
	 * The review service validates every part of the answer and its result is returned as is.
	 *
	 * @return void
	 */
	public function testValidatedByHandsEveryPartToTheReviewService(): void {
		$validated = new ReviewerAnswer(answer: 'retain', reason: 'still needed', newDate: '2030-01-01', reviewer: 'alice');
		$reviews = $this->createMock(DestructionReviewServiceInterface::class);
		$reviews->expects($this->once())->method('reviewerAnswer')
			->with('retain', 'still needed', '2030-01-01', 'alice')
			->willReturn($validated);

		$answer = new ArchivalReviewAnswer(answer: 'retain', reason: 'still needed', newDate: '2030-01-01', reviewer: 'alice');

		$this->assertSame($validated, $answer->validatedBy(reviews: $reviews));
	}//end testValidatedByHandsEveryPartToTheReviewService()

	/**
	 * An answer the review service refuses is passed on, so the caller can answer 400.
	 *
	 * @return void
	 */
	public function testARefusedAnswerIsPassedOn(): void {
		$reviews = $this->createMock(DestructionReviewServiceInterface::class);
		$reviews->method('reviewerAnswer')->willThrowException(new InvalidArgumentException('unknown answer'));

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('unknown answer');

		(new ArchivalReviewAnswer(answer: 'shred', reason: '', newDate: null, reviewer: 'bob'))->validatedBy(reviews: $reviews);
	}//end testARefusedAnswerIsPassedOn()

	/**
	 * Only a destroy counts the link conflicts it overrides in its audit context.
	 *
	 * @return void
	 */
	public function testOnlyADestroyCountsItsOverriddenConflicts(): void {
		$destroy = new ArchivalReviewAnswer(answer: DestructionReviewServiceInterface::ANSWER_DESTROY, reason: 'r', newDate: null, reviewer: 'alice');
		$retain = new ArchivalReviewAnswer(answer: 'retain', reason: 'r', newDate: null, reviewer: 'alice');

		$this->assertSame(
			['answer' => DestructionReviewServiceInterface::ANSWER_DESTROY, 'reviewer' => 'alice', 'overriddenConflicts' => 2],
			$destroy->decisionContext(overridden: [['a'], ['b']])
		);
		$this->assertSame(['answer' => 'retain', 'reviewer' => 'alice'], $retain->decisionContext(overridden: [['a']]));
	}//end testOnlyADestroyCountsItsOverriddenConflicts()
}//end class
