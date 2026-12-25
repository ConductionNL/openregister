<?php
/**
 * LifecycleTransientInputsInterface: transient transition inputs held for an object while it is written.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Processes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Processes;

/**
 * Holds transient inputs for the next writes of an object, for the lifecycle actions of the transition they make.
 *
 * An input is read by an action (a closing move's chosen result) and never
 * stored. Pair every hold() with release() in a `finally`.
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-object-write-sync/spec.md#requirement-object-write-passes-transient-transition-inputs-to-the-apps-lifecycle-actions-req-fesr-019
 */
interface LifecycleTransientInputsInterface {

	/**
	 * Hold inputs for the writes of this object until release().
	 *
	 * @param string               $uuid   The object's uuid.
	 * @param array<string, mixed> $inputs The inputs, by name.
	 *
	 * @return void
	 */
	public function hold(string $uuid, array $inputs): void;

	/**
	 * Release the innermost inputs held for this object; an object without any is left alone.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 */
	public function release(string $uuid): void;

	/**
	 * The innermost inputs held for this object, or none.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return array<string, mixed>
	 */
	public function inputsFor(string $uuid): array;
}//end interface
