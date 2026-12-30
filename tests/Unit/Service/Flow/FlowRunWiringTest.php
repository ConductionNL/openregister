<?php

/**
 * FlowRunWiring: the flow services the container must build explicitly are registered, each with its collaborators.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Service\Flow\FlowAccess;
use OCA\OpenRegister\Service\Flow\FlowNodeRegistryInterface;
use OCA\OpenRegister\Service\Flow\FlowRunAsScope;
use OCA\OpenRegister\Service\Flow\FlowRunAuthorization;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\FlowRunnableGuard;
use OCA\OpenRegister\Service\Flow\FlowRunWiring;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\RegistryStepDispatcher;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowRunWiring::class)]
#[UsesClass(FlowRunAuthorization::class)]
#[UsesClass(FlowRunnableGuard::class)]
#[UsesClass(FlowRunContext::class)]
#[UsesClass(RegistryStepDispatcher::class)]
final class FlowRunWiringTest extends TestCase {

	/**
	 * The factories registered by the wiring, by service name.
	 *
	 * @return array<string, callable> The factories.
	 */
	private function factories(): array {
		$factories = [];
		$context   = $this->createMock(originalClassName: IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, callable $factory) use (&$factories): void {
				$factories[$name] = $factory;
			}
		);

		FlowRunWiring::register(context: $context);

		return $factories;
	}//end factories()

	/**
	 * A container that hands out the given services by name.
	 *
	 * @param array<string, object> $services The services.
	 *
	 * @return object The container.
	 */
	private function container(array $services): object {
		return new class($services) {
			/**
			 * The container.
			 *
			 * @param array<string, object> $services The services.
			 */
			public function __construct(private array $services) {
			}//end __construct()

			/**
			 * One service by name.
			 *
			 * @param string $id The service name.
			 *
			 * @return object The service.
			 */
			public function get(string $id): object {
				return $this->services[$id];
			}//end get()
		};
	}//end container()

	/**
	 * A private property of an object.
	 *
	 * @param object $object   The object.
	 * @param string $property The property name.
	 *
	 * @return mixed The value.
	 */
	private function read(object $object, string $property): mixed {
		return (new \ReflectionProperty(class: $object, property: $property))->getValue(object: $object);
	}//end read()

	/**
	 * Exactly the four flow services are registered.
	 *
	 * @return void
	 */
	public function testTheFourFlowServicesAreRegistered(): void {
		$names = array_keys($this->factories());
		sort($names);

		$expected = [FlowRunAuthorization::class, FlowRunnableGuard::class, FlowRunContext::class, FlowStepDispatcher::class];
		sort($expected);

		$this->assertSame(expected: $expected, actual: $names);
	}//end testTheFourFlowServicesAreRegistered()

	/**
	 * The run authorization is built with the flow access, so it never decides on an absent one.
	 *
	 * @return void
	 */
	public function testTheRunAuthorizationGetsTheFlowAccess(): void {
		$access  = $this->createMock(originalClassName: FlowAccess::class);
		$factory = $this->factories()[FlowRunAuthorization::class];

		$built = $factory($this->container(services: [FlowAccess::class => $access]));

		$this->assertInstanceOf(expected: FlowRunAuthorization::class, actual: $built);
		$this->assertSame(expected: $access, actual: $this->read(object: $built, property: 'access'));
	}//end testTheRunAuthorizationGetsTheFlowAccess()

	/**
	 * The runnable guard is built with both its collaborators.
	 *
	 * @return void
	 */
	public function testTheRunnableGuardGetsFlowsAndAccess(): void {
		$access  = $this->createMock(originalClassName: FlowAccess::class);
		$flows   = $this->createMock(originalClassName: FlowServiceInterface::class);
		$factory = $this->factories()[FlowRunnableGuard::class];

		$built = $factory($this->container(services: [FlowServiceInterface::class => $flows, FlowAccess::class => $access]));

		$this->assertInstanceOf(expected: FlowRunnableGuard::class, actual: $built);
		$this->assertSame(expected: $flows, actual: $this->read(object: $built, property: 'flows'));
		$this->assertSame(expected: $access, actual: $this->read(object: $built, property: 'access'));
	}//end testTheRunnableGuardGetsFlowsAndAccess()

	/**
	 * The run context factory builds a flow run context.
	 *
	 * @return void
	 */
	public function testTheRunContextIsBuilt(): void {
		$factory = $this->factories()[FlowRunContext::class];

		$this->assertInstanceOf(expected: FlowRunContext::class, actual: $factory());
	}//end testTheRunContextIsBuilt()

	/**
	 * The step dispatcher is the registry dispatcher with the registry and the scope, and no per-run guard.
	 *
	 * @return void
	 */
	public function testTheStepDispatcherGetsTheRegistryAndTheScopeButNoGuard(): void {
		$registry = $this->createMock(originalClassName: FlowNodeRegistryInterface::class);
		$scope    = $this->createMock(originalClassName: FlowRunAsScope::class);
		$factory  = $this->factories()[FlowStepDispatcher::class];

		$built = $factory($this->container(services: [FlowNodeRegistryInterface::class => $registry, FlowRunAsScope::class => $scope]));

		$this->assertInstanceOf(expected: RegistryStepDispatcher::class, actual: $built);
		$this->assertSame(expected: $registry, actual: $this->read(object: $built, property: 'registry'));
		$this->assertSame(expected: $scope, actual: $this->read(object: $built, property: 'scope'));
		$this->assertNull(actual: $this->read(object: $built, property: 'guard'));
	}//end testTheStepDispatcherGetsTheRegistryAndTheScopeButNoGuard()
}//end class
