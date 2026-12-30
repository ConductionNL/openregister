<?php

/**
 * The role interfaces PropertyRbacHandlerInterface extends.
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

use OCA\OpenRegister\Service\Object\Permission\PropertyReadAccessInterface;
use OCA\OpenRegister\Service\Object\Permission\PropertyRulesInterface;
use OCA\OpenRegister\Service\Object\Permission\PropertyWriteAccessInterface;
use OCA\OpenRegister\Service\Object\Permission\WriteOnlyPropertiesInterface;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole PropertyRbacHandlerInterface port: every role is extended, every method is declared once.
 */
final class PropertyRbacHandlerRolesTest extends TestCase {

	private const ROLES = [
		PropertyReadAccessInterface::class,
		PropertyWriteAccessInterface::class,
		PropertyRulesInterface::class,
		WriteOnlyPropertiesInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(PropertyRbacHandlerInterface::class));
			$this->assertContains($role, class_implements(PropertyRbacHandler::class));
		}

		$this->assertContains(PropertyRbacHandlerInterface::class, class_implements(PropertyRbacHandler::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(17, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(17, (new ReflectionClass(PropertyRbacHandlerInterface::class))->getMethods());
	}
}
