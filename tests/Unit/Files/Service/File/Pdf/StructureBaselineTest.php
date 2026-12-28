<?php

/**
 * Unit tests for StructureBaseline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File\Pdf;

use OCA\OpenRegister\Files\Service\File\Pdf\StructureBaseline;
use PHPUnit\Framework\TestCase;

/**
 * The baseline keeps the option and the count it was given, the auto option included.
 */
class StructureBaselineTest extends TestCase {

	/**
	 * An explicit option and a count are kept as given.
	 *
	 * @return void
	 */
	public function testKeepsTheOptionAndTheCount(): void {
		$before = new StructureBaseline(rawOption: false, tagCountBefore: 7);

		$this->assertFalse(condition: $before->rawOption);
		$this->assertSame(expected: 7, actual: $before->tagCountBefore);
	}//end testKeepsTheOptionAndTheCount()

	/**
	 * The auto option stays null, distinct from an explicit false.
	 *
	 * @return void
	 */
	public function testTheAutoOptionStaysNull(): void {
		$before = new StructureBaseline(rawOption: null, tagCountBefore: 0);

		$this->assertNull(actual: $before->rawOption);
		$this->assertSame(expected: 0, actual: $before->tagCountBefore);
	}//end testTheAutoOptionStaysNull()
}//end class
