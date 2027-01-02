<?php

/**
 * Unit tests for CoreFederationBindings.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\CoreFederationBindings;
use PHPUnit\Framework\TestCase;

/**
 * The federation map binds real implementations and is spread into the Core map.
 */
final class CoreFederationBindingsTest extends TestCase {
	/**
	 * Every federation binding is an existing interface bound to a class that implements it.
	 *
	 * @return void
	 */
	public function testEveryBindingIsImplementedByItsClass(): void {
		self::assertNotEmpty(actual: CoreFederationBindings::BINDINGS);
		foreach (CoreFederationBindings::BINDINGS as $interface => $class) {
			self::assertTrue(condition: interface_exists(interface: $interface), message: $interface);
			self::assertContains(needle: $interface, haystack: class_implements(object_or_class: $class), message: $class);
		}
	}//end testEveryBindingIsImplementedByItsClass()

	/**
	 * The Core map carries every federation binding unchanged.
	 *
	 * @return void
	 */
	public function testTheCoreMapCarriesEveryFederationBinding(): void {
		foreach (CoreFederationBindings::BINDINGS as $interface => $class) {
			self::assertSame(expected: $class, actual: CoreServiceBindings::BINDINGS[$interface] ?? null, message: $interface);
		}
	}//end testTheCoreMapCarriesEveryFederationBinding()
}//end class
