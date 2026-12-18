<?php

/**
 * LifecycleOffEdgeMarks: which objects are being moved off their declared transitions, and for which app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\LifecycleOffEdgeMarksInterface;

/**
 * A per-request stack per object of the apps a move off the declared transitions is made for.
 *
 * Only LifecycleOffEdgeMove sets a mark, after checking the target is a state
 * the lifecycle knows; the lifecycle validator then does not judge that write
 * against the transitions. Pair every enter() with leave() in a `finally`, so a
 * refused write never leaves a mark behind.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class LifecycleOffEdgeMarks implements LifecycleOffEdgeMarksInterface {

	/**
	 * Marks per object uuid, innermost last: the app and the reason it gave.
	 *
	 * @var array<string, list<array{app: string, reason: string}>>
	 */
	private array $marks = [];

	/**
	 * Mark the next write of this object as a move off the declared transitions for an app.
	 *
	 * @param string $uuid   The object's uuid.
	 * @param string $app    The app id that asked for the move.
	 * @param string $reason Why the app moves it, for the audit row.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function enter(string $uuid, string $app, string $reason=''): void {
		$this->marks[$uuid][] = ['app' => $app, 'reason' => $reason];
	}//end enter()

	/**
	 * Release the innermost mark for this object; an unmarked object is left alone.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function leave(string $uuid): void {
		if (isset($this->marks[$uuid]) === false) {
			return;
		}

		array_pop($this->marks[$uuid]);
		if ($this->marks[$uuid] === []) {
			unset($this->marks[$uuid]);
		}
	}//end leave()

	/**
	 * The app a move off the declared transitions of this object is made for, if any.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return string|null The innermost app id, or null for an ordinary write.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function appFor(string $uuid): ?string {
		return ($this->markFor(uuid: $uuid)['app'] ?? null);
	}//end appFor()

	/**
	 * The innermost mark on this object: the app and its reason, for the audit row.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return array{app: string, reason: string}|null The mark, or null for an ordinary write.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function markFor(string $uuid): ?array {
		$stack = ($this->marks[$uuid] ?? []);
		if ($stack === []) {
			return null;
		}

		return $stack[array_key_last($stack)];
	}//end markFor()
}//end class
