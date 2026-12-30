<?php

/**
 * FlowExecutionInterface: one role of FlowServiceInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Exception\FlowRunRefused;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Run a flow, after checking it is runnable.
 *
 * A role of {@see \OCA\OpenRegister\Service\Flow\FlowServiceInterface}, which extends it.
 */
interface FlowExecutionInterface {

	/**
	 * Refuse unless this caller may run this flow.
	 *
	 * @param Flow $flow The flow being run.
	 *
	 * @return void
	 *
	 * @throws FlowRunRefused When the caller may not run it.
	 */
	public function assertRunnable(Flow $flow): void;

	/**
	 * Queue a manual run of a flow the caller owns.
	 *
	 * @param string               $uuid    The flow uuid.
	 * @param array<string, mixed> $subject `{uuid, register, schema}` of the object.
	 * @param array<string, mixed> $context Run-level metadata.
	 * @param boolean              $sync    Execute inline and return the finished run.
	 * @param string               $trigger The dispatch trigger recorded on the run.
	 *
	 * @return FlowRun The queued run, or the finished run when $sync is true.
	 *
	 * @throws DoesNotExistException When no such flow exists, or it is not the caller's.
	 * @throws FlowDeadEnd When a node's token has nowhere to go, so the run is refused.
	 * @throws FlowLifecycleRefused When the trigger requires a published version and there is none.
	 * @throws FlowRunRefused When the caller may not run this flow.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $sync chooses who advances the same queued run (this call or the
	 *                                             cron worker); two methods would be two names for one operation.
	 */
	public function run(string $uuid, array $subject = [], array $context = [], bool $sync = false, string $trigger = Flow::TRIGGER_MANUAL): FlowRun;

	/**
	 * Run a flow on behalf of a declared action whose right the caller already holds.
	 *
	 * @param string         $uuid    The flow uuid.
	 * @param FlowRunOptions $options The subject, run-level metadata, whether to execute inline, and the trigger.
	 *
	 * @return FlowRun The queued run, or the finished run when the options ask for a sync run.
	 *
	 * @throws DoesNotExistException When no such flow exists.
	 */
	public function runForAction(string $uuid, FlowRunOptions $options): FlowRun;
}//end interface
