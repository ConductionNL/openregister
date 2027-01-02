<?php

/**
 * One transition's timer step for one object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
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
use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The object, the `firesAt` transition, when it should fire (null when it should not), its open timer and the clock.
 *
 * @spec openspec/changes/scheduled-lifecycle-transition/specs/object-lifecycle/spec.md#requirement-a-lifecycle-transition-may-fire-when-a-named-date-property-passes
 */
final class LifecycleScheduleStep {

	/**
	 * When the transition should fire, or null when it should not.
	 *
	 * @var DateTimeImmutable|null
	 */
	public readonly ?DateTimeImmutable $moment;

	/**
	 * The transition's open timer, if any.
	 *
	 * @var FlowTimer|null
	 */
	public readonly ?FlowTimer $timer;

	/**
	 * Why the timer is cancelled, when the step says so itself.
	 *
	 * @var string|null
	 */
	public readonly ?string $reason;

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity        $object The object.
	 * @param string              $name   The transition.
	 * @param LifecycleStepTiming $timing When it should fire, its open timer and the cancel reason.
	 * @param DateTimeImmutable   $now    The clock.
	 */
	public function __construct(
		public readonly ObjectEntity $object,
		public readonly string $name,
		LifecycleStepTiming $timing,
		public readonly DateTimeImmutable $now,
	) {
		$this->moment = $timing->moment;
		$this->timer  = $timing->timer;
		$this->reason = $timing->reason;
	}//end __construct()
}//end class
