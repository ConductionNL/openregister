<?php

/**
 * The cache settings reach Core's object cache through a Kernel port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectCacheAdminInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\ObjectCacheMaintenanceInterface;
use OCA\OpenRegister\Service\Settings\CacheSettingsHandler;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Y19: CacheSettingsHandler types its object cache against the Kernel port.
 */
final class Y19ObjectCacheAdminPortTest extends TestCase {

	/**
	 * The handler's constructor asks for the Kernel port.
	 *
	 * @return void
	 */
	public function testTheSettingsHandlerAsksTheKernelPort(): void {
		$constructor = (new ReflectionClass(objectOrClass: CacheSettingsHandler::class))->getConstructor();
		$this->assertNotNull(actual: $constructor);
		$types = [];
		foreach ($constructor->getParameters() as $parameter) {
			$types[] = ltrim(string: (string) $parameter->getType(), characters: '?');
		}

		$this->assertContains(needle: ObjectCacheAdminInterface::class, haystack: $types);
		$this->assertNotContains(needle: ObjectCacheMaintenanceInterface::class, haystack: $types);
	}//end testTheSettingsHandlerAsksTheKernelPort()

	/**
	 * Core's maintenance role extends the port, and Core binds the port to the cache handler.
	 *
	 * @return void
	 */
	public function testCoreBindsThePortToTheCacheHandler(): void {
		$role = new ReflectionClass(objectOrClass: ObjectCacheMaintenanceInterface::class);
		$this->assertTrue(condition: $role->isSubclassOf(class: ObjectCacheAdminInterface::class));
		$this->assertTrue(condition: (new ReflectionClass(objectOrClass: CacheHandler::class))->implementsInterface(interface: ObjectCacheAdminInterface::class));
		$this->assertSame(expected: CacheHandler::class, actual: CoreServiceBindings::bindings()[ObjectCacheAdminInterface::class] ?? null);
	}//end testCoreBindsThePortToTheCacheHandler()
}//end class
