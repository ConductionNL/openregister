<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\V1ChainVerificationRun;
use PHPUnit\Framework\TestCase;

/**
 * The verdict of one v1 audit chain verification: valid unless a break was found,
 * with what was verified, skipped and purged.
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */
final class V1ChainVerificationRunTest extends TestCase {

	public function testAFreshRunIsAValidEmptyVerdict(): void {
		$this->assertSame(
			['valid' => true, 'entriesVerified' => 0, 'brokenAt' => null, 'skippedNullHashes' => 0, 'purgedTombstones' => 0],
			(new V1ChainVerificationRun())->verdict()
		);
	}//end testAFreshRunIsAValidEmptyVerdict()

	public function testABreakMakesTheVerdictInvalidAndNamesTheRow(): void {
		$run = new V1ChainVerificationRun();
		$run->entriesVerified = 41;
		$run->skippedNullHashes = 3;
		$run->purgedTombstones = 2;
		$run->brokenAt = 42;

		$this->assertSame(
			['valid' => false, 'entriesVerified' => 41, 'brokenAt' => 42, 'skippedNullHashes' => 3, 'purgedTombstones' => 2],
			$run->verdict()
		);
	}//end testABreakMakesTheVerdictInvalidAndNamesTheRow()

	public function testABreakAtTheFirstRowIsStillABreak(): void {
		$run = new V1ChainVerificationRun();
		$run->brokenAt = 0;
		$this->assertFalse($run->verdict()['valid']);
	}//end testABreakAtTheFirstRowIsStillABreak()
}//end class
