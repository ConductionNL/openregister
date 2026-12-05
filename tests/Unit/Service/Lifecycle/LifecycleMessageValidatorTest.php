<?php

/**
 * A lifecycle transition's `message`: a non-empty string or a per-locale map with a declared default.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleMessageValidator;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for LifecycleMessageValidator.
 */
class LifecycleMessageValidatorTest extends TestCase {

	/**
	 * A non-empty string, and a map whose locales are all filled and whose default is declared, pass.
	 *
	 * @return void
	 */
	public function testWellFormedMessagesPass(): void {
		$validator = new LifecycleMessageValidator();

		$this->assertSame(expected: [], actual: $validator->validate(message: 'Zaak afgesloten.', action: 'sluiten'));
		$this->assertSame(expected: [], actual: $validator->validate(message: ['nl' => 'Afgesloten.', 'en' => 'Closed.'], action: 'sluiten'));
		$this->assertSame(
			expected: [],
			actual: $validator->validate(message: ['nl' => 'Afgesloten.', 'en' => 'Closed.', 'defaultLocale' => 'en'], action: 'sluiten')
		);
	}//end testWellFormedMessagesPass()

	/**
	 * An empty string is refused, naming the transition.
	 *
	 * @return void
	 */
	public function testAnEmptyStringIsRefused(): void {
		$this->assertSame(
			expected: [['code' => 'lifecycle-message-malformed', 'message' => 'Transition "sluiten" `message` must be a non-empty string when present.']],
			actual: (new LifecycleMessageValidator())->validate(message: '', action: 'sluiten')
		);
	}//end testAnEmptyStringIsRefused()

	/**
	 * A value that is neither a string nor a map is refused.
	 *
	 * @return void
	 */
	public function testANonStringNonMapIsRefused(): void {
		foreach ([42, true, null] as $message) {
			$errors = (new LifecycleMessageValidator())->validate(message: $message, action: 'sluiten');

			$this->assertSame(expected: 'Transition "sluiten" `message` must be a string or a per-locale map.', actual: $errors[0]['message']);
		}
	}//end testANonStringNonMapIsRefused()

	/**
	 * A map without a locale is refused; defaultLocale and numeric keys are not locales.
	 *
	 * @return void
	 */
	public function testAMapWithoutALocaleIsRefused(): void {
		$validator = new LifecycleMessageValidator();
		$noLocale  = 'Transition "sluiten" `message` map must declare at least one locale (e.g. nl, en).';

		$this->assertSame(expected: $noLocale, actual: $validator->validate(message: [], action: 'sluiten')[0]['message']);
		$this->assertSame(expected: $noLocale, actual: $validator->validate(message: ['Gesloten.'], action: 'sluiten')[0]['message']);

		$onlyDefault = $validator->validate(message: ['defaultLocale' => 'nl'], action: 'sluiten');
		$this->assertCount(expectedCount: 2, haystack: $onlyDefault);
		$this->assertSame(expected: $noLocale, actual: $onlyDefault[0]['message']);
		$this->assertSame(
			expected: 'Transition "sluiten" `message` defaultLocale "nl" is not declared in the message map.',
			actual: $onlyDefault[1]['message']
		);
	}//end testAMapWithoutALocaleIsRefused()

	/**
	 * Every empty or non-string locale text is refused, naming the locale.
	 *
	 * @return void
	 */
	public function testEveryEmptyLocaleTextIsRefused(): void {
		$errors = (new LifecycleMessageValidator())->validate(message: ['nl' => '', 'en' => 'Closed.', 'de' => ['Geschlossen']], action: 'sluiten');

		$this->assertSame(
			expected: [
				'Transition "sluiten" `message` for locale "nl" must be a non-empty string.',
				'Transition "sluiten" `message` for locale "de" must be a non-empty string.',
			],
			actual: array_column($errors, 'message')
		);
	}//end testEveryEmptyLocaleTextIsRefused()

	/**
	 * A default locale the map does not declare, or that is not a string, is refused.
	 *
	 * @return void
	 */
	public function testAnUndeclaredDefaultLocaleIsRefused(): void {
		$validator = new LifecycleMessageValidator();

		$fr = $validator->validate(message: ['nl' => 'Afgesloten.', 'defaultLocale' => 'fr'], action: 'sluiten');
		$this->assertSame(expected: 'Transition "sluiten" `message` defaultLocale "fr" is not declared in the message map.', actual: $fr[0]['message']);

		$number = $validator->validate(message: ['nl' => 'Afgesloten.', 'defaultLocale' => 3], action: 'sluiten');
		$this->assertSame(
			expected: 'Transition "sluiten" `message` defaultLocale "integer" is not declared in the message map.',
			actual: $number[0]['message']
		);
	}//end testAnUndeclaredDefaultLocaleIsRefused()
}//end class
