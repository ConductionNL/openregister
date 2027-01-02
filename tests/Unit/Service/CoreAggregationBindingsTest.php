<?php

/**
 * Unit tests for CoreAggregationBindings.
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
use OCA\OpenRegister\Service\CoreAggregationBindings;
use PHPUnit\Framework\TestCase;

/**
 * The aggregation map binds real implementations and is spread into the Core map.
 */
final class CoreAggregationBindingsTest extends TestCase {
	/**
	 * Every aggregation binding is an existing interface bound to a class that implements it.
	 *
	 * @return void
	 */
	public function testEveryBindingIsImplementedByItsClass(): void {
		self::assertNotEmpty(actual: CoreAggregationBindings::BINDINGS);
		foreach (CoreAggregationBindings::BINDINGS as $interface => $class) {
			self::assertTrue(condition: interface_exists(interface: $interface), message: $interface);
			self::assertContains(needle: $interface, haystack: class_implements(object_or_class: $class), message: $class);
		}
	}//end testEveryBindingIsImplementedByItsClass()

	/**
	 * The Core map carries every aggregation binding unchanged.
	 *
	 * @return void
	 */
	public function testTheCoreMapCarriesEveryAggregationBinding(): void {
		foreach (CoreAggregationBindings::BINDINGS as $interface => $class) {
			self::assertSame(expected: $class, actual: CoreServiceBindings::BINDINGS[$interface] ?? null, message: $interface);
		}
	}//end testTheCoreMapCarriesEveryAggregationBinding()
}//end class
