<?php

/**
 * Direct test of the case-folded glossary match.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Translation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Translation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Translation\GlossaryMatch;
use OCA\OpenRegister\Service\Translation\GlossaryService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins GlossaryMatch::contains and that GlossaryService::contains delegates.
 */
#[CoversClass(\OCA\OpenRegister\Service\Translation\GlossaryMatch::class)]
#[CoversClass(\OCA\OpenRegister\Service\Translation\GlossaryService::class)]
final class GlossaryMatchTest extends TestCase {

	/**
	 * The match ignores case under Unicode case folding, and a missing term is missing.
	 *
	 * @return void
	 */
	public function testMatchesUnderCaseFolding(): void {
		$this->assertTrue(GlossaryMatch::contains(needle: 'Omgevingsvergunning', haystack: 'de OMGEVINGSVERGUNNING is verleend'));
		$this->assertTrue(GlossaryMatch::contains(needle: 'STRASSE', haystack: 'die Straße'));
		$this->assertFalse(GlossaryMatch::contains(needle: 'permit', haystack: 'a licence was issued'));
		$this->assertTrue(GlossaryMatch::contains(needle: '', haystack: 'anything'));
	}//end testMatchesUnderCaseFolding()

	/**
	 * GlossaryService::contains delegates, so old callers get the same answer.
	 *
	 * @return void
	 */
	public function testGlossaryServiceAnswersTheSame(): void {
		$this->assertTrue(GlossaryService::contains(needle: 'STRASSE', haystack: 'die Straße'));
		$this->assertFalse(GlossaryService::contains(needle: 'permit', haystack: 'a licence was issued'));
	}//end testGlossaryServiceAnswersTheSame()
}//end class
