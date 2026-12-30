<?php

/**
 * SubjectReadScope: the RBAC and tenant scoping of a subject search.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Gdpr\Subject;

use OCA\OpenRegister\Service\Gdpr\Subject\SubjectReadScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins that each flag of SubjectReadScope keeps its own value.
 */
#[CoversClass(SubjectReadScope::class)]
class SubjectReadScopeTest extends TestCase {

	/**
	 * RBAC on and tenant scoping off are kept apart.
	 *
	 * @return void
	 */
	public function testRbacWithoutTenantScoping(): void {
		$scope = new SubjectReadScope(rbac: true, multitenancy: false);

		$this->assertTrue($scope->rbac);
		$this->assertFalse($scope->multitenancy);
	}//end testRbacWithoutTenantScoping()

	/**
	 * Tenant scoping on and RBAC off are kept apart.
	 *
	 * @return void
	 */
	public function testTenantScopingWithoutRbac(): void {
		$scope = new SubjectReadScope(rbac: false, multitenancy: true);

		$this->assertFalse($scope->rbac);
		$this->assertTrue($scope->multitenancy);
	}//end testTenantScopingWithoutRbac()
}//end class
