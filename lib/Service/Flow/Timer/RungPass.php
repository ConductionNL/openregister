<?php

/**
 * One pass over a timer's due escalation rungs: the timer, who the rungs notice, and the clock.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Timer
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-each-escalation-rung-fires-exactly-once
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTimeInterface;
use OCA\OpenRegister\Db\FlowTimer;

/**
 * What every rung fired in one pass shares: the armed timer, the audience its
 * notices resolve against, and the moment the pass fires them at.
 *
 * @spec openspec/specs/flow-business-timers/spec.md#requirement-each-escalation-rung-fires-exactly-once
 */
final class RungPass {

	/**
	 * Constructor.
	 *
	 * @param FlowTimer          $timer    The armed timer.
	 * @param EscalationAudience $audience The subject task and the ladder's role bindings.
	 * @param DateTimeInterface  $now      The moment the pass fires its rungs.
	 */
	public function __construct(
		public readonly FlowTimer $timer,
		public readonly EscalationAudience $audience,
		public readonly DateTimeInterface $now,
	) {
	}//end __construct()
}//end class
