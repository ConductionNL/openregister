<?php

/**
 * Tests for PermissionEvents.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\Permission
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object\Permission;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\ActionEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatingEvent;
use OCA\OpenRegister\Service\ConditionMatcherInterface;
use OCA\OpenRegister\Service\Object\Permission\PermissionEvents;
use OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for {@see PermissionEvents}: telemetry never changes a verdict, and a
 * crashed custom-scope listener fails closed.
 */
class PermissionEventsTest extends TestCase {

	/**
	 * The warnings logged, as [message, facts].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $warnings = [];

	/**
	 * The events under test, with a dispatcher running the given listener.
	 *
	 * @param IEventDispatcher|null $dispatcher The dispatcher, or none.
	 * @param bool                  $declared   Whether the verb is declared by an app.
	 *
	 * @return PermissionEvents
	 */
	private function events(?IEventDispatcher $dispatcher, bool $declared = true): PermissionEvents {
		$this->warnings = [];

		return new PermissionEvents(
			rules: new PermissionRuleServices(
				conditionMatcher: $this->createMock(ConditionMatcherInterface::class),
				eventDispatcher: $dispatcher
			),
			warn: function (string $message, array $facts): void {
				$this->warnings[] = [$message, $facts];
			},
			isGrantable: fn (string $action): bool => $declared
		);
	}

	/**
	 * A dispatcher that hands every event to a listener.
	 *
	 * @param callable(Event): void $listener The listener.
	 *
	 * @return IEventDispatcher
	 */
	private function dispatcher(callable $listener): IEventDispatcher {
		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback($listener);

		return $dispatcher;
	}

	/**
	 * A question by anna to run `approve` on the zaak schema.
	 *
	 * @return PermissionAsk
	 */
	private function ask(): PermissionAsk {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setSlug('zaak');

		return (new PermissionAsk(schema: $schema, action: 'approve'))
			->askedBy(userId: 'anna', objectOwner: null)
			->about(object: null, register: null);
	}

	/**
	 * The action event carries the verdict, and a crashing listener is only logged.
	 *
	 * @return void
	 */
	public function testTheActionEventCarriesTheVerdictAndACrashIsOnlyLogged(): void {
		$seen = [];
		$this->events(dispatcher: $this->dispatcher(function (Event $event) use (&$seen): void {
			$seen[] = $event;
		}))->actionEvaluated(ask: $this->ask(), granted: true);
		$this->assertCount(1, $seen);
		$this->assertInstanceOf(ActionEvaluatedEvent::class, $seen[0]);

		$events = $this->events(dispatcher: $this->dispatcher(function (): void {
			throw new RuntimeException('listener down');
		}));
		$events->actionEvaluated(ask: $this->ask(), granted: false);
		$this->assertCount(1, $this->warnings);
		$this->assertSame(false, $this->warnings[0][1]['granted']);
	}

	/**
	 * Without a dispatcher nobody votes and nothing is logged.
	 *
	 * @return void
	 */
	public function testWithoutADispatcherNobodyVotes(): void {
		$events = $this->events(dispatcher: null);

		$this->assertNull($events->customScopeVerdict(check: $this->ask()->check()));
		$events->actionEvaluated(ask: $this->ask(), granted: true);
		$this->assertSame([], $this->warnings);
	}

	/**
	 * A listener's allow is returned and reported with the paired event.
	 *
	 * @return void
	 */
	public function testAListenerVoteIsReturnedAndReported(): void {
		$seen   = [];
		$events = $this->events(dispatcher: $this->dispatcher(function (Event $event) use (&$seen): void {
			$seen[] = $event;
			if ($event instanceof CustomScopeEvaluatingEvent) {
				$event->allow();
			}
		}));

		$this->assertTrue($events->customScopeVerdict(check: $this->ask()->check()));
		$this->assertCount(2, $seen);
		$this->assertInstanceOf(CustomScopeEvaluatedEvent::class, $seen[1]);
		$this->assertSame([], $this->warnings);
	}

	/**
	 * A crashed listener is a deny vote, never a fall-through.
	 *
	 * @return void
	 */
	public function testACrashedListenerDenies(): void {
		$events = $this->events(dispatcher: $this->dispatcher(function (): void {
			throw new RuntimeException('app down');
		}));

		$this->assertFalse($events->customScopeVerdict(check: $this->ask()->check()));
		$this->assertStringContainsString('denying', $this->warnings[0][0]);
	}

	/**
	 * A vote on a verb no app declares still counts, and is reported.
	 *
	 * @return void
	 */
	public function testAVoteOnAnUndeclaredVerbIsReported(): void {
		$events = $this->events(dispatcher: $this->dispatcher(function (Event $event): void {
			if ($event instanceof CustomScopeEvaluatingEvent) {
				$event->deny();
			}
		}), declared: false);

		$this->assertFalse($events->customScopeVerdict(check: $this->ask()->check()));
		$this->assertCount(1, $this->warnings);
		$this->assertSame('approve', $this->warnings[0][1]['action']);
	}
}//end class
