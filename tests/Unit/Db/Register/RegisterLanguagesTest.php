<?php

/**
 * Tests for the language codes a register accepts.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\Register
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\Register;

use OCA\OpenRegister\Db\Register\RegisterLanguages;
use PHPUnit\Framework\TestCase;

/**
 * Which submitted language codes fail the BCP 47 pattern.
 *
 * @covers \OCA\OpenRegister\Db\Register\RegisterLanguages
 */
class RegisterLanguagesTest extends TestCase {

	/**
	 * Only the invalid code of ["nl", "invalid!!"] is named.
	 *
	 * @spec openspec/specs/register-i18n/spec.md#scenario-validate-language-codes
	 *
	 * @return void
	 */
	public function testNamesTheInvalidCode(): void {
		$this->assertSame(['invalid!!'], (new RegisterLanguages())->invalidCodes(languages: ['nl', 'invalid!!']));
	}

	/**
	 * Plain, regional and script tags pass.
	 *
	 * @return void
	 */
	public function testAcceptsWellFormedTags(): void {
		$this->assertSame([], (new RegisterLanguages())->invalidCodes(languages: ['nl', 'en-GB', 'zh-Hant-TW', 'fil']));
	}

	/**
	 * Wrong shapes fail: one letter, uppercase primary, underscore, empty, non-string.
	 *
	 * @return void
	 */
	public function testRejectsMalformedAndNonStringCodes(): void {
		$this->assertSame(
			['n', 'NL', 'en_GB', '', 'integer'],
			(new RegisterLanguages())->invalidCodes(languages: ['n', 'NL', 'en_GB', '', 5])
		);
	}

	/**
	 * No languages, or not a list, is not an error here.
	 *
	 * @return void
	 */
	public function testIgnoresMissingLanguages(): void {
		$this->assertSame([], (new RegisterLanguages())->invalidCodes(languages: null));
		$this->assertSame([], (new RegisterLanguages())->invalidCodes(languages: 'nl'));
	}
}//end class
