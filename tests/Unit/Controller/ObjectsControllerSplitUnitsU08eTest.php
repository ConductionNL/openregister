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
	 * The object a reference names is read in its register and schema, unrendered.
	 *
	 * @return void
	 */
	public function testTheFindOptionsNameTheReferenceAndDoNotRender(): void {
		$options = $this->invokeStatic('unrenderedFindOptions', new ObjectRef('reg', 'sch', 'o-1'));

		$this->assertInstanceOf(ObjectFindOptions::class, $options);
		$this->assertSame('reg', $options->register);
		$this->assertSame('sch', $options->schema);
		$this->assertFalse($options->render);
	}//end testTheFindOptionsNameTheReferenceAndDoNotRender()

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
