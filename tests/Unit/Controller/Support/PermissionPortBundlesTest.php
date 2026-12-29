<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\CalendarEventsControllerServices;
use OCA\OpenRegister\Controller\Support\FlowNodeRunExecution;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectCalendarEventsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\CalendarLinkServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowRunServiceInterface;
use OCA\OpenRegister\Service\Object\PermissionCheckInterface;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use PHPUnit\Framework\TestCase;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Pins the object-permission collaborator of two bundles outside Core to the
 * narrow port their controller uses, not the whole PermissionHandlerInterface,
 * so the Core handler interface stays private to Core (story #16986).
 */
final class PermissionPortBundlesTest extends TestCase {

	/**
	 * The calendar events bundle holds the ObjectAccessInterface port.
	 *
	 * @return void
	 */
	public function testCalendarEventsBundleTakesTheObjectAccessPort(): void {
		$access = $this->createMock(originalClassName: ObjectAccessInterface::class);

		$services = new CalendarEventsControllerServices(
			calendarEventService: $this->createMock(originalClassName: ObjectCalendarEventsInterface::class),
			calendarLinkService: $this->createMock(originalClassName: CalendarLinkServiceInterface::class),
			objectService: $this->createMock(originalClassName: ObjectOperationsInterface::class),
			permissions: $access,
		);

		self::assertSame(expected: $access, actual: $services->permissions);
		self::assertSame(expected: ObjectAccessInterface::class, actual: $this->declaredType(bundle: CalendarEventsControllerServices::class));
	}

	/**
	 * The flow node run bundle holds the PermissionCheckInterface port.
	 *
	 * @return void
	 */
	public function testFlowNodeRunBundleTakesThePermissionCheckPort(): void {
		$check = $this->createMock(originalClassName: PermissionCheckInterface::class);

		$execution = new FlowNodeRunExecution(
			runner: $this->createMock(originalClassName: FlowRunServiceInterface::class),
			objects: $this->createMock(originalClassName: ObjectOperationsInterface::class),
			permissions: $check,
		);

		self::assertSame(expected: $check, actual: $execution->permissions);
		self::assertSame(expected: PermissionCheckInterface::class, actual: $this->declaredType(bundle: FlowNodeRunExecution::class));
	}

	/**
	 * The DI-bound handler still satisfies both narrow ports.
	 *
	 * @return void
	 */
	public function testTheFullHandlerStillFitsBothPorts(): void {
		$handler = $this->createMock(originalClassName: PermissionHandlerInterface::class);

		self::assertInstanceOf(expected: ObjectAccessInterface::class, actual: $handler);
		self::assertInstanceOf(expected: PermissionCheckInterface::class, actual: $handler);
	}

	/**
	 * The declared type of the bundle's `permissions` property.
	 *
	 * @param class-string $bundle The bundle class.
	 *
	 * @return string The type name.
	 */
	private function declaredType(string $bundle): string {
		$type = (new ReflectionProperty(class: $bundle, property: 'permissions'))->getType();
		self::assertInstanceOf(expected: ReflectionNamedType::class, actual: $type);

		return $type->getName();
	}
}
