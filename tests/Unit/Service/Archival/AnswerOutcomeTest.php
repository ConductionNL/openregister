<?php

/**
 * Unit tests for AnswerOutcome.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\AnswerOutcome;
use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * An answer's outcome reaches the recorded decision, and its defaults record nothing extra.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Archival\AnswerOutcome::class)]
#[CoversClass(\OCA\OpenRegister\Service\Archival\DestructionReviewService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Archival\ReviewerAnswer::class)]
final class AnswerOutcomeTest extends TestCase {

	private const CONFLICT = ['object' => 'linked-1', 'retainedUntil' => '2040-01-01'];

	/**
	 * An outcome without arguments names no transfer list and overrides no conflict.
	 *
	 * @return void
	 */
	public function testTheDefaultOutcomeIsEmpty(): void {
		$outcome = new AnswerOutcome();

		$this->assertNull($outcome->transferRef);
		$this->assertSame([], $outcome->overriddenConflicts);
	}//end testTheDefaultOutcomeIsEmpty()

	/**
	 * A destroy over acknowledged conflicts records them, re-indexed, on its decision.
	 *
	 * @return void
	 */
	public function testADestroyRecordsTheConflictsItOverrides(): void {
		$listData = (new DestructionReviewService())->recordAnswer(
			listData: $this->list(),
			entryUuid: 'obj-1',
			given: new ReviewerAnswer(answer: DestructionReviewService::ANSWER_DESTROY, reason: 'Termijn verstreken', reviewer: 'els'),
			outcome: new AnswerOutcome(overriddenConflicts: [7 => self::CONFLICT])
		);

		$this->assertSame([self::CONFLICT], $listData['decisions'][0]['overriddenConflicts']);
		$this->assertArrayNotHasKey('transferListUuid', $listData['decisions'][0]);
	}//end testADestroyRecordsTheConflictsItOverrides()

	/**
	 * A retention records no overridden conflicts, even when some are passed.
	 *
	 * @return void
	 */
	public function testARetentionIgnoresOverriddenConflicts(): void {
		$listData = (new DestructionReviewService())->recordAnswer(
			listData: $this->list(),
			entryUuid: 'obj-1',
			given: new ReviewerAnswer(answer: DestructionReviewService::ANSWER_RETAIN, reason: 'Nog nodig', newDate: '2031-01-01', reviewer: 'els'),
			outcome: new AnswerOutcome(overriddenConflicts: [self::CONFLICT])
		);

		$this->assertArrayNotHasKey('overriddenConflicts', $listData['decisions'][0]);
	}//end testARetentionIgnoresOverriddenConflicts()

	/**
	 * A one-entry list assigned to reviewer els.
	 *
	 * @return array<string, mixed>
	 */
	private function list(): array {
		return [
			'status'  => 'in_review',
			'objects' => [['uuid' => 'obj-1', 'title' => 'Bezwaar 2019/114', 'reviewer' => 'els']],
		];
	}//end list()
}//end class
