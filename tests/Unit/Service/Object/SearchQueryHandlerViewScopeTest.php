<?php

/**
 * OpenRegister SearchQueryHandlerViewScopeTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\SearchQueryHandler;
use OCA\OpenRegister\Service\Object\SearchQueryHandlerServices;
use OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup;
use OCA\OpenRegister\Service\Object\SearchQueryLensServices;
use OCA\OpenRegister\Service\Object\SearchQueryTermServices;
use OCA\OpenRegister\Service\Object\SearchTrailServices;
use OCA\OpenRegister\Service\Object\ViewScopeApplier;
use OCA\OpenRegister\Service\SearchTrailService;
use OCA\OpenRegister\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A caller whose only bound is the view reaches the scope that fails closed.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\SearchQueryHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryLensServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQuerySchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchQueryTermServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SearchTrailServices::class)]
final class SearchQueryHandlerViewScopeTest extends TestCase {
	/**
	 * The required scope answers for a caller that needs the view.
	 *
	 * @return void
	 */
	public function testARequiredScopeFailsClosed(): void {
		$scope = $this->createMock(ViewScopeApplier::class);
		$scope->expects($this->never())->method('apply');
		$scope->expects($this->once())->method('applyRequired')->with(['a' => 1], [7])->willReturn(['b' => 2]);

		$this->assertSame(['b' => 2], $this->handler($scope)->applyViewsToQuery(['a' => 1], [7], _viewScopeRequired: true));
	}//end testARequiredScopeFailsClosed()

	/**
	 * The plain scope answers for every other caller.
	 *
	 * @return void
	 */
	public function testAPlainScopeStaysTolerant(): void {
		$scope = $this->createMock(ViewScopeApplier::class);
		$scope->expects($this->never())->method('applyRequired');
		$scope->expects($this->once())->method('apply')->with(['a' => 1], [7])->willReturn(['b' => 2]);

		$this->assertSame(['b' => 2], $this->handler($scope)->applyViewsToQuery(['a' => 1], [7]));
	}//end testAPlainScopeStaysTolerant()

	/**
	 * The handler over one scope.
	 *
	 * @param ViewScopeApplier $scope The scope.
	 *
	 * @return SearchQueryHandler The handler.
	 */
	private function handler(ViewScopeApplier $scope): SearchQueryHandler {
		return new SearchQueryHandler(
			new SearchQueryHandlerServices(
				schemas: new SearchQuerySchemaLookup(
					schemaMapper: $this->createMock(SchemaMapper::class)
				),
				lenses: new SearchQueryLensServices(
					viewScope: $scope
				),
				terms: new SearchQueryTermServices(),
				trail: new SearchTrailServices(
					settingsService: $this->createMock(SettingsService::class),
					searchTrailService: $this->createMock(SearchTrailService::class),
					logger: $this->createMock(LoggerInterface::class)
				)
			)
		);
	}//end handler()
}//end class
