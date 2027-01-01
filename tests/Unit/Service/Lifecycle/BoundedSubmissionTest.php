<?php

/**
 * Tests for BoundedSubmission: a submission keeps the declared inputs it is bounded by.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\BoundedSubmission;
use OCA\OpenRegister\Service\Lifecycle\TransitionSubmission;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\BoundedSubmission::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\TransitionSubmission::class)]
final class BoundedSubmissionTest extends TestCase {
	public function testTheSubmissionTravelsWithTheInputsThatBoundIt(): void {
		$submission = new TransitionSubmission(action: 'close', data: ['reason' => 'done']);
		$inputs     = [['field' => 'reason', 'required' => true]];

		$bounded = new BoundedSubmission(inputs: $inputs, submission: $submission);

		self::assertSame(expected: $inputs, actual: $bounded->inputs);
		self::assertSame(expected: $submission, actual: $bounded->submission);
	}
}
