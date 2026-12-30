<?php

/**
 * Unit tests for {@see \OCA\OpenRegister\Service\Flow\UnreadableDelegationVerdict}.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictInterface;
use OCA\OpenRegister\Service\Delegation\DelegationRefused;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use OCA\OpenRegister\Service\Flow\UnreadableDelegationVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The verdict Flows builds when the delegation store cannot be reached refuses,
 * says why, and never invites a consent request.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
#[CoversClass(UnreadableDelegationVerdict::class)]
#[UsesClass(DelegationRefused::class)]
class UnreadableDelegationVerdictTest extends TestCase {

	/**
	 * It refuses with reason "unreadable" and carries the detail it was given.
	 *
	 * @return void
	 */
	public function testItRefusesAsUnreadableWithTheGivenDetail(): void {
		$verdict = new UnreadableDelegationVerdict(detail: 'The delegation store could not be reached.');

		$this->assertInstanceOf(expected: DelegationVerdictInterface::class, actual: $verdict);
		$this->assertFalse(condition: $verdict->permitted());
		$this->assertSame(expected: 'unreadable', actual: $verdict->reason());
		$this->assertSame(expected: DelegationVerdict::REASON_UNREADABLE, actual: $verdict->reason());
		$this->assertSame(expected: 'The delegation store could not be reached.', actual: $verdict->detail());
		$this->assertFalse(condition: $verdict->mayRequestConsent());

	}//end testItRefusesAsUnreadableWithTheGivenDetail()

	/**
	 * A refusal built from it names both parties and its detail, as one built from Core's verdict does.
	 *
	 * @return void
	 */
	public function testARefusalCarriesIt(): void {
		$verdict = new UnreadableDelegationVerdict(detail: 'The delegation store did not answer.');
		$refused = new DelegationRefused(principal: 'bot', actingAs: 'alice', verdict: $verdict);

		$this->assertSame(expected: 'Refusing to act as "alice" on behalf of "bot": The delegation store did not answer.', actual: $refused->getMessage());
		$this->assertSame(expected: $verdict, actual: $refused->getVerdict());
		$this->assertFalse(condition: $refused->mayRequestConsent());

	}//end testARefusalCarriesIt()
}//end class
