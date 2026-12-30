<?php

/**
 * SubjectTextMatch: whether a text value holds a data subject, as a substring or a whole word.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject;

use OCA\OpenRegister\Service\Gdpr\Subject\SubjectTextMatch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pins SubjectTextMatch::holds() for both match modes.
 */
#[CoversClass(SubjectTextMatch::class)]
class SubjectTextMatchTest extends TestCase {

	/**
	 * Values and whether a whole-word match on `jan` holds them.
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function wholeWords(): array {
		return [
			'the word alone'           => ['Jan', true],
			'a word in a sentence'     => ['Bel Jan morgen', true],
			'an address beside a word' => ['Bel jan@example.nl terug', true],
			'inside a longer name'     => ['Janssen', false],
			'after a digit'            => ['2jan', false],
			'not there at all'         => ['Piet', false],
		];
	}//end wholeWords()

	/**
	 * A whole-word match needs no letter or digit right before or after the subject, in any case.
	 *
	 * @param string $value    The text value.
	 * @param bool   $expected Whether it holds `jan`.
	 *
	 * @return void
	 */
	#[DataProvider('wholeWords')]
	public function testAWholeWordStandsAlone(string $value, bool $expected): void {
		$this->assertSame($expected, (new SubjectTextMatch(subject: 'jan', wholeWord: true))->holds(value: $value));
	}//end testAWholeWordStandsAlone()

	/**
	 * Without whole words any substring holds, in any case; a value without the subject still does not.
	 *
	 * @return void
	 */
	public function testASubstringMatchTakesAnyOccurrence(): void {
		$match = new SubjectTextMatch(subject: 'jan', wholeWord: false);

		$this->assertTrue($match->holds(value: 'JANSSEN'));
		$this->assertFalse($match->holds(value: 'Piet'));
	}//end testASubstringMatchTakesAnyOccurrence()

	/**
	 * A subject with regex characters is matched literally.
	 *
	 * @return void
	 */
	public function testTheSubjectIsMatchedLiterally(): void {
		$match = new SubjectTextMatch(subject: 'a.b', wholeWord: true);

		$this->assertTrue($match->holds(value: 'zie a.b hier'));
		$this->assertFalse($match->holds(value: 'zie axb hier'));
	}//end testTheSubjectIsMatchedLiterally()
}//end class
