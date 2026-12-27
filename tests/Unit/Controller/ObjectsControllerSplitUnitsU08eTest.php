<?php

/**
 * The helpers split out of the copy and object-read units of ObjectsController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private static helpers directly; the copy and read routes have their own tests.
 */
class ObjectsControllerSplitUnitsU08eTest extends TestCase {

	/**
	 * The uuid of a create is its @self id first, then its top-level id, else ''.
	 *
	 * @return void
	 */
	public function testTheCreatedUuidPrefersTheSelfId(): void {
		$this->assertSame('self-1', $this->invokeStatic('createdUuid', new JSONResponse(data: ['id' => 'top-1', '@self' => ['id' => 'self-1']])));
		$this->assertSame('top-1', $this->invokeStatic('createdUuid', new JSONResponse(data: ['id' => 'top-1', '@self' => 'not-a-block'])));
		$this->assertSame('', $this->invokeStatic('createdUuid', new JSONResponse(data: ['title' => 'No id'])));
	}//end testTheCreatedUuidPrefersTheSelfId()

	/**
	 * The looked-up object is read unrendered for the reference, with RBAC and tenancy as asked.
	 *
	 * @return void
	 */
	public function testTheLookedUpObjectIsReadUnrenderedInTheScopeAskedFor(): void {
		$object  = new ObjectEntity();
		$calls   = [];
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->method('find')->willReturnCallback(
			function (...$args) use (&$calls, $object) {
				$calls[] = $args;
				return $object;
			}
		);

		$found = $this->invokeStatic('lookedUpObject', new ObjectRef('reg', 'sch', 'o-1'), $service, false);

		$this->assertSame($object, $found);
		$this->assertSame('o-1', $calls[0][0]);
		$this->assertInstanceOf(ObjectFindOptions::class, $calls[0][1]);
		$this->assertFalse($calls[0][2]);
		$this->assertFalse($calls[0][3]);
	}//end testTheLookedUpObjectIsReadUnrenderedInTheScopeAskedFor()

	/**
	 * An object the read does not find is null.
	 *
	 * @return void
	 */
	public function testAMissingObjectIsNull(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$service->method('find')->willReturn(null);

		$this->assertNull($this->invokeStatic('lookedUpObject', new ObjectRef('reg', 'sch', 'o-1'), $service, true));
	}//end testAMissingObjectIsNull()

	/**
	 * Invoke a private static helper of the controller.
	 *
	 * @param string $name    The helper.
	 * @param mixed  ...$args Its arguments.
	 *
	 * @return mixed
	 */
	private function invokeStatic(string $name, mixed ...$args): mixed {
		return (new ReflectionMethod(ObjectsController::class, $name))->invoke(null, ...$args);
	}//end invokeStatic()
}//end class
