<?php

/**
 * What a successor timer inherits from the timer it supersedes.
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
 * @spec openspec/specs/flow-business-timers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Timer;

use DateTime;
use OCA\OpenRegister\Db\FlowTimer;
use OCA\OpenRegister\Db\FlowTimerFire;

/**
 * The superseded timer, its fire moment before supersession, its fire rows, and the act that moved it.
 *
 * @spec openspec/specs/flow-business-timers/spec.md
 */
final class TimerSuccession {

	/**
	 * Constructor.
	 *
	 * @param FlowTimer                 $prior       The superseded timer.
	 * @param DateTime|null             $priorFireAt Its fire moment before it was superseded.
	 * @param array<int, FlowTimerFire> $priorFired  Its fire rows.
	 * @param FlowTimerAct              $act         The acting identity and the clock.
	 */
	public function __construct(
		public readonly FlowTimer $prior,
		public readonly ?DateTime $priorFireAt,
		public readonly array $priorFired,
		public readonly FlowTimerAct $act,
	) {
	}//end __construct()
}//end class
