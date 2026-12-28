<?php

/**
 * The role interfaces ManagedFoldersInterface is the union of.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFolderRootInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFoldersInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedNodesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedObjectFoldersInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedRegisterFoldersInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each role is part of ManagedFoldersInterface and of FolderManagementHandler and is bound to it, and
 * the roles declare every method of the union once.
 */
final class ManagedFoldersRolesTest extends TestCase {

	private const ROLES = [
		ManagedNodesInterface::class,
		ManagedObjectFoldersInterface::class,
		ManagedRegisterFoldersInterface::class,
		ManagedFolderRootInterface::class,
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
	public function testTheRoleIsPartOfTheUnionAndTheService(string $role): void {
		self::assertContains($role, class_implements(ManagedFoldersInterface::class));
		self::assertContains($role, class_implements(FolderManagementHandler::class));
	}//end testTheRoleIsPartOfTheUnionAndTheService()

	#[DataProvider('roles')]
	public function testTheRoleIsBoundToTheService(string $role): void {
		self::assertSame(FolderManagementHandler::class, CoreServiceBindings::bindings()[$role] ?? null);
	}//end testTheRoleIsBoundToTheService()

	public function testTheRolesPartitionTheUnion(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				self::assertSame($role, $method->getDeclaringClass()->getName(), $method->getName() . ' is declared once');
				$declared[] = $method->getName();
			}
		}

		$all = array_map(static fn ($method): string => $method->getName(), (new ReflectionClass(ManagedFoldersInterface::class))->getMethods());

		sort($declared);
		sort($all);
		self::assertSame($all, $declared);
	}//end testTheRolesPartitionTheUnion()
}//end class
