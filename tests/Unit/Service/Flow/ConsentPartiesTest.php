<?php

/**
 * Tests for ConsentParties: who declared a missing delegation grant, and who the run would act as.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\ConsentAsk;
use OCA\OpenRegister\Service\Flow\ConsentParties;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ConsentParties::class)]
#[CoversClass(ConsentAsk::class)]
final class ConsentPartiesTest extends TestCase {

	/**
	 * The parties keep the declaring principal and the acting identity apart, as given.
	 *
	 * @return void
	 */
	public function testItKeepsWhoDeclaredAndWhoItActsAs(): void {
		$parties = new ConsentParties(declaredBy: 'alice', runAs: 'mayor');

		$this->assertSame('alice', $parties->declaredBy);
		$this->assertSame('mayor', $parties->runAs);
	}//end testItKeepsWhoDeclaredAndWhoItActsAs()

	/**
	 * An ask carries the parties and the reason it was parked for.
	 *
	 * @return void
	 */
	public function testAnAskCarriesThePartiesAndTheReason(): void {
		$parties = new ConsentParties(declaredBy: 'alice', runAs: 'mayor');

		$ask = new ConsentAsk(parties: $parties, reason: 'pending');

		$this->assertSame($parties, $ask->parties);
		$this->assertSame('pending', $ask->reason);
	}//end testAnAskCarriesThePartiesAndTheReason()
}//end class
