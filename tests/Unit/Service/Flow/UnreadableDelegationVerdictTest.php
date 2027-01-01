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

		$this->assertInstanceOf(DelegationVerdictInterface::class, $verdict);
		$this->assertFalse($verdict->permitted());
		$this->assertSame('unreadable', $verdict->reason());
		$this->assertSame(DelegationVerdict::REASON_UNREADABLE, $verdict->reason());
		$this->assertSame('The delegation store could not be reached.', $verdict->detail());
		$this->assertFalse($verdict->mayRequestConsent());

	}//end testItRefusesAsUnreadableWithTheGivenDetail()

	/**
	 * A refusal built from it names both parties and its detail, as one built from Core's verdict does.
	 *
	 * @return void
	 */
	public function testARefusalCarriesIt(): void {
		$verdict = new UnreadableDelegationVerdict(detail: 'The delegation store did not answer.');
		$refused = new DelegationRefused('bot', 'alice', $verdict);

		$this->assertSame('Refusing to act as "alice" on behalf of "bot": The delegation store did not answer.', $refused->getMessage());
		$this->assertSame($verdict, $refused->getVerdict());
		$this->assertFalse($refused->mayRequestConsent());

	}//end testARefusalCarriesIt()
}//end class
