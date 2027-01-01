<?php

/**
 * The role interfaces ObjectScopeResolverInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolverInterface;
use OCA\OpenRegister\Service\Rbac\ObjectScopeAdmissionInterface;
use OCA\OpenRegister\Service\Rbac\ObjectScopeReaderInterface;
use OCA\OpenRegister\Service\Rbac\ObjectScopeSqlInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole ObjectScopeResolverInterface port: every role is extended, every method is declared once.
 */
final class ObjectScopeResolverRolesTest extends TestCase {

	private const ROLES = [
		ObjectScopeReaderInterface::class,
		ObjectScopeAdmissionInterface::class,
		ObjectScopeSqlInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ObjectScopeResolverInterface::class));
			$this->assertContains($role, class_implements(ObjectScopeResolver::class));
		}

		$this->assertContains(ObjectScopeResolverInterface::class, class_implements(ObjectScopeResolver::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(9, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(9, (new ReflectionClass(ObjectScopeResolverInterface::class))->getMethods());
	}
}
