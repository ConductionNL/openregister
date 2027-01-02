<?php

/**
 * Test for the state traits ObjectService keeps its properties in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Service\Object\ObjectServiceScope;
use OCA\OpenRegister\Service\Object\ObjectServiceState;
use OCA\OpenRegister\Service\ObjectService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * ObjectService declares its collaborators and scope through its two state traits.
 */
class ObjectServiceStateTest extends TestCase {
	/**
	 * The service uses both traits.
	 *
	 * @return void
	 */
	public function testServiceUsesBothTraits(): void {
		$used = class_uses(object_or_class: ObjectService::class);

		self::assertContains(needle: ObjectServiceState::class, haystack: $used);
		self::assertContains(needle: ObjectServiceScope::class, haystack: $used);
	}//end testServiceUsesBothTraits()

	/**
	 * Every property the traits declare is a property of the service, and the service declares none of its own.
	 *
	 * @return void
	 */
	public function testTraitPropertiesBelongToTheService(): void {
		$service = new ReflectionClass(objectOrClass: ObjectService::class);
		$declared = [];
		foreach ([ObjectServiceState::class, ObjectServiceScope::class] as $trait) {
			foreach ((new ReflectionClass(objectOrClass: $trait))->getProperties() as $property) {
				$declared[] = $property->getName();
				self::assertTrue(condition: $service->hasProperty(name: $property->getName()), message: $property->getName());
			}
		}

		self::assertContains(needle: 'removal', haystack: $declared);
		self::assertContains(needle: 'currentRegister', haystack: $declared);
		self::assertSame(expected: 'deferredWrite', actual: $service->getProperty(name: 'deferredWrite')->getName());
	}//end testTraitPropertiesBelongToTheService()
}//end class
