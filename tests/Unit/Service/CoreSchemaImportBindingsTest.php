<?php

/**
 * Unit tests for CoreSchemaImportBindings.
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
use OCA\OpenRegister\Service\CoreSchemaImportBindings;
use PHPUnit\Framework\TestCase;

/**
 * The schema import map binds real implementations and is spread into the Core map.
 */
final class CoreSchemaImportBindingsTest extends TestCase {
	/**
	 * Every schema import binding is an existing interface bound to a class that implements it.
	 *
	 * @return void
	 */
	public function testEveryBindingIsImplementedByItsClass(): void {
		self::assertNotEmpty(actual: CoreSchemaImportBindings::BINDINGS);
		foreach (CoreSchemaImportBindings::BINDINGS as $interface => $class) {
			self::assertTrue(condition: interface_exists(interface: $interface), message: $interface);
			self::assertContains(needle: $interface, haystack: class_implements(object_or_class: $class), message: $class);
		}
	}//end testEveryBindingIsImplementedByItsClass()

	/**
	 * The Core map carries every schema import binding unchanged.
	 *
	 * @return void
	 */
	public function testTheCoreMapCarriesEverySchemaImportBinding(): void {
		foreach (CoreSchemaImportBindings::BINDINGS as $interface => $class) {
			self::assertSame(expected: $class, actual: CoreServiceBindings::BINDINGS[$interface] ?? null, message: $interface);
		}
	}//end testTheCoreMapCarriesEverySchemaImportBinding()
}//end class
