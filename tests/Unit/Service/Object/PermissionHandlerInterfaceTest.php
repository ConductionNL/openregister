<?php

/**
 * PermissionHandlerInterface includes the Core object access port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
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

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use PHPUnit\Framework\TestCase;

/**
 * A caller handed the handler's interface can hold it as the port; the handler stays the one implementation.
 */
final class PermissionHandlerInterfaceTest extends TestCase {

	public function testTheHandlerInterfaceIsTheObjectAccessPort(): void {
		$this->assertTrue(is_subclass_of(PermissionHandlerInterface::class, ObjectAccessInterface::class));
	}

	public function testItKeepsItsRoleInterfaces(): void {
		$this->assertTrue(is_subclass_of(PermissionHandlerInterface::class, PermissionCheckInterface::class));
		$this->assertTrue(is_subclass_of(PermissionHandler::class, PermissionHandlerInterface::class));
	}

	public function testAMockOfTheHandlerInterfaceAnswersAsThePort(): void {
		$this->assertInstanceOf(ObjectAccessInterface::class, $this->createMock(PermissionHandlerInterface::class));
	}
}
