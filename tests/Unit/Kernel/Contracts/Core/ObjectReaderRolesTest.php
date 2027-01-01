<?php

/**
 * The role interfaces ObjectReaderInterface is the union of.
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

use OCA\OpenRegister\Db\DbRegistrar;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderBatchInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderCountInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderFindInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderListingInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderSeenInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderTableFindInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderTranslatableInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Each role is part of the reader and of MagicMapper, is bound to MagicMapper, and the roles
 * together declare every reader method exactly once.
 */
final class ObjectReaderRolesTest extends TestCase {

	private const ROLES = [
		ObjectReaderBatchInterface::class,
		ObjectReaderCountInterface::class,
		ObjectReaderFindInterface::class,
		ObjectReaderListingInterface::class,
		ObjectReaderSeenInterface::class,
		ObjectReaderTableFindInterface::class,
		ObjectReaderTranslatableInterface::class,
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
	public function testTheRoleIsPartOfTheReaderAndTheMapper(string $role): void {
		self::assertContains($role, class_implements(ObjectReaderInterface::class));
		self::assertContains($role, class_implements(MagicMapper::class));
	}//end testTheRoleIsPartOfTheReaderAndTheMapper()

	#[DataProvider('roles')]
	public function testTheRoleIsBoundToTheMapper(string $role): void {
		self::assertSame(MagicMapper::class, DbRegistrar::bindings()[$role] ?? null);
	}//end testTheRoleIsBoundToTheMapper()

	public function testTheRolesPartitionTheReader(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				self::assertSame($role, $method->getDeclaringClass()->getName(), $method->getName() . ' is declared once');
				$declared[] = $method->getName();
			}
		}

		$all = array_map(
			static fn (ReflectionMethod $method): string => $method->getName(),
			(new ReflectionClass(ObjectReaderInterface::class))->getMethods()
		);
		sort($declared);
		sort($all);
		self::assertSame($all, $declared);
		self::assertCount(count($all), array_unique($declared));
	}//end testTheRolesPartitionTheReader()
}//end class
