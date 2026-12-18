<?php

/**
 * The role interfaces DenyResolverInterface extends.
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

use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\DenyResolverInterface;
use OCA\OpenRegister\Service\Rbac\DenyBlockReaderInterface;
use OCA\OpenRegister\Service\Rbac\DenyDecisionsInterface;
use OCA\OpenRegister\Service\Rbac\DenyPrincipalsInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole DenyResolverInterface port: every role is extended, every method is declared once.
 */
final class DenyResolverRolesTest extends TestCase {

	private const ROLES = [
		DenyBlockReaderInterface::class,
		DenyPrincipalsInterface::class,
		DenyDecisionsInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(DenyResolverInterface::class));
			$this->assertContains($role, class_implements(DenyResolver::class));
		}

		$this->assertContains(DenyResolverInterface::class, class_implements(DenyResolver::class));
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
		$this->assertCount(9, (new ReflectionClass(DenyResolverInterface::class))->getMethods());
	}
}
