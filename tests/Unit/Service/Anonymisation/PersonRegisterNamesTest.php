<?php

/**
 * Unit tests for PersonRegisterNames: the persons and place name sets of one detection run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/person-aware-detection/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\PersonRegisterNames;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A name is a person only when the persons set holds it exactly; a place match also covers the start of a word.
 */
#[CoversClass(PersonRegisterNames::class)]
final class PersonRegisterNamesTest extends TestCase {

	/**
	 * Only an exact normalised name from the persons set is a person.
	 *
	 * @return void
	 */
	public function testAPersonIsAnExactNameFromThePersonsSet(): void {
		$names = new PersonRegisterNames(persons: ['jan de vries' => true], places: ['utrecht' => true]);

		$this->assertTrue($names->isPerson('jan de vries'));
		$this->assertFalse($names->isPerson('jan'));
		$this->assertFalse($names->isPerson('utrecht'));
	}//end testAPersonIsAnExactNameFromThePersonsSet()

	/**
	 * A place matches whole, or as the words a longer place name starts with at a word boundary.
	 *
	 * @return void
	 */
	public function testAPlaceNameMatchesWholeOrAtTheStartOfAWord(): void {
		$names = new PersonRegisterNames(places: ['willem de zwijgerlaan' => true]);

		$this->assertTrue($names->inPlaceName('willem de zwijgerlaan'));
		$this->assertTrue($names->inPlaceName('willem de zwijger'));
		$this->assertTrue($names->inPlaceName('zwijgerlaan'));
		$this->assertFalse($names->inPlaceName('illem'));
		$this->assertFalse($names->inPlaceName('jan'));
	}//end testAPlaceNameMatchesWholeOrAtTheStartOfAWord()

	/**
	 * Without registers no name is a person or a place.
	 *
	 * @return void
	 */
	public function testEmptySetsMatchNothing(): void {
		$names = new PersonRegisterNames();

		$this->assertFalse($names->isPerson('jan'));
		$this->assertFalse($names->inPlaceName('jan'));
	}//end testEmptySetsMatchNothing()
}//end class
