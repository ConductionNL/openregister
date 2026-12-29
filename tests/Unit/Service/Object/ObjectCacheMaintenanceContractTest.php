<?php

/**
 * The object cache maintenance role is a contract the Core area offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectCacheMaintenanceInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectNameCacheInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\CacheHandler;
use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * @coversNothing
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class ObjectCacheMaintenanceContractTest extends TestCase {

	/**
	 * The cache handler implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheCacheHandlerKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\Object\\ObjectCacheMaintenanceInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(CacheHandlerInterface::class, ObjectCacheMaintenanceInterface::class));
		$this->assertTrue(is_subclass_of(CacheHandler::class, ObjectCacheMaintenanceInterface::class));
		$this->assertTrue(is_subclass_of(CacheHandler::class, $former));
	}//end testTheCacheHandlerKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts, extends the name cache, adds only the three
	 * maintenance calls, and is bound to the cache handler.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheCacheHandler(): void {
		$contract = new ReflectionClass(ObjectCacheMaintenanceInterface::class);
		$own      = array_values(
			array_filter(
				$contract->getMethods(),
				static fn (ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() === ObjectCacheMaintenanceInterface::class
			)
		);
		$names    = array_map(static fn (ReflectionMethod $method): string => $method->getName(), $own);
		sort($names);

		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', $contract->getNamespaceName());
		$this->assertTrue($contract->isSubclassOf(ObjectNameCacheInterface::class));
		$this->assertSame(['clearCache', 'clearNameCache', 'getDistributedNameCacheCount'], $names);
		$this->assertSame(CacheHandler::class, CoreServiceBindings::BINDINGS[ObjectCacheMaintenanceInterface::class] ?? null);
	}//end testTheContractIsACoreContractBoundToTheCacheHandler()
}//end class
