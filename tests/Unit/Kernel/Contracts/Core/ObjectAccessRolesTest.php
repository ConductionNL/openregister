<?php

/**
 * The role interfaces ObjectAccessInterface is the union of.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuthorizationRulesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectPermissionCacheInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectPermissionCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReadDecisionsInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each role is part of the access port and of PermissionHandler, is bound to PermissionHandler, and
 * the roles together declare every method of the port exactly once.
 */
final class ObjectAccessRolesTest extends TestCase {

	private const ROLES = [
		ObjectAuthorizationRulesInterface::class,
		ObjectPermissionCacheInterface::class,
		ObjectPermissionCheckInterface::class,
		ObjectReadDecisionsInterface::class,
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
	public function testTheRoleIsPartOfThePortAndTheHandler(string $role): void {
		self::assertContains($role, class_implements(ObjectAccessInterface::class));
		self::assertContains($role, class_implements(PermissionHandler::class));
	}//end testTheRoleIsPartOfThePortAndTheHandler()

	#[DataProvider('roles')]
	public function testTheRoleIsBoundToTheHandler(string $role): void {
		self::assertSame(PermissionHandler::class, CoreServiceBindings::bindings()[$role] ?? null);
	}//end testTheRoleIsBoundToTheHandler()

	public function testTheRolesPartitionThePort(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				self::assertSame($role, $method->getDeclaringClass()->getName(), $method->getName() . ' is declared once');
				$declared[] = $method->getName();
			}
		}

		$all = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(ObjectAccessInterface::class))->getMethods()
		);
		sort($declared);
		sort($all);
		self::assertSame($all, $declared);
		self::assertCount(count($all), array_unique($declared));
	}//end testTheRolesPartitionThePort()
}//end class
