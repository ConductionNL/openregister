<?php

/**
 * LifecycleLabelText: a string or a per-language map becomes the reader's text.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Service\Lifecycle\LifecycleLabelText;
use PHPUnit\Framework\TestCase;

/**
 * The fallback order of a per-language lifecycle text.
 */
class LifecycleLabelTextTest extends TestCase {

	/**
	 * A plain string is trimmed; anything that is not text answers ''.
	 *
	 * @return void
	 */
	public function testAStringIsTrimmedAndNonTextIsEmpty(): void {
		$this->assertSame(expected: 'Start', actual: (new LifecycleLabelText())->resolve(value: ' Start ', language: 'nl'));
		$this->assertSame(expected: '', actual: (new LifecycleLabelText())->resolve(value: null, language: 'nl'));
		$this->assertSame(expected: '', actual: (new LifecycleLabelText())->resolve(value: 12, language: 'nl'));
		$this->assertSame(expected: '', actual: (new LifecycleLabelText())->resolve(value: [], language: 'nl'));
	}

	/**
	 * The reader's language wins, and a regional code falls back to its base language.
	 *
	 * @return void
	 */
	public function testTheReadersLanguageWins(): void {
		$map = ['en' => 'Start', 'nl' => 'Beginnen'];

		$this->assertSame(expected: 'Beginnen', actual: (new LifecycleLabelText())->resolve(value: $map, language: 'nl'));
		$this->assertSame(expected: 'Beginnen', actual: (new LifecycleLabelText())->resolve(value: $map, language: 'nl_NL'));
	}

	/**
	 * Then the map's defaultLocale, then en, then the first text it holds.
	 *
	 * @return void
	 */
	public function testTheFallbackOrder(): void {
		$text = new LifecycleLabelText();
		$map  = ['defaultLocale' => 'de', 'en' => 'Start', 'de' => 'Anfangen'];
		$this->assertSame(expected: 'Anfangen', actual: $text->resolve(value: $map, language: 'fr'));
		$this->assertSame(expected: 'Start', actual: (new LifecycleLabelText())->resolve(value: ['nl' => '', 'en' => 'Start'], language: 'nl'));
		$this->assertSame(expected: 'Commencer', actual: $text->resolve(value: ['fr' => 'Commencer', 'de' => 'Anfangen'], language: ''));
		$this->assertSame(expected: '', actual: (new LifecycleLabelText())->resolve(value: ['nl' => '', 'en' => ['x']], language: 'nl'));
	}
}
