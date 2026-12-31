<?php

/**
 * Tests for DashboardScope: which register and schema a dashboard read covers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Search\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use DateTime;
use OCA\OpenRegister\Search\Service\DashboardScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[UsesClass(\OCA\OpenRegister\Search\Service\DashboardPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\ActivityWindow::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\DashboardScope::class)]
final class DashboardScopeTest extends TestCase {

	public function testAnOpenScopeContainsEveryPairAndFiltersNothing(): void {
		$scope = new DashboardScope();

		$this->assertTrue($scope->contains(registerId: 1, schemaId: 2));
		$this->assertTrue($scope->contains(registerId: 99, schemaId: 7));
		$this->assertSame([], $scope->registerFilters());
		$this->assertSame([], $scope->logFilters());
	}

	public function testARegisterScopeContainsOnlyThatRegistersPairs(): void {
		$scope = new DashboardScope(registerId: 3);

		$this->assertTrue($scope->contains(registerId: 3, schemaId: 1));
		$this->assertTrue($scope->contains(registerId: 3, schemaId: 8));
		$this->assertFalse($scope->contains(registerId: 4, schemaId: 1));
		$this->assertSame(['id' => 3], $scope->registerFilters());
		$this->assertSame(['register' => 3], $scope->logFilters());
	}

	public function testASchemaScopeContainsThatSchemaInAnyRegister(): void {
		$scope = new DashboardScope(schemaId: 5);

		$this->assertTrue($scope->contains(registerId: 1, schemaId: 5));
		$this->assertTrue($scope->contains(registerId: 2, schemaId: 5));
		$this->assertFalse($scope->contains(registerId: 1, schemaId: 6));
		$this->assertSame([], $scope->registerFilters());
		$this->assertSame(['schema' => 5], $scope->logFilters());
	}

	public function testARegisterAndSchemaScopeNeedsBothToMatch(): void {
		$scope = new DashboardScope(registerId: 3, schemaId: 5);

		$this->assertTrue($scope->contains(registerId: 3, schemaId: 5));
		$this->assertFalse($scope->contains(registerId: 3, schemaId: 6));
		$this->assertFalse($scope->contains(registerId: 4, schemaId: 5));
		$this->assertSame(['id' => 3], $scope->registerFilters());
		$this->assertSame(['register' => 3, 'schema' => 5], $scope->logFilters());
	}

	public function testDuringCarriesTheScopeAndTheDates(): void {
		$scope = new DashboardScope(registerId: 3);
		$from  = new DateTime('2026-01-01');
		$till  = new DateTime('2026-02-01');

		$period = $scope->during(from: $from, till: $till);

		$this->assertSame($scope, $period->scope);
		$this->assertSame($from, $period->from);
		$this->assertSame($till, $period->till);
	}

	public function testMostActiveCarriesTheScopeTheLimitAndTheHours(): void {
		$scope = new DashboardScope(schemaId: 5);

		$window = $scope->mostActive(limit: 4, hours: 12);

		$this->assertSame($scope, $window->scope);
		$this->assertSame(4, $window->limit);
		$this->assertSame(12, $window->hours);
	}
}//end class
