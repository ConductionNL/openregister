<?php

/**
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\CoordinateString;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A coordinate string parses into pairs; one pair comes back flat.
 */
#[CoversClass(CoordinateString::class)]
class CoordinateStringTest extends TestCase {

	/**
	 * A blank string has no coordinates.
	 *
	 * @return void
	 */
	public function testABlankStringHasNoCoordinates(): void {
		$this->assertSame([], (new CoordinateString())->toArray(coordinates: '   '));
	}//end testABlankStringHasNoCoordinates()

	/**
	 * One pair comes back as that pair.
	 *
	 * @return void
	 */
	public function testOnePairComesBackFlat(): void {
		$this->assertSame(['52.1', '5.3'], (new CoordinateString())->toArray(coordinates: '52.1 5.3'));
	}//end testOnePairComesBackFlat()

	/**
	 * Several pairs come back as a list of pairs; an odd value ends as a pair of one.
	 *
	 * @return void
	 */
	public function testSeveralPairsComeBackAsAList(): void {
		$this->assertSame(
			[['1', '2'], ['3', '4'], ['5']],
			(new CoordinateString())->toArray(coordinates: '1 2 3 4 5')
		);
	}//end testSeveralPairsComeBackAsAList()
}//end class
