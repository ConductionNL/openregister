<?php

/**
 * Unit tests for the reads of {@see \OCA\OpenRegister\Service\Delegation\DelegationVerdict}.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Delegation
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

namespace OCA\OpenRegister\Tests\Unit\Service\Delegation;

use OCA\OpenRegister\Db\DelegationGrant;
use OCA\OpenRegister\Kernel\Contracts\Core\DelegationVerdictInterface;
use OCA\OpenRegister\Service\Delegation\DelegationVerdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * What Flows reads through DelegationVerdictInterface is what the verdict holds.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
#[CoversClass(DelegationVerdict::class)]
#[UsesClass(DelegationGrant::class)]
class DelegationVerdictReadsTest extends TestCase {

	/**
	 * A refusal reads as not permitted, with its own reason and detail.
	 *
	 * @return void
	 */
	public function testARefusalReadsAsRefused(): void {
		$verdict = DelegationVerdict::refused(reason: DelegationVerdict::REASON_PENDING, detail: 'alice has not answered yet.');

		$this->assertInstanceOf(DelegationVerdictInterface::class, $verdict);
		$this->assertFalse($verdict->permitted());
		$this->assertSame(DelegationVerdictInterface::REASON_PENDING, $verdict->reason());
		$this->assertSame('alice has not answered yet.', $verdict->detail());
		$this->assertSame($verdict->permitted, $verdict->permitted());
		$this->assertSame($verdict->reason, $verdict->reason());
		$this->assertSame($verdict->detail, $verdict->detail());

	}//end testARefusalReadsAsRefused()

	/**
	 * Acting as yourself reads as permitted, with reason "self".
	 *
	 * @return void
	 */
	public function testSelfReadsAsPermitted(): void {
		$verdict = DelegationVerdict::self();

		$this->assertTrue($verdict->permitted());
		$this->assertSame(DelegationVerdict::REASON_SELF, $verdict->reason());
		$this->assertStringContainsString('themselves', $verdict->detail());

	}//end testSelfReadsAsPermitted()

	/**
	 * A grant reads as permitted and names both parties in its detail.
	 *
	 * @return void
	 */
	public function testAGrantReadsAsPermitted(): void {
		$grant = new DelegationGrant();
		$grant->setPrincipal('bot');
		$grant->setActingAs('alice');

		$verdict = DelegationVerdict::granted($grant);

		$this->assertTrue($verdict->permitted());
		$this->assertSame(DelegationVerdict::REASON_GRANTED, $verdict->reason());
		$this->assertStringContainsString('"bot" may act as "alice"', $verdict->detail());

	}//end testAGrantReadsAsPermitted()

	/**
	 * The interface's reason codes are the verdict's own.
	 *
	 * @return void
	 */
	public function testTheInterfaceReasonsMatchTheVerdicts(): void {
		$this->assertSame(DelegationVerdict::REASON_PENDING, DelegationVerdictInterface::REASON_PENDING);
		$this->assertSame(DelegationVerdict::REASON_UNREADABLE, DelegationVerdictInterface::REASON_UNREADABLE);

	}//end testTheInterfaceReasonsMatchTheVerdicts()
}//end class
