<?php

/**
 * OrderedListeners registers exactly the ordered listener list of ListenerRegistrar.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\DecisionTableValidationListener;
use OCA\OpenRegister\Listener\DecisionTableValidationListenerInterface;
use OCA\OpenRegister\Listener\ListenerRegistrar;
use OCA\OpenRegister\Listener\OrderedListeners;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * The Processes entry Platform calls: the same listeners and aliases as the registrar, in its order.
 */
#[\PHPUnit\Framework\Attributes\CoversClass(OrderedListeners::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(ListenerRegistrar::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
final class OrderedListenersTest extends TestCase {

	/**
	 * The entry registers the registrar's listeners, in the registrar's order.
	 *
	 * @return void
	 */
	public function testItRegistersTheRegistrarsListenersInOrder(): void {
		$viaEntry = new RecordingRegistrationContext();
		OrderedListeners::register(context: $viaEntry);
		$direct = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $direct);

		$this->assertNotSame([], $direct->listeners);
		$this->assertSame($direct->listeners, $viaEntry->listeners);
	}//end testItRegistersTheRegistrarsListenersInOrder()

	/**
	 * The entry binds the registrar's listener interfaces and nothing else.
	 *
	 * @return void
	 */
	public function testItBindsTheRegistrarsInterfaces(): void {
		$viaEntry = new RecordingRegistrationContext();
		OrderedListeners::register(context: $viaEntry);
		$direct = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $direct);

		$this->assertSame($direct->aliases, $viaEntry->aliases);
		$this->assertContains(
			['alias' => DecisionTableValidationListenerInterface::class, 'target' => DecisionTableValidationListener::class],
			$viaEntry->aliases
		);
	}//end testItBindsTheRegistrarsInterfaces()
}//end class
