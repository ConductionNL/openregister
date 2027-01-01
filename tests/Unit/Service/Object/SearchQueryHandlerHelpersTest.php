<?php

/**
 * SearchQueryHandler helpers: a blank requested language is none, and `ids` becomes `_ids`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\LanguageServiceInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SearchTrailRecorderInterface;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\SearchQueryHandlerServices;
use OCA\OpenRegister\Service\Object\SearchQueryLensServices;
use OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup;
use OCA\OpenRegister\Service\Object\SearchQueryTermServices;
use OCA\OpenRegister\Service\Object\SearchTrailServices;
use OCA\OpenRegister\Service\Object\ViewScopeApplier;
use OCA\OpenRegister\Kernel\Contracts\Core\SettingsServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\SearchQueryHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryLensServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryTermServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchTrailServices::class)]
final class SearchQueryHandlerHelpersTest extends TestCase {

	/**
	 * The handler without collaborators; the request language service is set when given.
	 *
	 * @param LanguageServiceInterface|null $languages The request language service
	 *
	 * @return SearchQueryHandler
	 */
	private function handler(?LanguageServiceInterface $languages=null): SearchQueryHandler {
		return new SearchQueryHandler(
			new SearchQueryHandlerServices(
				schemas: new SearchQuerySchemaLookup(schemaMapper: $this->createMock(SchemaMapperInterface::class)),
				lenses: new SearchQueryLensServices(viewScope: $this->createMock(ViewScopeApplier::class)),
				terms: new SearchQueryTermServices(requestLanguages: $languages),
				trail: new SearchTrailServices(
					settingsService: $this->createMock(SettingsServiceInterface::class),
					searchTrailService: $this->createMock(SearchTrailRecorderInterface::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);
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
