<?php

/**
 * OpenRegister LifecycleActionContext
 *
 * Carries the name of the lifecycle transition a caller is performing, from
 * TransitionEngine into the listeners that gate and act on the save.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\Compliance\TransitionInFlightInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\DeclaredStateWritesInterface;

/**
 * Which named transition is being performed on which object, right now.
 *
 * WHY THIS EXISTS
 * ---------------
 * `TransitionEngine::transition()` knows the action it was asked for, but it
 * reaches the gates only through `ObjectService::saveObject()`, which carries
 * object data and nothing else. The listeners then re-derived the transition
 * from the old and new lifecycle values and took the FIRST declared transition
 * with that from/to pair. When two transitions share a pair, a named call to
 * the second one was gated by the first one's `condition`, `authorization` and
 * `requires`, and ran the first one's `actions`. This context carries the name
 * across that seam so the named transition is the one that is judged.
 *
 * WHY A STACK PER OBJECT
 * ----------------------
 * A transition's actions or listeners can save another object, which may run
 * its own transition inside the first save. Keying by uuid keeps the two apart;
 * a stack per uuid keeps a nested transition on the SAME object from wiping the
 * outer declaration when it releases.
 *
 * 🔴 THIS MUST BE A SHARED INSTANCE. Nextcloud builds an auto-wired class fresh
 * at every injection point, so without the registration in Application the
 * engine would declare on one instance and the listeners would read an empty
 * one, and every named call would silently fall back to value matching.
 */
class LifecycleActionContext implements LifecycleActionContextInterface, TransitionInFlightInterface, DeclaredStateWritesInterface {

	/**
	 * Declared actions, a stack per object uuid.
	 *
	 * @var array<string, list<string>>
	 */
	private array $declared = [];

	/**
	 * Apps a transition runs as the system for, a stack per object uuid.
	 *
	 * @var array<string, list<string>>
	 */
	private array $system = [];

	/**
	 * Objects whose write sets declared state rather than moving through a transition, with a nesting count.
	 *
	 * @var array<string, int>
	 */
	private array $declaredState = [];

	/**
	 * Declare that the named transition is being performed on this object.
	 *
	 * Pair every call with release() in a `finally`, or the declaration leaks
	 * into later saves of the same object in this process.
	 *
	 * @param string $uuid The object's uuid.
	 * @param string $action The transition being performed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function declare(string $uuid, string $action): void {
		$this->declared[$uuid][] = $action;
	}//end declare()

	/**
	 * Release the innermost declaration for this object.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function release(string $uuid): void {
		if (isset($this->declared[$uuid]) === false) {
			return;
		}

		array_pop($this->declared[$uuid]);
		if ($this->declared[$uuid] === []) {
			unset($this->declared[$uuid]);
		}
	}//end release()

	/**
	 * The transition currently declared for this object, if any.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return string|null The innermost declared action, or null when none.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function declaredFor(string $uuid): ?string {
		$stack = ($this->declared[$uuid] ?? []);
		if ($stack === []) {
			return null;
		}

		return $stack[array_key_last($stack)];
	}//end declaredFor()

	/**
	 * Mark that a transition on this object runs as the system, for an app.
	 *
	 * Set only by {@see TransitionEngine::transitionAsSystem()}, around the
	 * write, and read by the audit trail so the row says the move skipped
	 * OpenRegister's own read and update checks and which app took that
	 * responsibility. The row's user is still the real caller. Pair every call
	 * with leaveSystem() in a `finally`.
	 *
	 * @param string $uuid The object's uuid.
	 * @param string $app  The app id that approved the caller itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function enterSystem(string $uuid, string $app): void {
		$this->system[$uuid][] = $app;
	}//end enterSystem()

	/**
	 * Release the innermost system mark for this object.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function leaveSystem(string $uuid): void {
		if (isset($this->system[$uuid]) === false) {
			return;
		}

		array_pop($this->system[$uuid]);
		if ($this->system[$uuid] === []) {
			unset($this->system[$uuid]);
		}
	}//end leaveSystem()

	/**
	 * The app a transition on this object currently runs as the system for, if any.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return string|null The innermost app id, or null for an ordinary write.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function systemAppFor(string $uuid): ?string {
		$stack = ($this->system[$uuid] ?? []);
		if ($stack === []) {
			return null;
		}

		return $stack[array_key_last($stack)];
	}//end systemAppFor()

	/**
	 * Mark that the next write of this object sets declared state, as a seed or example-set refresh does.
	 *
	 * Read by the lifecycle guard, which lets such a write set the declared
	 * status without a matching transition, and only inside the system scope.
	 * Pair every call with leaveDeclaredState() in a `finally`.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-writes-declared-state-as-the-system
	 */
	#[\Override]
	public function enterDeclaredState(string $uuid): void {
		$this->declaredState[$uuid] = (($this->declaredState[$uuid] ?? 0) + 1);
	}//end enterDeclaredState()

	/**
	 * Release one declared-state mark for this object.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-writes-declared-state-as-the-system
	 */
	#[\Override]
	public function leaveDeclaredState(string $uuid): void {
		if (isset($this->declaredState[$uuid]) === false) {
			return;
		}

		$this->declaredState[$uuid]--;
		if ($this->declaredState[$uuid] <= 0) {
			unset($this->declaredState[$uuid]);
		}
	}//end leaveDeclaredState()

	/**
	 * Whether a write of this object currently sets declared state.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-refresh-writes-declared-state-as-the-system
	 */
	public function writesDeclaredState(string $uuid): bool {
		return isset($this->declaredState[$uuid]);
	}//end writesDeclaredState()
}//end class
