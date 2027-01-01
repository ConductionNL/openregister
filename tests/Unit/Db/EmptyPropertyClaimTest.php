<?php

/**
 * Characterisation of the per-request claim of the property an empty write left out.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec exclude characterisation of an existing static hand-off between two save steps; no requirement owns it
 */
declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\EmptyPropertyClaim;
use PHPUnit\Framework\TestCase;

/**
 * A claim is held per uuid and consumed once.
 */
final class EmptyPropertyClaimTest extends TestCase {

	/**
	 * A held claim is returned once, then it is gone.
	 *
	 * @return void
	 */
	public function testAHeldClaimIsConsumedOnce(): void {
		EmptyPropertyClaim::hold(uuid: 'claim-test-1', property: 'tags');

		$this->assertSame(expected: 'tags', actual: EmptyPropertyClaim::consume(uuid: 'claim-test-1'));
		$this->assertNull(actual: EmptyPropertyClaim::consume(uuid: 'claim-test-1'));
	}//end testAHeldClaimIsConsumedOnce()

	/**
	 * Claims of different objects are kept apart, and a later hold replaces an earlier one.
	 *
	 * @return void
	 */
	public function testClaimsArePerUuidAndTheLastHoldWins(): void {
		EmptyPropertyClaim::hold(uuid: 'claim-test-2', property: 'a');
		EmptyPropertyClaim::hold(uuid: 'claim-test-3', property: 'b');
		EmptyPropertyClaim::hold(uuid: 'claim-test-2', property: 'c');

		$this->assertSame(expected: 'b', actual: EmptyPropertyClaim::consume(uuid: 'claim-test-3'));
		$this->assertSame(expected: 'c', actual: EmptyPropertyClaim::consume(uuid: 'claim-test-2'));
	}//end testClaimsArePerUuidAndTheLastHoldWins()

	/**
	 * Nothing held is null.
	 *
	 * @return void
	 */
	public function testNothingHeldIsNull(): void {
		$this->assertNull(actual: EmptyPropertyClaim::consume(uuid: 'claim-test-never'));
	}//end testNothingHeldIsNull()
}//end class
