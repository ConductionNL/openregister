<?php

/**
 * The role interfaces TenancyInterface is the union of.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\TenancyActiveOrganisationInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyMembershipInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyStatesInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\OrganisationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each method role is part of TenancyInterface and of OrganisationService and is bound to it; the
 * roles declare every method once, TenancyInterface declares nothing of its own, and the states
 * stay reachable through the union.
 */
final class TenancyRolesTest extends TestCase {

	private const ROLES = [
		TenancyActiveOrganisationInterface::class,
		TenancyMembershipInterface::class,
		TenancyLookupInterface::class,
	];

	/**
	 * One case per method role.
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
	public function testTheRoleIsPartOfTheUnionAndTheService(string $role): void {
		self::assertContains($role, class_implements(TenancyInterface::class));
		self::assertContains($role, class_implements(OrganisationService::class));
	}//end testTheRoleIsPartOfTheUnionAndTheService()

	#[DataProvider('roles')]
	public function testTheRoleIsBoundToTheService(string $role): void {
		self::assertSame(OrganisationService::class, CoreServiceBindings::bindings()[$role] ?? null);
	}//end testTheRoleIsBoundToTheService()

	public function testTheRolesPartitionTheUnion(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				self::assertSame($role, $method->getDeclaringClass()->getName(), $method->getName() . ' is declared once');
				$declared[] = $method->getName();
			}
		}

		$all = array_map(static fn ($method): string => $method->getName(), (new ReflectionClass(TenancyInterface::class))->getMethods());

		sort($declared);
		sort($all);
		self::assertSame($all, $declared);
	}//end testTheRolesPartitionTheUnion()

	public function testTheStatesStayReachableThroughTheUnion(): void {
		self::assertContains(TenancyStatesInterface::class, class_implements(TenancyInterface::class));
		self::assertSame('active', TenancyInterface::STATUS_ACTIVE);
		self::assertSame('production', TenancyInterface::ENV_PRODUCTION);
		self::assertSame(
			(new ReflectionClass(TenancyStatesInterface::class))->getConstants(),
			(new ReflectionClass(TenancyInterface::class))->getConstants()
		);
	}//end testTheStatesStayReachableThroughTheUnion()
}//end class
