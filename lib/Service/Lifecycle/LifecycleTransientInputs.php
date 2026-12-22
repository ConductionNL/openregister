<?php
/**
 * LifecycleTransientInputs: transient transition inputs held for an object while it is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\\OpenRegister\\Service\\Lifecycle
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use OCA\OpenRegister\Kernel\Contracts\Processes\LifecycleTransientInputsInterface;

/**
 * A per-request stack per object of the transient inputs its writes carry to their lifecycle actions.
 *
 * The flow's object-write holds them around an update; LifecycleActionListener
 * merges them into the payload the actions read and strips what is left before
 * the save. The container shares one instance.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-passes-transient-transition-inputs-to-the-apps-lifecycle-actions-req-fesr-019
 */
class LifecycleTransientInputs implements LifecycleTransientInputsInterface {

	/**
	 * Inputs per object uuid, innermost last.
	 *
	 * @var array<string, list<array<string, mixed>>>
	 */
	private array $held = [];

	/**
	 * Hold inputs for the writes of this object until release().
	 *
	 * @param string               $uuid   The object's uuid.
	 * @param array<string, mixed> $inputs The inputs, by name.
	 *
	 * @return void
	 */
	#[\Override]
	public function hold(string $uuid, array $inputs): void {
		$this->held[$uuid][] = $inputs;
	}//end hold()

	/**
	 * Release the innermost inputs held for this object; an object without any is left alone.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 */
	#[\Override]
	public function release(string $uuid): void {
		if (isset($this->held[$uuid]) === false) {
			return;
		}

		array_pop($this->held[$uuid]);
		if ($this->held[$uuid] === []) {
			unset($this->held[$uuid]);
		}
	}//end release()

	/**
	 * The innermost inputs held for this object, or none.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return array<string, mixed>
	 */
	#[\Override]
	public function inputsFor(string $uuid): array {
		$stack = ($this->held[$uuid] ?? []);
		if ($stack === []) {
			return [];
		}

		return $stack[array_key_last($stack)];
	}//end inputsFor()
}//end class
