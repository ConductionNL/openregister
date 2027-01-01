<?php

/**
 * OpenRegister QueuedFlowRun
 *
 * A run just queued, together with the id of the flow it was queued for.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/flow-execution-mode/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;

/**
 * A run just queued and the id of the flow it was queued for, which travel together
 * from the trigger to the inline run of a `sync` flow.
 *
 * @spec openspec/specs/flow-execution-mode/spec.md
 */
final class QueuedFlowRun {

	/**
	 * Constructor.
	 *
	 * @param FlowRun $run    The run just queued.
	 * @param string  $flowId The id of the flow it was queued for.
	 */
	public function __construct(
		public readonly FlowRun $run,
		public readonly string $flowId,
	) {
	}//end __construct()
}//end class
