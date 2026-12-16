<?php

/**
 * The role interfaces JobRunMapperInterface is the union of.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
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

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ConfigurationMapperBindings;
use OCA\OpenRegister\Db\JobRunCountsInterface;
use OCA\OpenRegister\Db\JobRunListingInterface;
use OCA\OpenRegister\Db\JobRunMapper;
use OCA\OpenRegister\Db\JobRunMapperInterface;
use OCA\OpenRegister\Db\JobRunWriterInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Each role is part of JobRunMapperInterface and of JobRunMapper and is bound to it, the roles declare
 * every method of the union once, and DEFAULT_LIMIT stays reachable through the union.
 */
final class JobRunMapperRolesTest extends TestCase {

	private const ROLES = [
		JobRunCountsInterface::class,
		JobRunListingInterface::class,
		JobRunWriterInterface::class,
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
		self::assertContains($role, class_implements(JobRunMapperInterface::class));
		self::assertContains($role, class_implements(JobRunMapper::class));
	}//end testTheRoleIsPartOfTheUnionAndTheService()

	#[DataProvider('roles')]
	public function testTheRoleIsBoundToTheService(string $role): void {
		self::assertSame(JobRunMapper::class, ConfigurationMapperBindings::BINDINGS[$role] ?? null);
	}//end testTheRoleIsBoundToTheService()

	public function testTheRolesPartitionTheUnion(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				self::assertSame($role, $method->getDeclaringClass()->getName(), $method->getName() . ' is declared once');
				$declared[] = $method->getName();
			}
		}

		$all = array_map(static fn ($method): string => $method->getName(), (new ReflectionClass(JobRunMapperInterface::class))->getMethods());

		sort($declared);
		sort($all);
		self::assertSame($all, $declared);
	}//end testTheRolesPartitionTheUnion()

	public function testTheLimitStaysReachableThroughTheUnion(): void {
		self::assertSame(50, JobRunMapperInterface::DEFAULT_LIMIT);
		self::assertSame(JobRunListingInterface::DEFAULT_LIMIT, JobRunMapperInterface::DEFAULT_LIMIT);
	}//end testTheLimitStaysReachableThroughTheUnion()
}//end class
