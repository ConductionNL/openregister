<?php

/**
 * The helpers split out of the update, patch and delete routes of ObjectsController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers and mock builders use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\ObjectDeleteRoute;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectHandlerAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Drives the private static helpers directly; the routes have their own golden tests.
 */
class ObjectsControllerSplitUnitsU08cTest extends TestCase {

	/**
	 * The log context of a failed delete names the route and carries the failure's message and trace.
	 *
	 * @return void
	 */
	public function testTheDeleteFailureContextNamesTheRouteAndTheFailure(): void {
		$failure = new \TypeError('Argument 1 must be of type string');
		$route   = new ObjectDeleteRoute('o-1', 'reg', 'sch', $this->createMock(ObjectHandlerAccessInterface::class));

		$context = $this->invokeStatic('deleteFailureContext', $failure, $route);

		$this->assertSame('reg', $context['register']);
		$this->assertSame('sch', $context['schema']);
		$this->assertSame('o-1', $context['id']);
		$this->assertSame('Argument 1 must be of type string', $context['exception']);
		$this->assertSame($failure->getTraceAsString(), $context['trace']);
		$this->assertStringEndsWith('ObjectsController.php', $context['file']);
		$this->assertIsInt($context['line']);
	}//end testTheDeleteFailureContextNamesTheRouteAndTheFailure()

	/**
	 * The analysed object is read for the route's id, register and schema, in the scope asked for.
	 *
	 * @return void
	 */
	public function testTheAnalysedObjectIsReadInTheScopeAskedFor(): void {
		$object = new ObjectEntity();
		$calls  = [];
		$service = $this->createMock(ObjectHandlerAccessInterface::class);
		$service->method('find')->willReturnCallback(
			function (...$args) use (&$calls, $object) {
				$calls[] = $args;
				return $object;
			}
		);
		$route = new ObjectDeleteRoute('o-1', 'reg', 'sch', $service);

		$this->assertSame($object, $this->invokeStatic('analysedObject', $route, true));
		$this->assertSame($object, $this->invokeStatic('analysedObject', $route, false));

		$this->assertCount(2, $calls);
		$this->assertSame('o-1', $calls[0][0]);
		$this->assertInstanceOf(ObjectFindOptions::class, $calls[0][1]);
		$this->assertTrue($calls[0][2]);
		$this->assertTrue($calls[0][3]);
		$this->assertFalse($calls[1][2]);
		$this->assertFalse($calls[1][3]);
	}//end testTheAnalysedObjectIsReadInTheScopeAskedFor()

	/**
	 * An object the read does not find is null.
	 *
	 * @return void
	 */
	public function testAnObjectThatIsNotFoundIsNull(): void {
		$service = $this->createMock(ObjectHandlerAccessInterface::class);
		$service->method('find')->willReturn(null);

		$this->assertNull($this->invokeStatic('analysedObject', new ObjectDeleteRoute('o-1', 'reg', 'sch', $service), true));
	}//end testAnObjectThatIsNotFoundIsNull()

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
