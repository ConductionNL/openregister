<?php

/**
 * Unit tests for the unique-field scope.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\UniqueFieldScope;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use PHPUnit\Framework\TestCase;

/**
 * UniqueFieldScopeTest.
 */
class UniqueFieldScopeTest extends TestCase {


	/**
	 * Without a context or an organisation service the count covers records with no organisation.
	 *
	 * @return void
	 */
	public function testWithoutOrganisationServiceCountsOrganisationlessRecords(): void {
		$filters = (new UniqueFieldScope(organisations: null))->countFilters(object: [], uniqueFilters: ['code' => 'A1']);

		self::assertSame(['isnull' => true], $filters['@self']['organisation']);
		self::assertSame('A1', $filters['code']);
		self::assertFalse($filters['_rbac']);
		self::assertFalse($filters['_multitenancy']);
	}//end testWithoutOrganisationServiceCountsOrganisationlessRecords()


	/**
	 * An organisation the caller asked for and may access scopes the count.
	 *
	 * @return void
	 */
	public function testRequestedAccessibleOrganisationScopesTheCount(): void {
		$service = $this->createMock(OrganisationServiceInterface::class);
		$service->method('hasAccessToOrganisation')->with('org-1')->willReturn(true);
		$service->expects(self::never())->method('getOrganisationForNewEntity');

		$filters = (new UniqueFieldScope(organisations: $service))->countFilters(
			object: ['@self' => ['organisation' => 'org-1']],
			uniqueFilters: []
		);

		self::assertSame(['in' => ['org-1'], 'orNull' => true], $filters['@self']['organisation']);
	}//end testRequestedAccessibleOrganisationScopesTheCount()


	/**
	 * A requested organisation the caller cannot access falls back to the new-entity organisation.
	 *
	 * @return void
	 */
	public function testInaccessibleRequestedOrganisationFallsBackToTheNewEntityOrganisation(): void {
		$service = $this->createMock(OrganisationServiceInterface::class);
		$service->method('hasAccessToOrganisation')->willReturn(false);
		$service->method('getOrganisationForNewEntity')->willReturn('org-default');

		$filters = (new UniqueFieldScope(organisations: $service))->countFilters(
			object: ['@self' => ['organisation' => 'org-other']],
			uniqueFilters: []
		);

		self::assertSame(['in' => ['org-default'], 'orNull' => true], $filters['@self']['organisation']);
	}//end testInaccessibleRequestedOrganisationFallsBackToTheNewEntityOrganisation()


	/**
	 * With no organisation to be found the count covers records with no organisation.
	 *
	 * @return void
	 */
	public function testNoNewEntityOrganisationCountsOrganisationlessRecords(): void {
		$service = $this->createMock(OrganisationServiceInterface::class);
		$service->method('getOrganisationForNewEntity')->willReturn('');

		$filters = (new UniqueFieldScope(organisations: $service))->countFilters(object: [], uniqueFilters: []);

		self::assertSame(['isnull' => true], $filters['@self']['organisation']);
	}//end testNoNewEntityOrganisationCountsOrganisationlessRecords()


	/**
	 * An active organisation context wins over the object's own request.
	 *
	 * @return void
	 */
	public function testActiveContextWinsOverTheRequest(): void {
		$service = $this->createMock(OrganisationServiceInterface::class);
		$service->expects(self::never())->method('hasAccessToOrganisation');
		$scope = new UniqueFieldScope(organisations: $service);

		$filters = (new OrganisationContext())->run(
			'org-ctx',
			fn (): array => $scope->countFilters(object: ['@self' => ['organisation' => 'org-1']], uniqueFilters: [])
		);

		self::assertSame(['in' => ['org-ctx'], 'orNull' => true], $filters['@self']['organisation']);
	}//end testActiveContextWinsOverTheRequest()


	/**
	 * The unique-field filters are kept and win over the scope's own keys of the same name.
	 *
	 * @return void
	 */
	public function testCallerFiltersAreKeptAndWin(): void {
		$filters = (new UniqueFieldScope(organisations: null))->countFilters(
			object: [],
			uniqueFilters: ['code' => 'A1', '_rbac' => true]
		);

		self::assertTrue($filters['_rbac']);
		self::assertSame('A1', $filters['code']);
	}//end testCallerFiltersAreKeptAndWin()


	/**
	 * Organisation-less records are counted separately only inside an organisation context.
	 *
	 * @return void
	 */
	public function testCountsOrganisationlessSeparatelyOnlyInAContext(): void {
		$scope = new UniqueFieldScope(organisations: null);

		self::assertFalse($scope->countsOrganisationlessSeparately());
		self::assertTrue((new OrganisationContext())->run('org-ctx', fn (): bool => $scope->countsOrganisationlessSeparately()));
	}//end testCountsOrganisationlessSeparatelyOnlyInAContext()
}//end class
