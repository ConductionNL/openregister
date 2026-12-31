<?php

/**
 * RegisterLanguagesTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Register
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Register;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Register\RegisterLanguages;
use PHPUnit\Framework\TestCase;

/**
 * A register's first language is its default; a register that names none speaks Dutch only.
 *
 * @covers \OCA\OpenRegister\Db\Register\RegisterLanguages
 */
class RegisterLanguagesTest extends TestCase {

	public function testTheFirstLanguageIsTheDefault(): void {
		$this->assertSame('en', (new RegisterLanguages())->defaultOf(['en', 'nl']));
	}//end testTheFirstLanguageIsTheDefault()

	public function testNoLanguagesDefaultToDutch(): void {
		$this->assertSame('nl', (new RegisterLanguages())->defaultOf(null));
		$this->assertSame('nl', (new RegisterLanguages())->defaultOf([]));
	}//end testNoLanguagesDefaultToDutch()

	public function testAListedLanguageIsSpokenAndAnotherIsNot(): void {
		$languages = new RegisterLanguages();

		$this->assertTrue($languages->has(languages: ['en', 'de'], language: 'de'));
		$this->assertFalse($languages->has(languages: ['en', 'de'], language: 'nl'));
		$this->assertFalse($languages->has(languages: ['en', 'de'], language: 'EN'));
	}//end testAListedLanguageIsSpokenAndAnotherIsNot()

	public function testWithoutLanguagesOnlyDutchIsSpoken(): void {
		$languages = new RegisterLanguages();

		$this->assertTrue($languages->has(languages: null, language: 'nl'));
		$this->assertTrue($languages->has(languages: [], language: 'nl'));
		$this->assertFalse($languages->has(languages: null, language: 'en'));
	}//end testWithoutLanguagesOnlyDutchIsSpoken()

	/**
	 * Reordering the languages of a register moves the default to the new first one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-reorder-languages-to-change-default
	 */
	public function testReorderingTheLanguagesChangesTheDefault(): void {
		$register = new Register();
		$register->setLanguages(['nl', 'en']);
		$this->assertSame('nl', $register->getDefaultLanguage());

		$register->setLanguages(['en', 'nl']);

		$this->assertSame('en', $register->getDefaultLanguage());
		$this->assertTrue($register->hasLanguage('nl'));
	}//end testReorderingTheLanguagesChangesTheDefault()
}//end class
