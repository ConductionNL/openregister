<?php

/**
 * The listeners of every event are registered in the pinned order.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\ListenerRegistrar;
use OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar;
use OCA\OpenRegister\Tests\Unit\AppHost\RecordingRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Listeners of one event run in registration order, and the registrations are
 * spread over ListenerRegistrar and the component registrars. This pins the
 * order per event, so moving a registration between registrars cannot change
 * it silently. A deliberate change updates fixtures/listener-order.json.
 *
 * ConfigurationListenerRegistrar is called by the Configuration area's own
 * registrar (ConfigurationServiceRegistrar), not by ListenerRegistrar, so the
 * app's listeners are ListenerRegistrar's plus that registrar's.
 */
#[CoversClass(\OCA\OpenRegister\Listener\ListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\AccessListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\FlowsListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\Registrar\McpListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\WorkListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\ContextChat\ContextChatRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerWiring::class)]
#[UsesClass(\OCA\OpenRegister\Listener\CoreListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\ComplianceListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\Registrar\SearchListenerRegistrar::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Compat\DirectServiceAliases::class)]
#[CoversClass(\OCA\OpenRegister\Listener\ListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\AccessListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\ConfigurationListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\FlowsListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Mcp\Listener\Registrar\McpListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\WorkListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\ContextChat\ContextChatRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Listener\Registrar\NotificationsListenerWiring::class)]
#[UsesClass(\OCA\OpenRegister\Listener\CoreListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Listener\Registrar\ComplianceListenerRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Search\Listener\Registrar\SearchListenerRegistrar::class)]
class ListenerOrderTest extends TestCase {

	/**
	 * Every event gets exactly the pinned listeners, in the pinned order.
	 *
	 * @return void
	 */
	public function testEveryEventHasThePinnedListenersInOrder(): void {
		$context = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $context);
		ConfigurationListenerRegistrar::register(context: $context);

		$actual = [];
		foreach ($context->listeners as $registration) {
			$actual[$registration['event']][] = $registration['listener'];
		}

		ksort($actual);

		$expected = json_decode((string) file_get_contents(__DIR__.'/fixtures/listener-order.json'), true);

		$this->assertSame($expected, $actual);
	}//end testEveryEventHasThePinnedListenersInOrder()

	/**
	 * A component registrar only takes events no other registrar listens to.
	 *
	 * A slot registrar (no register(), only positioned slots) is not a
	 * component registrar: ListenerRegistrar calls its slots inside the one
	 * ordered list, so its events are shared by design and pinned there.
	 *
	 * @return void
	 */
	public function testAComponentRegistrarOwnsItsEventsAlone(): void {
		$owners = [];
		foreach (glob(__DIR__.'/../../../lib/{,*/}Listener/Registrar/*ListenerRegistrar.php', GLOB_BRACE) as $path) {
			$class   = 'OCA\\OpenRegister\\'.str_replace('/', '\\', substr($path, strpos($path, 'lib/') + 4, -4));
			if (method_exists($class, 'register') === false) {
				continue;
			}

			$context = new RecordingRegistrationContext();
			$class::register(context: $context);
			foreach ($context->listeners as $registration) {
				$owners[$registration['event']][$class] = true;
			}
		}

		$all = new RecordingRegistrationContext();
		ListenerRegistrar::register(context: $all);
		ConfigurationListenerRegistrar::register(context: $all);
		$counts = [];
		foreach ($all->listeners as $registration) {
			$counts[$registration['event']] = ($counts[$registration['event']] ?? 0) + 1;
		}

		$shared = [];
		foreach ($owners as $event => $classes) {
			$own = 0;
			foreach (array_keys($classes) as $class) {
				$context = new RecordingRegistrationContext();
				$class::register(context: $context);
				$own += count(array_filter($context->listeners, fn (array $r): bool => $r['event'] === $event));
			}

			if (count($classes) > 1 || $own !== $counts[$event]) {
				$shared[] = $event;
			}
		}

		$this->assertSame([], $shared, 'an event with listeners in more than one registrar belongs in ListenerRegistrar');
	}//end testAComponentRegistrarOwnsItsEventsAlone()
}//end class
