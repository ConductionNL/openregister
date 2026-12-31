<?php

/**
 * IntegrationsCapabilityClass: the constant names the integrations capability.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

use OCA\OpenRegister\Capabilities\IntegrationsCapability;
use OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationsCapabilityClass;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 */
#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Integrations\IntegrationsCapabilityClass::class)]
final class IntegrationsCapabilityClassTest extends TestCase {

	/**
	 * The constant is the capability's class name, so the registrar registers the same capability as before.
	 *
	 * @return void
	 */
	public function testTheConstantIsTheCapabilityClass(): void {
		self::assertSame(expected: IntegrationsCapability::class, actual: IntegrationsCapabilityClass::NAME);
		self::assertTrue(condition: class_exists(IntegrationsCapabilityClass::NAME));
	}//end testTheConstantIsTheCapabilityClass()

	/**
	 * A holder of one constant: its constructor is private.
	 *
	 * @return void
	 */
	public function testItIsNotInstantiable(): void {
		self::assertFalse(condition: (new ReflectionClass(IntegrationsCapabilityClass::class))->isInstantiable());
	}//end testItIsNotInstantiable()
}//end class
