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
use OCA\OpenRegister\Listener\NotifyPushBatchInterface;
use OCA\OpenRegister\Listener\NotifyPushListener;
use OCA\OpenRegister\Kernel\Contracts\Core\PresencePushInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
#[CoversClass(\OCA\OpenRegister\Listener\ListenerBootstrap::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\ContextChat\ContextChatRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\CoreListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\ListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\AccessListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\ComplianceListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\FlowsListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\WorkListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\Registrar\McpListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerWiring::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\Registrar\SearchListenerRegistrar::class)]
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
