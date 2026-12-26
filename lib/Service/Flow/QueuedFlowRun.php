<?php

/**
 * A run a trigger just queued, with the id of the flow it was queued for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-execution-mode/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;

/**
 * The queued run and its flow id.
 */
final class QueuedFlowRun {

	/**
	 * Constructor.
	 *
	 * @param FlowRun $run    The run just queued.
	 * @param string  $flowId The flow's id, as the trigger named it.
	 */
	public function __construct(
		public readonly FlowRun $run,
		public readonly string $flowId,
	) {
	}//end __construct()
}//end class
