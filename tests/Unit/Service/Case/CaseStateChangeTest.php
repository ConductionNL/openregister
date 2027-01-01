<?php

/**
 * A case's move from one state to another.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use Error;
use OCA\OpenRegister\Service\Case\CaseStateChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * CaseStateChange names the state a case left and the state it entered, and never changes.
 */
#[CoversClass(CaseStateChange::class)]
final class CaseStateChangeTest extends TestCase {

	/**
	 * The from and to states are read back exactly as given.
	 *
	 * @return void
	 */
	public function testItCarriesTheFromAndToStates(): void {
		$change = new CaseStateChange(from: 'open', to: 'in-progress');

		$this->assertSame(expected: 'open', actual: $change->from);
		$this->assertSame(expected: 'in-progress', actual: $change->to);
	}//end testItCarriesTheFromAndToStates()

	/**
	 * The two states are kept apart, so swapping the arguments swaps the values.
	 *
	 * @return void
	 */
	public function testFromAndToAreNotInterchangeable(): void {
		$forward  = new CaseStateChange(from: 'open', to: 'closed');
		$backward = new CaseStateChange(from: 'closed', to: 'open');

		$this->assertNotEquals(expected: $forward, actual: $backward);
		$this->assertSame(expected: $forward->from, actual: $backward->to);
	}//end testFromAndToAreNotInterchangeable()

	/**
	 * A change cannot be edited after it was recorded.
	 *
	 * @return void
	 */
	public function testItCannotBeChanged(): void {
		$change = new CaseStateChange(from: 'open', to: 'closed');

		$this->expectException(exception: Error::class);
		$change->to = 'open';
	}//end testItCannotBeChanged()
}//end class
