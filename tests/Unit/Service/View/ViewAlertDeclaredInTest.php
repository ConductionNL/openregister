<?php

/**
 * Unit test for ViewAlert::declaredIn: what a request body says about a view's alert.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\View
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\View;

use OCA\OpenRegister\Exception\InvalidViewAlertException;
use OCA\OpenRegister\Service\View\ViewAlert;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\View\ViewAlert::class)]
#[UsesClass(\OCA\OpenRegister\Exception\InvalidViewAlertException::class)]
class ViewAlertDeclaredInTest extends TestCase {

	/**
	 * A body without an alert key leaves the alert as it is.
	 *
	 * @return void
	 */
	public function testNoAlertKeyMeansNoChange(): void {
		$this->assertNull(ViewAlert::declaredIn(body: ['name' => 'x']));
	}//end testNoAlertKeyMeansNoChange()

	/**
	 * Null, an empty string and an empty list each clear the alert.
	 *
	 * @return void
	 */
	public function testAnEmptyAlertClearsIt(): void {
		foreach ([null, '', []] as $empty) {
			$this->assertSame([], ViewAlert::declaredIn(body: ['alert' => $empty]));
		}
	}//end testAnEmptyAlertClearsIt()

	/**
	 * An object comes back as declared.
	 *
	 * @return void
	 */
	public function testAnObjectIsReturned(): void {
		$alert = ['operator' => 'gte', 'threshold' => 5];
		$this->assertSame($alert, ViewAlert::declaredIn(body: ['alert' => $alert]));
	}//end testAnObjectIsReturned()

	/**
	 * A scalar that is not empty, the string "0" and the number 0 included, is refused.
	 *
	 * @return void
	 */
	public function testANonEmptyScalarIsRefused(): void {
		foreach (['0', 0, false, 'high'] as $scalar) {
			try {
				ViewAlert::declaredIn(body: ['alert' => $scalar]);
				$this->fail('A scalar alert was accepted: '.var_export($scalar, true));
			} catch (InvalidViewAlertException $refused) {
				$this->assertStringContainsString('an alert is an object', $refused->getMessage());
			}
		}
	}//end testANonEmptyScalarIsRefused()
}//end class
