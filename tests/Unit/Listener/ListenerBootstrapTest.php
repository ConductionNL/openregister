<?php

/**
 * ListenerBootstrap binds the presence push and registers the ordered listener list.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\DecisionTableValidationListener;
use OCA\OpenRegister\Listener\DecisionTableValidationListenerInterface;
use OCA\OpenRegister\Listener\ListenerBootstrap;
use OCA\OpenRegister\Listener\ListenerRegistrar;
use OCA\OpenRegister\Listener\NotifyPushBatch;
use OCA\OpenRegister\Listener\NotifyPushBatchInterface;
use OCA\OpenRegister\Listener\NotifyPushListener;
use OCA\OpenRegister\Listener\PresencePushInterface;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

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
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class ListenerBootstrapTest extends TestCase {

	/**
	 * The bootstrap binds only the Platform listener classes; the Processes listener interface is the registrar's.
	 *
	 * @return void
	 */
	public function testItBindsOnlyThePlatformListenerClasses(): void {
		$this->assertSame(
			[
				PresencePushInterface::class    => NotifyPushListener::class,
				NotifyPushBatchInterface::class => NotifyPushBatch::class,
			],
			ListenerBootstrap::BINDINGS
		);
		$this->assertSame(DecisionTableValidationListener::class, ListenerRegistrar::BINDINGS[DecisionTableValidationListenerInterface::class]);
		$this->assertArrayNotHasKey(NotifyPushBatchInterface::class, ListenerRegistrar::BINDINGS);
	}//end testItBindsOnlyThePlatformListenerClasses()

	/**
	 * Registering aliases every interface, the Platform ones before any listener.
	 *
	 * @return void
	 */
	public function testRegisterAliasesBothInterfaces(): void {
		$context = new RecordingRegistrationContext();
		ListenerBootstrap::register(context: $context);

		$this->assertSame(['alias' => PresencePushInterface::class, 'target' => NotifyPushListener::class], $context->aliases[0]);
		$this->assertSame(['alias' => NotifyPushBatchInterface::class, 'target' => NotifyPushBatch::class], $context->aliases[1]);
		$this->assertContains(['alias' => DecisionTableValidationListenerInterface::class, 'target' => DecisionTableValidationListener::class], $context->aliases);
	}//end testRegisterAliasesBothInterfaces()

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
