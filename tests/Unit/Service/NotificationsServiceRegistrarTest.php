<?php

/**
 * The Notifications area binds its own service interfaces in lib/Service, each once.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWatchMarkersInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectFollowsInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectWatchersInterface;
use OCA\OpenRegister\Service\Interaction\WatcherService;
use OCA\OpenRegister\Service\Interaction\WatcherServiceInterface;
use OCA\OpenRegister\Service\ContractBindings;
use OCA\OpenRegister\Service\NotificationsServiceRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use OCA\OpenRegister\Service\Flow\FlowWiring;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Service\NotificationsServiceRegistrar::class)]
#[CoversClass(\OCA\OpenRegister\Service\NotificationsServiceBindings::class)]
#[UsesClass(\OCA\OpenRegister\Db\DbRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\ServiceAliases::class)]
final class NotificationsServiceRegistrarTest extends TestCase {

	/**
	 * The registrar aliases exactly the bindings of its map.
	 *
	 * @return void
	 */
	public function testTheRegistrarAliasesEveryBindingOfItsMap(): void {
		$context = new RecordingRegistrationContext();
		NotificationsServiceRegistrar::register(context: $context);

		$this->assertNotSame([], NotificationsServiceRegistrar::BINDINGS);
		$this->assertSame(NotificationsServiceRegistrar::BINDINGS, array_column($context->aliases, 'target', 'alias'));
	}//end testTheRegistrarAliasesEveryBindingOfItsMap()

	/**
	 * Every bound class implements its interface.
	 *
	 * @return void
	 */
	public function testEveryBindingIsImplementedByItsClass(): void {
		foreach (NotificationsServiceRegistrar::BINDINGS as $interface => $class) {
			$this->assertTrue((new ReflectionClass($class))->implementsInterface($interface), $class . ' implements ' . $interface);
		}
	}//end testEveryBindingIsImplementedByItsClass()

	/**
	 * ContractBindings no longer binds any of these interfaces.
	 *
	 * @return void
	 */
	public function testContractBindingsDoesNotBindThemAgain(): void {
		$twice = array_intersect_key(NotificationsServiceRegistrar::BINDINGS, ContractBindings::BINDINGS);
		$this->assertSame([], $twice);
	}//end testContractBindingsDoesNotBindThemAgain()

	/**
	 * The follows port resolves to the same class, so the same shared instance, as the watcher service.
	 *
	 * @return void
	 */
	public function testTheFollowsPortIsTheWatcherService(): void {
		$this->assertSame(WatcherService::class, NotificationsServiceRegistrar::BINDINGS[ObjectFollowsInterface::class]);
		$this->assertSame(NotificationsServiceRegistrar::BINDINGS[WatcherServiceInterface::class], NotificationsServiceRegistrar::BINDINGS[ObjectFollowsInterface::class]);
	}//end testTheFollowsPortIsTheWatcherService()

	/**
	 * The watcher and watch-marker ports are bound here, by the area that owns the watcher
	 * service, to the same class as the watcher service, and not by the flow wiring.
	 *
	 * @return void
	 */
	public function testTheWatcherPortsAreBoundByTheirOwnArea(): void {
		foreach ([ObjectWatchersInterface::class, ObjectWatchMarkersInterface::class] as $port) {
			$this->assertSame(WatcherService::class, NotificationsServiceRegistrar::BINDINGS[$port] ?? null, $port);
			$this->assertArrayNotHasKey($port, FlowWiring::BINDINGS, $port);
		}
	}//end testTheWatcherPortsAreBoundByTheirOwnArea()
}//end class
