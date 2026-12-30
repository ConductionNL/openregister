<?php

/**
 * Unit tests for AdoptAuditTombstoneLedger.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\AdoptAuditTombstoneLedger;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The repair step adopts the tombstone ledger once and reports how many it recorded.
 */
#[CoversClass(\OCA\OpenRegister\Repair\AdoptAuditTombstoneLedger::class)]
class AdoptAuditTombstoneLedgerTest extends TestCase {

	/**
	 * The step has a readable name.
	 *
	 * @return void
	 */
	public function testTheStepHasAName(): void {
		$step = new AdoptAuditTombstoneLedger(ledger: $this->createMock(AuditTombstoneLedgerInterface::class));

		self::assertSame('Take existing audit tombstones into the tombstone ledger', $step->getName());
	}//end testTheStepHasAName()

	/**
	 * An adopted ledger is left alone.
	 *
	 * @return void
	 */
	public function testAnAdoptedLedgerIsLeftAlone(): void {
		$ledger = $this->createMock(AuditTombstoneLedgerInterface::class);
		$ledger->method('isAdopted')->willReturn(true);
		$ledger->expects($this->never())->method('adopt');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('The audit tombstone ledger was adopted before; nothing to do');

		(new AdoptAuditTombstoneLedger(ledger: $ledger))->run($output);
	}//end testAnAdoptedLedgerIsLeftAlone()

	/**
	 * A ledger not yet adopted is adopted and the count reported.
	 *
	 * @return void
	 */
	public function testAFreshLedgerIsAdoptedAndTheCountReported(): void {
		$ledger = $this->createMock(AuditTombstoneLedgerInterface::class);
		$ledger->method('isAdopted')->willReturn(false);
		$ledger->expects($this->once())->method('adopt')->willReturn(4);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with(
			'Audit tombstone ledger adopted: 4 existing tombstone(s) recorded as pre-ledger. '
			. 'A tombstone without a ledger entry now fails audit chain verification.'
		);

		(new AdoptAuditTombstoneLedger(ledger: $ledger))->run($output);
	}//end testAFreshLedgerIsAdoptedAndTheCountReported()
}//end class
