<?php

/**
 * Tail tests for PersonRegisterRun: a PERSON detection with no letters or digits.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/person-aware-detection/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Service\Anonymisation\PersonRegisterNames;
use OCA\OpenRegister\Service\Anonymisation\PersonRegisterRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A name that normalises to nothing is returned untouched and not looked up.
 */
#[CoversClass(PersonRegisterRun::class)]
#[CoversClass(PersonRegisterNames::class)]
final class PersonRegisterRunTailTest extends TestCase {

	/**
	 * Punctuation only: no lookup, no uncertainty flag, the detection as given.
	 *
	 * @return void
	 */
	public function testANameOfOnlyPunctuationIsLeftAlone(): void {
		$run = new PersonRegisterRun(register: 'personen', purpose: 'test', boost: 0.2, names: new PersonRegisterNames(persons: ['jan' => true], places: ['utrecht' => true]));
		$detected = ['type' => 'PERSON', 'value' => ' -- !! ', 'confidence' => 0.5];

		$this->assertSame($detected, $run->apply($detected));
		$this->assertSame(0, $run->summary()['lookups']);
	}//end testANameOfOnlyPunctuationIsLeftAlone()
}//end class
