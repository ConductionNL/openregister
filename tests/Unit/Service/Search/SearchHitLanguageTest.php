<?php

/**
 * SearchHitLanguage: a stored title, plain or a language map, in the reader's language.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\SearchHitLanguage;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchHitLanguage::class)]
final class SearchHitLanguageTest extends TestCase {

	/**
	 * A language map without any usable label has no title.
	 *
	 * @return void
	 */
	public function testALanguageMapWithoutLabelsHasNoTitle(): void {
		$this->assertNull((new SearchHitLanguage())->localised(['nl' => '', 'de' => 3]));
	}//end testALanguageMapWithoutLabelsHasNoTitle()

	/**
	 * Without a language factory a map answers `en`, else its first non-empty string entry.
	 *
	 * @return void
	 */
	public function testALanguageMapFallsBackToEnglishThenTheFirstEntry(): void {
		$language = new SearchHitLanguage();

		$this->assertSame('Hello', $language->localised(['nl' => 'Hallo', 'en' => 'Hello']));
		$this->assertSame('Hallo', $language->localised(['de' => '', 'x' => 4, 'nl' => 'Hallo', 'fr' => 'Bonjour']));
		$this->assertNull($language->localised(['en' => '', 'nl' => null]));
	}//end testALanguageMapFallsBackToEnglishThenTheFirstEntry()

	/**
	 * The reader's language wins, then its base language; a map stored as JSON text is decoded; plain text is kept.
	 *
	 * @return void
	 */
	public function testTheReadersLanguageThenItsBase(): void {
		$factory = $this->createMock(IFactory::class);
		$factory->method('findLanguage')->willReturn('nl_NL');
		$language = new SearchHitLanguage($factory);

		$this->assertSame('Hallo NL', $language->localised(['en' => 'Hello', 'nl_NL' => 'Hallo NL', 'nl' => 'Hallo']));
		$this->assertSame('Hallo', $language->localised('{"en":"Hello","nl":"Hallo"}'));
		$this->assertSame('{not json', $language->localised('{not json'));
		$this->assertNull($language->localised(42));
	}//end testTheReadersLanguageThenItsBase()
}//end class
