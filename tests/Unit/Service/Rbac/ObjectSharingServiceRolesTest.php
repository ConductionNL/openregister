<?php

/**
 * The role interfaces ObjectSharingServiceInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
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

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\ObjectShareGrantsInterface;
use OCA\OpenRegister\Service\Rbac\ObjectShareLinksInterface;
use OCA\OpenRegister\Service\Rbac\ObjectSharingService;
use OCA\OpenRegister\Service\Rbac\ObjectSharingServiceInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole ObjectSharingServiceInterface contract: every role is extended, every method is declared once.
 */
final class ObjectSharingServiceRolesTest extends TestCase {

	private const ROLES = [
		ObjectShareGrantsInterface::class,
		ObjectShareLinksInterface::class,
	];

	public function testTheContractExtendsEveryRoleAndTheServiceStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ObjectSharingServiceInterface::class));
			$this->assertContains($role, class_implements(ObjectSharingService::class));
		}

		$this->assertContains(ObjectSharingServiceInterface::class, class_implements(ObjectSharingService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(7, (new ReflectionClass(ObjectSharingServiceInterface::class))->getMethods());
	}
}
