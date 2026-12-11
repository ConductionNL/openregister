<?php

/**
 * BrpMockRegisterTailTest: a mock person whose residence is not an address object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-person-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\BrpMockRegister;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tail branch of BrpMockRegister::haalCentraalShape().
 */
#[CoversClass(BrpMockRegister::class)]
class BrpMockRegisterTailTest extends TestCase {

	/**
	 * A residence that is not an array is shaped as an empty residence.
	 *
	 * @return void
	 */
	public function testAResidenceThatIsNotAnArrayIsEmpty(): void {
		$shaped = BrpMockRegister::haalCentraalShape(
			person: ['burgerservicenummer' => 999990019, 'geslachtsnaam' => 'Jansen', 'verblijfplaats' => 'Zuiddrecht']
		);

		$this->assertSame('999990019', $shaped['burgerservicenummer']);
		$this->assertSame(['geslachtsnaam' => 'Jansen'], $shaped['naam']);
		$this->assertSame([], $shaped['verblijfplaats']);
	}//end testAResidenceThatIsNotAnArrayIsEmpty()
}//end class
