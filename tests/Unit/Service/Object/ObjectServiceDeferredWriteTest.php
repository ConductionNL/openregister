<?php

/**
 * ObjectServiceDeferredWriteTest: the write bundle arrives as a factory and is built only on first use.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/architecture/adr-015-lean-api-entry-point.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use Error;
use OCA\OpenRegister\Service\Object\Collaborators\ObjectWriteServices;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Service\Object\Support\ObjectServiceFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;

#[CoversClass(\OCA\OpenRegister\Service\ObjectService::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectAccessServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectAuthorisationServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectCallerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectHistoryServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectPlatformServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectQueryServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectReadServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectRemovalServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectRuntimeServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectSaveServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectSearchServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectShapingServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectWriteServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Service\RegisterScopedSchemaResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\SearchPeriod::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ObjectUpdateOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards::class)]
class ObjectServiceDeferredWriteTest extends TestCase {

	/**
	 * The constructor arguments, every collaborator a mock.
	 *
	 * @return array<int, object>
	 */
	private function args(): array {
		$mocks = [];
		foreach ((new ReflectionMethod(ObjectServiceFactory::class, 'args'))->getParameters() as $parameter) {
			$type = $parameter->getType();
			if ($type instanceof ReflectionNamedType && $parameter->isOptional() === false) {
				$mocks[$parameter->getName()] = $this->createMock($type->getName());
			}
		}

		return ObjectServiceFactory::args(...$mocks);
	}//end args()

	/**
	 * A factory is not called by the constructor or by a read-side getter, and is called once by the first write property.
	 *
	 * @return void
	 */
	public function testTheWriteBundleIsBuiltOnceOnFirstUse(): void {
		$args   = $this->args();
		$bundle = $args[0];
		$this->assertInstanceOf(ObjectWriteServices::class, $bundle);
		$calls   = 0;
		$args[0] = static function () use ($bundle, &$calls): ObjectWriteServices {
			$calls++;
			return $bundle;
		};

		$service = new ObjectService(...$args);
		$this->assertSame(0, $calls, 'constructing does not build the write bundle');

		$service->getCacheHandler();
		$service->getPermissionHandler();
		$this->assertSame(0, $calls, 'read-side collaborators do not build it');

		$this->assertSame($bundle->save->validateHandler, $service->getValidateHandler());
		$this->assertSame($bundle->save->validateHandler, $service->getValidateHandler());
		$this->assertSame($bundle->removal->deleteHandler, $service->getDeleteHandler());
		$this->assertSame(1, $calls, 'built once, on the first write property');
	}//end testTheWriteBundleIsBuiltOnceOnFirstUse()

	/**
	 * Reading a write property from outside the class stays refused, deferred or not, and builds nothing.
	 *
	 * @return void
	 */
	public function testOutsideReadsStayRefused(): void {
		$args    = $this->args();
		$bundle  = $args[0];
		$calls   = 0;
		$args[0] = static function () use ($bundle, &$calls): ObjectWriteServices {
			$calls++;
			return $bundle;
		};
		$deferred = new ObjectService(...$args);
		$eager    = new ObjectService(...$this->args());

		foreach ([$deferred, $eager] as $service) {
			try {
				$service->saveHandler;
				$this->fail('a private write property was readable from outside');
			} catch (Error $error) {
				$this->assertStringContainsString('Cannot access private property', $error->getMessage());
			}
		}

		$this->assertSame(0, $calls);
	}//end testOutsideReadsStayRefused()

	/**
	 * A bundle passed in built is used as before.
	 *
	 * @return void
	 */
	public function testABuiltBundleIsUsedAsIs(): void {
		$args    = $this->args();
		$service = new ObjectService(...$args);

		$this->assertSame($args[0]->save->validateHandler, $service->getValidateHandler());
	}//end testABuiltBundleIsUsedAsIs()
}//end class
