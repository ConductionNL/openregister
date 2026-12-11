<?php

/**
 * Tail tests for DestructionReviewService::countByReviewer().
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An entry without a named reviewer is not counted for anyone.
 */
#[CoversClass(DestructionReviewService::class)]
final class DestructionReviewServiceTailTest extends TestCase {

	/**
	 * Missing, empty and non-string reviewers are skipped.
	 *
	 * @return void
	 */
	public function testEntriesWithoutAReviewerAreNotCounted(): void {
		$this->assertSame(
			['anna' => 2, 'bob' => 1],
			(new DestructionReviewService())->countByReviewer(
				[['reviewer' => 'anna'], [], ['reviewer' => ''], ['reviewer' => 7], ['reviewer' => 'bob'], ['reviewer' => 'anna']]
			)
		);
	}//end testEntriesWithoutAReviewerAreNotCounted()
}//end class
