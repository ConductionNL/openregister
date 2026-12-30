<?php

/**
 * SearchQueryParts: request parameters sorted into metadata, underscore and object field filters.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SearchTrailRecorderInterface;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\SearchQueryHandlerServices;
use OCA\OpenRegister\Service\Object\SearchQueryLensServices;
use OCA\OpenRegister\Service\Object\SearchQueryParts;
use OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup;
use OCA\OpenRegister\Service\Object\SearchQueryTermServices;
use OCA\OpenRegister\Service\Object\SearchTrailServices;
use OCA\OpenRegister\Service\Object\ViewScopeApplier;
use OCA\OpenRegister\Service\SettingsServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(SearchQueryParts::class)]
#[UsesClass(SearchQueryHandler::class)]
#[UsesClass(SearchQueryHandlerServices::class)]
#[UsesClass(SearchQueryLensServices::class)]
#[UsesClass(SearchQuerySchemaLookup::class)]
#[UsesClass(SearchQueryTermServices::class)]
#[UsesClass(SearchTrailServices::class)]
final class SearchQueryPartsTest extends TestCase {

	/**
	 * The handler without collaborators.
	 *
	 * @return SearchQueryHandler
	 */
	private function handler(): SearchQueryHandler {
		return new SearchQueryHandler(
			services: new SearchQueryHandlerServices(
				schemas: new SearchQuerySchemaLookup(schemaMapper: $this->createMock(originalClassName: SchemaMapperInterface::class)),
				lenses: new SearchQueryLensServices(viewScope: $this->createMock(originalClassName: ViewScopeApplier::class)),
				terms: new SearchQueryTermServices(requestLanguages: null),
				trail: new SearchTrailServices(
					settingsService: $this->createMock(originalClassName: SettingsServiceInterface::class),
					searchTrailService: $this->createMock(originalClassName: SearchTrailRecorderInterface::class),
					logger: $this->createMock(originalClassName: LoggerInterface::class)
				)
			)
		);
	}//end handler()

	/**
	 * The three parts keep what they were built with.
	 *
	 * @return void
	 */
	public function testThePartsKeepTheirValues(): void {
		$parts = new SearchQueryParts(self: ['register' => 'r'], special: ['_limit' => 5], objectFilters: ['title' => 'a']);

		$this->assertSame(expected: ['register' => 'r'], actual: $parts->self);
		$this->assertSame(expected: ['_limit' => 5], actual: $parts->special);
		$this->assertSame(expected: ['title' => 'a'], actual: $parts->objectFilters);
	}//end testThePartsKeepTheirValues()

	/**
	 * A metadata parameter becomes a `@self` filter and never an object field filter.
	 *
	 * @return void
	 */
	public function testAMetadataParameterIsASelfFilter(): void {
		$parts = (new \ReflectionMethod(SearchQueryHandler::class, 'splitSearchParams'))
			->invokeArgs(object: $this->handler(), args: [['owner' => 'alice', 'title' => 'a'], []]);

		$this->assertSame(expected: ['owner' => 'alice'], actual: $parts->self);
		$this->assertSame(expected: ['title' => 'a'], actual: $parts->objectFilters);
		$this->assertSame(expected: [], actual: $parts->special);
	}//end testAMetadataParameterIsASelfFilter()

	/**
	 * The call's own register wins over a request parameter of the same name.
	 *
	 * @return void
	 */
	public function testTheCallsOwnRegisterWins(): void {
		$parts = (new \ReflectionMethod(SearchQueryHandler::class, 'splitSearchParams'))
			->invokeArgs(object: $this->handler(), args: [['register' => 'from-request'], ['register' => 'from-call']]);

		$this->assertSame(expected: 'from-call', actual: $parts->self['register']);
	}//end testTheCallsOwnRegisterWins()

	/**
	 * An underscore parameter is a special parameter and stays among the object field filters.
	 *
	 * @return void
	 */
	public function testAnUnderscoreParameterIsKeptInBothParts(): void {
		$parts = (new \ReflectionMethod(SearchQueryHandler::class, 'splitSearchParams'))
			->invokeArgs(object: $this->handler(), args: [['_limit' => 5, 'title' => 'a'], []]);

		$this->assertSame(expected: ['_limit' => 5], actual: $parts->special);
		$this->assertSame(expected: ['_limit' => 5, 'title' => 'a'], actual: $parts->objectFilters);
	}//end testAnUnderscoreParameterIsKeptInBothParts()
}//end class
