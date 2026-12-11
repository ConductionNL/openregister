<?php

/**
 * SearchQueryHandler helpers: a blank requested language is none, and `ids` becomes `_ids`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\LanguageServiceInterface;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Object\SearchQueryHandler
 */
final class SearchQueryHandlerHelpersTest extends TestCase {

	/**
	 * The handler without collaborators; the request language service is set when given.
	 *
	 * @param LanguageServiceInterface|null $languages The request language service
	 *
	 * @return SearchQueryHandler
	 */
	private function handler(?LanguageServiceInterface $languages=null): SearchQueryHandler {
		$handler = (new \ReflectionClass(SearchQueryHandler::class))->newInstanceWithoutConstructor();
		(function (?LanguageServiceInterface $languages): void {
			$this->requestLanguages = $languages;
		})->call($handler, $languages);

		return $handler;
	}//end handler()

	/**
	 * A request that names a language by header but leaves it blank asked for none.
	 *
	 * @return void
	 */
	public function testABlankRequestedLanguageIsNone(): void {
		$languages = $this->createMock(LanguageServiceInterface::class);
		$languages->method('getRequestedLanguageSource')->willReturn('header');
		$languages->method('getPreferredLanguage')->willReturn('  ');

		$this->assertNull((new \ReflectionMethod(SearchQueryHandler::class, 'requestedLanguage'))->invoke($this->handler($languages)));
	}//end testABlankRequestedLanguageIsNone()

	/**
	 * An `ids` parameter becomes the `_ids` list, split on commas.
	 *
	 * @return void
	 */
	public function testIdsBecomeTheIdsList(): void {
		$query = (new \ReflectionMethod(SearchQueryHandler::class, 'mergeSpecialParams'))
			->invoke($this->handler(), ['title' => 'a'], ['ids' => 'u-1, u-2,', '_limit' => 5]);

		$this->assertSame(['title' => 'a', '_ids' => ['u-1', 'u-2'], '_limit' => 5], $query);
	}//end testIdsBecomeTheIdsList()
}//end class
