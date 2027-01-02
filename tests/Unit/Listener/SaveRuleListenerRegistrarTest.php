<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\AdministeredValidationListener;
use OCA\OpenRegister\Listener\CalculationOnSaveListener;
use OCA\OpenRegister\Listener\DependentValueListener;
use OCA\OpenRegister\Listener\LifecycleInitialStateListener;
use OCA\OpenRegister\Listener\LifecycleValidationListener;
use OCA\OpenRegister\Listener\ObjectQuotaListener;
use OCA\OpenRegister\Listener\SaveRuleListenerRegistrar;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\TestCase;

/**
 * The save-rule slot registers the listeners a save passes, each pair once,
 * in the order the rules depend on: the initial state is stamped before any
 * rule reads it, validations before calculations, calculations before the
 * quota check.
 */
final class SaveRuleListenerRegistrarTest extends TestCase {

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

		(new SaveRuleListenerRegistrar())->saveRules(context: $context);

		return $pairs;
	}

	/**
	 * Where a pair sits in the registration list, or fails when it is missing.
	 *
	 * @param list<string> $pairs    The registered pairs.
	 * @param string       $event    The event class.
	 * @param string       $listener The listener class.
	 *
	 * @return int
	 */
	private function position(array $pairs, string $event, string $listener): int {
		$index = array_search($event . ' => ' . $listener, $pairs, true);
		$this->assertIsInt($index, sprintf('%s is not registered for %s.', $listener, $event));

		return $index;
	}

	public function testNoPairIsRegisteredTwice(): void {
		$counts  = array_count_values($this->registeredPairs());
		$doubled = array_keys(array_filter($counts, static fn (int $n): bool => $n > 1));

		$this->assertSame([], $doubled);
	}

	public function testTheInitialStateIsTheFirstCreateListener(): void {
		$creating = array_values(array_filter(
			$this->registeredPairs(),
			static fn (string $pair): bool => str_starts_with($pair, ObjectCreatingEvent::class . ' => ')
		));

		$this->assertSame(ObjectCreatingEvent::class . ' => ' . LifecycleInitialStateListener::class, $creating[0]);
	}

	public function testTheRulesRunInTheirDependencyOrderOnCreate(): void {
		$pairs = $this->registeredPairs();

		$initial     = $this->position($pairs, ObjectCreatingEvent::class, LifecycleInitialStateListener::class);
		$validation  = $this->position($pairs, ObjectCreatingEvent::class, AdministeredValidationListener::class);
		$calculation = $this->position($pairs, ObjectCreatingEvent::class, CalculationOnSaveListener::class);
		$dependent   = $this->position($pairs, ObjectCreatingEvent::class, DependentValueListener::class);
		$quota       = $this->position($pairs, ObjectCreatingEvent::class, ObjectQuotaListener::class);

		$this->assertLessThan($validation, $initial);
		$this->assertLessThan($calculation, $validation);
		$this->assertLessThan($dependent, $calculation);
		$this->assertLessThan($quota, $dependent);
	}

	public function testTheUpdateRulesAreSubscribed(): void {
		$pairs = $this->registeredPairs();

		$lifecycle  = $this->position($pairs, ObjectUpdatingEvent::class, LifecycleValidationListener::class);
		$validation = $this->position($pairs, ObjectUpdatingEvent::class, AdministeredValidationListener::class);

		$this->assertLessThan($validation, $lifecycle);
		$this->position($pairs, ObjectUpdatingEvent::class, CalculationOnSaveListener::class);
		$this->position($pairs, ObjectUpdatingEvent::class, DependentValueListener::class);
	}
}
