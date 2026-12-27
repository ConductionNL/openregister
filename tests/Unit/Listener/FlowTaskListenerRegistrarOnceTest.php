<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Event\FlowRunTerminalEvent;
use OCA\OpenRegister\Event\TaskTerminalEvent;
use OCA\OpenRegister\Listener\FlowTaskListenerRegistrar;
use OCA\OpenRegister\Listener\FlowTimerSubjectTerminalListener;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * Nextcloud calls a listener once per registration, so the registrar
 * registers every (event, listener) pair once: a pair registered twice runs
 * its listener twice for every event (story #17885).
 */
final class FlowTaskListenerRegistrarOnceTest extends TestCase {

	/**
	 * The pairs the registrar registered, as "event => listener", in order.
	 *
	 * @return list<string>
	 */
	private function registeredPairs(): array {
		$pairs   = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(static function (string $event, string $listener) use (&$pairs): void {
			$pairs[] = $event . ' => ' . $listener;
		});

		(new FlowTaskListenerRegistrar())->flowsTasksAndPublish(context: $context);

		return $pairs;
	}

	public function testNoPairIsRegisteredTwice(): void {
		$counts  = array_count_values($this->registeredPairs());
		$doubled = array_keys(array_filter($counts, static fn (int $n): bool => $n > 1));

		$this->assertSame([], $doubled);
	}

	public function testTheTimerCancellationHearsBothTerminalEventsOnce(): void {
		$counts = array_count_values($this->registeredPairs());

		$this->assertSame(1, $counts[TaskTerminalEvent::class . ' => ' . FlowTimerSubjectTerminalListener::class] ?? 0);
		$this->assertSame(1, $counts[FlowRunTerminalEvent::class . ' => ' . FlowTimerSubjectTerminalListener::class] ?? 0);
	}
}
