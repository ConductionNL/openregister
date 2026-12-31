<?php

/**
 * OpenRegister flow timer tables
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair\Support;

use OCA\OpenRegister\Db\FlowTimerMapperInterface;
use OCA\OpenRegister\Db\TaskMapperInterface;

/**
 * The timer table and the task table the flow timer check reads.
 *
 * @spec exclude Constructor bundle for the CheckFlowTimerInvariants repair step, no behaviour of its own.
 */
final class FlowTimerTables {
	/**
	 * Bundle the two.
	 *
	 * @param FlowTimerMapperInterface $timers The timer table.
	 * @param TaskMapperInterface      $tasks  The task table, for subject existence and terminality.
	 *
	 * @spec exclude Constructor bundle for the CheckFlowTimerInvariants repair step, no behaviour of its own.
	 */
	public function __construct(
		public readonly FlowTimerMapperInterface $timers,
		public readonly TaskMapperInterface $tasks,
	) {
	}//end __construct()
}//end class
