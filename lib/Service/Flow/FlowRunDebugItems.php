<?php

/**
 * OpenRegister FlowRunDebugItems
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun\FlowRunTerminalPlaceItems;

/**
 * Carries a flow's `limits.debugItems` into the context of a run it queues.
 *
 * A finished run keeps a five-item sample per place unless its context asks for
 * more ({@see FlowRunTerminalPlaceItems::keepFor()}). This lets a flow ask once,
 * in its limits, for every run it starts. A run that already sets the key keeps
 * its own value.
 *
 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-debug-run-keeps-more-items-up-to-its-own-cap
 */
final class FlowRunDebugItems {

	/**
	 * The dispatch options, with the flow's debug request in their context when it has one.
	 *
	 * @param FlowRunQueueOptions $options The dispatch options.
	 * @param Flow|null           $flow    The flow being queued.
	 *
	 * @return FlowRunQueueOptions The options to queue with.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-debug-run-keeps-more-items-up-to-its-own-cap
	 */
	public function options(FlowRunQueueOptions $options, ?Flow $flow): FlowRunQueueOptions {
		$asked = (($flow?->getLimits() ?? [])[FlowRunTerminalPlaceItems::DEBUG_KEY] ?? null);
		if ($asked === null || array_key_exists(FlowRunTerminalPlaceItems::DEBUG_KEY, $options->context) === true) {
			return $options;
		}

		return new FlowRunQueueOptions(
			subject: $options->subject,
			trigger: $options->trigger,
			context: $options->context + [FlowRunTerminalPlaceItems::DEBUG_KEY => $asked],
			user: $options->user,
		);
	}//end options()
}//end class
