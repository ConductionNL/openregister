<?php

/**
 * ListenerBootstrap registers the ordered listener list; Platform binds the presence push.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\DecisionTableValidationListener;
use OCA\OpenRegister\Listener\DecisionTableValidationListenerInterface;
use OCA\OpenRegister\Listener\ListenerBootstrap;
use OCA\OpenRegister\Listener\PlatformListenerBindings;
use OCA\OpenRegister\Service\PlatformServiceRegistrar;
use OCA\OpenRegister\Listener\ListenerRegistrar;
use OCA\OpenRegister\Listener\NotifyPushBatch;
use OCA\OpenRegister\Kernel\Contracts\Core\NotifyPushBatchInterface;
use OCA\OpenRegister\Listener\NotifyPushListener;
use OCA\OpenRegister\Listener\PresencePushInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Listener\ListenerBootstrap
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 * @uses \OCA\OpenRegister\ContextChat\ContextChatRegistrar
 * @uses \OCA\OpenRegister\Listener\CoreListenerRegistrar
 * @uses \OCA\OpenRegister\Listener\ListenerRegistrar
 * @uses \OCA\OpenRegister\Listener\Registrar\AccessListenerRegistrar
 * @uses \OCA\OpenRegister\Listener\Registrar\ComplianceListenerRegistrar
 * @uses \OCA\OpenRegister\Listener\Registrar\FlowsListenerRegistrar
 * @uses \OCA\OpenRegister\Listener\Registrar\WorkListenerRegistrar
 * @uses \OCA\OpenRegister\Mcp\Listener\Registrar\McpListenerRegistrar
 * @uses \OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar
 * @uses \OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerWiring
 * @uses \OCA\OpenRegister\Search\Listener\Registrar\SearchListenerRegistrar
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class ListenerBootstrapTest extends TestCase {

	/**
	 * The Platform listener classes are bound by the Platform area; the Processes listener interface is the registrar's.
	 *
	 * @return void
	 */
	public function testThePlatformListenerClassesAreBoundByPlatform(): void {
		$this->assertSame(NotifyPushListener::class, PlatformListenerBindings::BINDINGS[PresencePushInterface::class]);
		$this->assertSame(NotifyPushBatch::class, PlatformListenerBindings::BINDINGS[NotifyPushBatchInterface::class]);
		$this->assertSame(DecisionTableValidationListener::class, ListenerRegistrar::BINDINGS[DecisionTableValidationListenerInterface::class]);
		$this->assertArrayNotHasKey(NotifyPushBatchInterface::class, ListenerRegistrar::BINDINGS);
		$this->assertArrayNotHasKey(PresencePushInterface::class, ListenerRegistrar::BINDINGS);
	}//end testThePlatformListenerClassesAreBoundByPlatform()

	/**
	 * The bootstrap aliases exactly what the registrar aliases, and the Platform registrar aliases the Platform ones.
	 *
	 * @return void
	 */
	public function testEachAreaAliasesItsOwnInterfaces(): void {
		$viaBootstrap = new RecordingRegistrationContext();
		ListenerBootstrap::register(context: $viaBootstrap);
		$direct = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $direct);
		$this->assertSame($direct->aliases, $viaBootstrap->aliases);
		$this->assertContains(['alias' => DecisionTableValidationListenerInterface::class, 'target' => DecisionTableValidationListener::class], $viaBootstrap->aliases);
		$this->assertNotContains(['alias' => PresencePushInterface::class, 'target' => NotifyPushListener::class], $viaBootstrap->aliases);

		$platform = new RecordingRegistrationContext();
		PlatformServiceRegistrar::register(context: $platform);
		$this->assertContains(['alias' => PresencePushInterface::class, 'target' => NotifyPushListener::class], $platform->aliases);
		$this->assertContains(['alias' => NotifyPushBatchInterface::class, 'target' => NotifyPushBatch::class], $platform->aliases);
	}//end testEachAreaAliasesItsOwnInterfaces()

	/**
	 * The listeners are the registrar's, in the registrar's order.
	 *
	 * @return void
	 */
	public function testItRegistersTheRegistrarsListenersInOrder(): void {
		$viaBootstrap = new RecordingRegistrationContext();
		ListenerBootstrap::register(context: $viaBootstrap);
		$direct = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $direct);

		$this->assertNotSame([], $direct->listeners);
		$this->assertSame($direct->listeners, $viaBootstrap->listeners);
	}//end testItRegistersTheRegistrarsListenersInOrder()
}//end class
