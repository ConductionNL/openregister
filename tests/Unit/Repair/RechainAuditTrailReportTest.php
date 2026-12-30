<?php

/**
 * The texts the audit re-chain repair step reports: an intact chain, a broken one, and the refusal.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\RechainAuditTrailForFlowAttribution;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private static report helpers; RechainAuditTrailForFlowAttributionTest covers run().
 */
class RechainAuditTrailReportTest extends TestCase {

	/**
	 * An intact v1 chain is reported with its row and tombstone counts.
	 *
	 * @return void
	 */
	public function testAnIntactChainNamesItsRowsAndTombstones(): void {
		$message = self::invoke(
			'intactMessage',
			['valid' => true, 'brokenAt' => null, 'entriesVerified' => 12, 'purgedTombstones' => 3]
		);

		$this->assertSame('Audit chain verified intact under seed v1 (12 row(s), 3 tombstone(s)). Re-sealing under v2.', $message);
	}//end testAnIntactChainNamesItsRowsAndTombstones()

	/**
	 * A broken v1 chain names the first broken row, the rows verified and the app-config key holding the verdict.
	 *
	 * @return void
	 */
	public function testABrokenChainNamesTheBreakAndWhereTheVerdictIsKept(): void {
		$message = self::invoke(
			'brokenMessage',
			['valid' => false, 'brokenAt' => 41, 'entriesVerified' => 40, 'purgedTombstones' => 0]
		);

		$this->assertStringStartsWith(
			'The audit chain did NOT verify under seed v1 before re-sealing (first break at row id 41, 40 row(s) verified). ',
			$message
		);
		$this->assertStringContainsString('recorded under app-config `' . RechainAuditTrailForFlowAttribution::VERDICT_KEY . '`', $message);
		$this->assertStringEndsWith('Investigate using the stored verdict.', $message);
	}//end testABrokenChainNamesTheBreakAndWhereTheVerdictIsKept()

	/**
	 * The refusal says nothing was re-chained and how to retry.
	 *
	 * @return void
	 */
	public function testTheRefusalSaysWhyAndHowToRetry(): void {
		$warnings = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('warning')->willReturnCallback(
			static function (string $message) use (&$warnings): void {
				$warnings[] = $message;
			}
		);

		(new ReflectionMethod(RechainAuditTrailForFlowAttribution::class, 'refuseUnrecorded'))->invoke(null, $output);

		$this->assertCount(1, $warnings);
		$this->assertStringStartsWith('REFUSING to re-chain: the pre-verification verdict could not be stored. ', $warnings[0]);
		$this->assertStringEndsWith('re-run `occ maintenance:repair`.', $warnings[0]);
	}//end testTheRefusalSaysWhyAndHowToRetry()

	/**
	 * Call one private static message helper.
	 *
	 * @param string               $method  The helper.
	 * @param array<string, mixed> $verdict The verdict it reports.
	 *
	 * @return string
	 */
	private static function invoke(string $method, array $verdict): string {
		return (string)(new ReflectionMethod(RechainAuditTrailForFlowAttribution::class, $method))->invoke(null, $verdict);
	}//end invoke()
}//end class
