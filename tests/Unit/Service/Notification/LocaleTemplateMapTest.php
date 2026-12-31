<?php

/**
 * Unit tests for LocaleTemplateMap: the text a locale map gives a language,
 * and which English text the catalogue is asked to translate.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\LocaleTemplateMap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LocaleTemplateMapTest extends TestCase {
	/**
	 * @return array<string, array{0: array<mixed>, 1: string|null, 2: string|null}>
	 */
	public static function picks(): array {
		$map = ['nl' => 'Hallo', 'en' => 'Hello', 'de' => 'Guten Tag'];

		return [
			'recipient language'               => [$map, 'de', 'Guten Tag'],
			'declared default before nl'       => [$map + ['defaultLocale' => 'en'], 'fr', 'Hello'],
			'nl when no default is declared'   => [$map, 'fr', 'Hallo'],
			'en when there is no nl'           => [['en' => 'Hello', 'de' => 'Guten Tag'], 'fr', 'Hello'],
			'first declared locale last'       => [['fy' => 'Goeie', 'de' => 'Guten Tag'], 'fr', 'Goeie'],
			'no recipient language'            => [$map, null, 'Hallo'],
			'non-string value skipped'         => [['de' => ['x'], 'en' => 'Hello'], 'de', 'Hello'],
			'defaultLocale is never the text'  => [['defaultLocale' => 'de'], 'fr', null],
			'empty map'                        => [[], 'nl', null],
		];
	}//end picks()

	/**
	 * @param array<mixed> $map      The map.
	 * @param string|null  $locale   The recipient's language.
	 * @param string|null  $expected The text, or null.
	 *
	 * @return void
	 */
	#[DataProvider('picks')]
	public function testPickFollowsTheFallbackChain(array $map, ?string $locale, ?string $expected): void {
		$this->assertSame($expected, (new LocaleTemplateMap())->pick($map, $locale));
	}//end testPickFollowsTheFallbackChain()

	/**
	 * @return array<string, array{0: array<mixed>, 1: string|null, 2: string|null}>
	 */
	public static function lookups(): array {
		return [
			'language the map lacks'      => [['nl' => 'Hallo', 'en' => 'Hello'], 'de', 'Hello'],
			'language the map carries'    => [['de' => 'Hallo', 'en' => 'Hello'], 'de', null],
			'English recipient'           => [['nl' => 'Hallo', 'en' => 'Hello'], 'en', null],
			'no recipient language'       => [['en' => 'Hello'], null, null],
			'empty recipient language'    => [['en' => 'Hello'], '', null],
			'no English text'             => [['nl' => 'Hallo'], 'de', null],
			'empty English text'          => [['en' => ''], 'de', null],
			'English text with a percent' => [['en' => '50% done'], 'de', null],
			'non-string English text'     => [['en' => ['Hello']], 'de', null],
			'non-string own value'        => [['de' => 5, 'en' => 'Hello'], 'de', 'Hello'],
		];
	}//end lookups()

	/**
	 * @param array<mixed> $map      The map.
	 * @param string|null  $locale   The recipient's language.
	 * @param string|null  $expected The English text to look up, or null.
	 *
	 * @return void
	 */
	#[DataProvider('lookups')]
	public function testEnglishIsLookedUpOnlyForALanguageTheMapLacks(array $map, ?string $locale, ?string $expected): void {
		$this->assertSame($expected, (new LocaleTemplateMap())->englishToLookUp($map, $locale));
	}//end testEnglishIsLookedUpOnlyForALanguageTheMapLacks()
}//end class
