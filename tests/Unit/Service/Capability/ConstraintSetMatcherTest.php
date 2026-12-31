<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Capability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of a capability helper (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Capability;

use OCA\OpenRegister\Service\Capability\ConstraintSetMatcher;
use PHPUnit\Framework\TestCase;

/**
 * A call conforms to a constraint set when every constrained argument is
 * present and, read as text, one of its allowed values.
 */
class ConstraintSetMatcherTest extends TestCase {

	/**
	 * A set that only lets the register "zaken" and an archived flag of false through.
	 *
	 * @var array<string, array{mode: string, values: string[]}>
	 */
	private const SET = [
		'register' => ['mode' => 'allow', 'values' => ['zaken', '12']],
		'archived' => ['mode' => 'allow', 'values' => ['false', '']],
	];

	/**
	 * Allowed values, given as text, number, boolean or null, conform.
	 *
	 * @return void
	 */
	public function testConformingArgumentsAreNoViolation(): void {
		$matcher = new ConstraintSetMatcher();

		$this->assertNull(actual: $matcher->violation(set: self::SET, arguments: ['register' => 'zaken', 'archived' => false, 'other' => 'x']));
		$this->assertNull(actual: $matcher->violation(set: self::SET, arguments: ['register' => 12, 'archived' => null]));
		$this->assertNull(actual: $matcher->violation(set: [], arguments: []));
	}//end testConformingArgumentsAreNoViolation()

	/**
	 * The first argument outside its values is named with its constraint.
	 *
	 * @return void
	 */
	public function testAValueOutsideTheSetIsTheViolation(): void {
		$violation = (new ConstraintSetMatcher())->violation(set: self::SET, arguments: ['register' => 'zaken', 'archived' => true]);

		$this->assertSame(expected: ['argument' => 'archived', 'mode' => 'allow', 'values' => ['false', '']], actual: $violation);
	}//end testAValueOutsideTheSetIsTheViolation()

	/**
	 * A constrained argument that is missing is a violation.
	 *
	 * @return void
	 */
	public function testAMissingArgumentIsAViolation(): void {
		$violation = (new ConstraintSetMatcher())->violation(set: self::SET, arguments: ['archived' => false]);

		$this->assertSame(expected: 'register', actual: $violation['argument'] ?? null);
	}//end testAMissingArgumentIsAViolation()

	/**
	 * A list or object never conforms, even when its text would.
	 *
	 * @return void
	 */
	public function testANonScalarValueIsAViolation(): void {
		$violation = (new ConstraintSetMatcher())->violation(set: self::SET, arguments: ['register' => ['zaken'], 'archived' => false]);

		$this->assertSame(expected: 'register', actual: $violation['argument'] ?? null);
	}//end testANonScalarValueIsAViolation()

	/**
	 * Matching is strict on text: "Zaken" is not "zaken".
	 *
	 * @return void
	 */
	public function testMatchingIsCaseSensitive(): void {
		$violation = (new ConstraintSetMatcher())->violation(set: self::SET, arguments: ['register' => 'Zaken', 'archived' => false]);

		$this->assertSame(expected: 'register', actual: $violation['argument'] ?? null);
	}//end testMatchingIsCaseSensitive()
}//end class
