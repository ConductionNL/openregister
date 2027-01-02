<?php

/**
 * The role interfaces TenantLifecycleServiceInterface is the union of.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\TenantEnvironmentInterface;
use OCA\OpenRegister\Service\TenantLifecycleService;
use OCA\OpenRegister\Service\TenantLifecycleServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenantStatusInterface;
use OCA\OpenRegister\Service\TenantTransitionsInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The interface is only its roles, the constants keep their values, and the transitions role
 * resolves to the service.
 */
final class TenantLifecycleRolesTest extends TestCase {

	private const ROLES = [
		TenantEnvironmentInterface::class,
		TenantStatusInterface::class,
		TenantTransitionsInterface::class,
	];

	public function testTheInterfaceIsTheUnionOfItsRoles(): void {
		$interface = new ReflectionClass(TenantLifecycleServiceInterface::class);
		$roles     = self::ROLES;
		$parents   = $interface->getInterfaceNames();
		sort($roles);
		sort($parents);
		self::assertSame($roles, $parents);
		foreach ($interface->getReflectionConstants() as $constant) {
			self::assertNotSame(TenantLifecycleServiceInterface::class, $constant->getDeclaringClass()->getName());
		}

		foreach ($interface->getMethods() as $method) {
			self::assertNotSame(TenantLifecycleServiceInterface::class, $method->getDeclaringClass()->getName());
		}

		foreach ($roles as $role) {
			self::assertContains($role, class_implements(TenantLifecycleService::class));
		}
	}//end testTheInterfaceIsTheUnionOfItsRoles()

	public function testTheConstantsKeepTheirValues(): void {
		self::assertSame('archived', TenantLifecycleServiceInterface::PURGEABLE_STATUS);
		self::assertSame('retained', TenantLifecycleServiceInterface::STATUS_RETAINED);
		self::assertSame(
			['development' => 0, 'test' => 1, 'acceptance' => 2, 'production' => 3],
			TenantLifecycleServiceInterface::OTAP_ORDER
		);
	}//end testTheConstantsKeepTheirValues()

	public function testTheTransitionsRoleIsBoundToTheService(): void {
		self::assertSame(TenantLifecycleService::class, CoreServiceBindings::BINDINGS[TenantTransitionsInterface::class] ?? null);
	}//end testTheTransitionsRoleIsBoundToTheService()
}//end class
