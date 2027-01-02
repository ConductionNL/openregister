<?php

/**
 * When one transition's timer step should fire, its open timer and why it is cancelled.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Lifecycle;

use DateTimeImmutable;
use OCA\OpenRegister\Db\FlowTimer;

/**
 * The moment a `firesAt` transition should fire (null when it should not), its open timer and the cancel reason.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
final class LifecycleStepTiming {

	/**
	 * Constructor.
	 *
	 * @param DateTimeImmutable|null $moment When the transition should fire, or null when it should not.
	 * @param FlowTimer|null         $timer  The transition's open timer, if any.
	 * @param string|null            $reason Why the timer is cancelled, when the step says so itself.
	 */
	public function __construct(
		public readonly ?DateTimeImmutable $moment,
		public readonly ?FlowTimer $timer,
		public readonly ?string $reason = null,
	) {
	}//end __construct()
}//end class
