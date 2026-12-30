<?php

/**
 * Direct tests for BulkJobRefusal: a member a bulk job refused names the rule and applied nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\BulkJobMember;
use OCA\OpenRegister\Service\BulkJob\BulkJobRefusal;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\BulkJob\BulkJobRefusal::class)]
final class BulkJobRefusalTest extends TestCase {

	/**
	 * The refusal is a refused outcome with the rule as its reason, and not applied.
	 *
	 * @return void
	 */
	public function testRefusalOutcome(): void {
		$refusal = new BulkJobRefusal('status is locked');

		$this->assertSame(BulkJobMember::OUTCOME_REFUSED, $refusal->getOutcome());
		$this->assertSame('refused', $refusal->getOutcome());
		$this->assertSame('status is locked', $refusal->getReason());
		$this->assertFalse($refusal->isApplied());
	}
}
