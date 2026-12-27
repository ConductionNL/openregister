<?php

/**
 * The role interfaces OrganisationServiceInterface is the union of, beside TenancyInterface.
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

use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\OrganisationAccessInterface;
use OCA\OpenRegister\Service\OrganisationActiveContextInterface;
use OCA\OpenRegister\Service\OrganisationDefaultsInterface;
use OCA\OpenRegister\Service\OrganisationJoinInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\OrganisationSystemUserInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each role is part of the interface and of OrganisationService, is bound to OrganisationService, and
 * the roles with TenancyInterface declare every method of the interface.
 */
final class OrganisationServiceRolesTest extends TestCase {

	private const ROLES = [
		OrganisationAccessInterface::class,
		OrganisationActiveContextInterface::class,
		OrganisationDefaultsInterface::class,
		OrganisationJoinInterface::class,
		OrganisationSystemUserInterface::class,
	];

	/**
	 * One case per role.
	 *
	 * @return array<string, array{class-string}>
	 */
	public static function roles(): array {
		$cases = [];
		foreach (self::ROLES as $role) {
			$cases[$role] = [$role];
		}

		return $cases;
	}//end roles()

	#[DataProvider('roles')]
	public function testTheRoleIsPartOfTheInterfaceAndTheService(string $role): void {
		self::assertContains($role, class_implements(OrganisationServiceInterface::class));
		self::assertContains($role, class_implements(OrganisationService::class));
	}//end testTheRoleIsPartOfTheInterfaceAndTheService()

	#[DataProvider('roles')]
	public function testTheRoleIsBoundToTheService(string $role): void {
		self::assertSame(OrganisationService::class, CoreServiceBindings::BINDINGS[$role] ?? null);
	}//end testTheRoleIsBoundToTheService()

	public function testTheRolesCoverTheInterface(): void {
		$declared = [];
		foreach ([...self::ROLES, TenancyInterface::class] as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$own = [];
		$all = [];
		foreach ((new ReflectionClass(OrganisationServiceInterface::class))->getMethods() as $method) {
			$all[] = $method->getName();
			if ($method->getDeclaringClass()->getName() === OrganisationServiceInterface::class) {
				$own[] = $method->getName();
			}
		}

		$declared = array_values(array_unique($declared));
		sort($declared);
		sort($all);
		self::assertSame($all, $declared);
		self::assertSame([], $own, 'the interface declares nothing of its own');
	}//end testTheRolesCoverTheInterface()
}//end class
