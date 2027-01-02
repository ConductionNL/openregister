<?php

/**
 * Unit tests for ContactNameScorer.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\ContactNameScorer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The name scoring that ContactMatchingService uses for its name matches.
 */
#[CoversClass(ContactNameScorer::class)]
class ContactNameScorerTest extends TestCase {

	/**
	 * A scorer that treats properties containing "name" or "Naam" as name fields.
	 *
	 * @return ContactNameScorer
	 */
	private function scorer(): ContactNameScorer {
		return new ContactNameScorer(nameProperties: ['name', 'Naam']);
	}//end scorer()

	/**
	 * Parts of one character are dropped, the rest keep their order.
	 *
	 * @return void
	 */
	public function testPartsDropSingleCharactersAndKeepOrder(): void {
		$this->assertSame(['Jan', 'de', 'Vries'], $this->scorer()->parts(name: 'Jan J de Vries'));
		$this->assertSame([], $this->scorer()->parts(name: 'A B'));
	}//end testPartsDropSingleCharactersAndKeepOrder()

	/**
	 * Every part matched gives 0.7, fewer give 0.4.
	 *
	 * @return void
	 */
	public function testConfidenceIsHigherForAFullMatch(): void {
		$this->assertSame(0.7, $this->scorer()->confidence(matchedParts: 2, totalParts: 2));
		$this->assertSame(0.4, $this->scorer()->confidence(matchedParts: 1, totalParts: 2));
	}//end testConfidenceIsHigherForAFullMatch()

	/**
	 * Only string values of name-like properties count, case-insensitively on key and value.
	 *
	 * @return void
	 */
	public function testMatchedPartsLookOnlyInNameProperties(): void {
		$result = [
			'firstName'  => 'JAN',
			'achterNaam' => 'de Vries',
			'email'      => 'pietersen@example.org',
			'lastName'   => 42,
		];

		$this->assertSame(3, $this->scorer()->matchedParts(result: $result, nameParts: ['Jan', 'de', 'Vries']));
		$this->assertSame(1, $this->scorer()->matchedParts(result: $result, nameParts: ['Jan', 'Pietersen']));
		$this->assertSame(0, $this->scorer()->matchedParts(result: ['email' => 'jan@example.org'], nameParts: ['jan']));
	}//end testMatchedPartsLookOnlyInNameProperties()

	/**
	 * Without name patterns nothing matches.
	 *
	 * @return void
	 */
	public function testNoPatternsMeansNoMatches(): void {
		$scorer = new ContactNameScorer(nameProperties: []);

		$this->assertSame(0, $scorer->matchedParts(result: ['name' => 'Jan'], nameParts: ['Jan']));
	}//end testNoPatternsMeansNoMatches()
}//end class
