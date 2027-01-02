<?php

/**
 * Where a task came from and where its lifecycle stands: flow provenance and state.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Task;

/**
 * Where a task came from and where its lifecycle stands: flow provenance and state.
 *
 * The properties stay Task columns: Nextcloud's Entity reads and writes them through
 * its magic accessors, which see a trait's properties as the class's own.
 */
trait TaskProvenanceFields {
	/**
	 * What sort of work this task is, as the creator named it.
	 *
	 * A FREE LABEL WITH ONE PRIVILEGE: IT IS INDEXED AND FILTERABLE. The
	 * engine attaches no behaviour to any value, so `reminder` moves through
	 * the same lifecycle as an unkinded task and is authorized by the same
	 * rules. What the column buys is the one thing `metadata` deliberately
	 * cannot give: an inbox that can be asked for one kind of work without
	 * reading every row. `metadata` is documented as carried and never
	 * interpreted, and a filter over it would be exactly the interpretation
	 * that doc refuses.
	 *
	 * Null is the ordinary case, and it means "work", not "unknown".
	 *
	 * @var string|null
	 */
	protected ?string $kind = null;

	/**
	 * Provenance: the run whose suspension raised this task. OPTIONAL.
	 *
	 * @var string|null
	 */
	protected ?string $runUuid = null;

	/**
	 * Provenance: the node within that run. Task identity is (runUuid,
	 * nodeId), never runUuid alone — a run accumulates one resume slot per
	 * node ({@see \OCA\OpenRegister\Service\Flow\FlowResumeState}).
	 *
	 * @var string|null
	 */
	protected ?string $nodeId = null;

	/**
	 * The flow definition version the run was pinned to at task creation.
	 * Copied from {@see FlowRun::getFlowVersion()}; unwritten until the
	 * user-task node exists to write it (flow-user-task-node).
	 *
	 * @var integer|null
	 */
	protected ?int $definitionVersion = null;

	/**
	 * The app that created the task.
	 *
	 * @var string|null
	 */
	protected ?string $appId = null;

	/**
	 * Legacy workflow step reference, for migrating shapes.
	 *
	 * @var string|null
	 */
	protected ?string $workflowStepId = null;

	/**
	 * One of the six CMMN states.
	 *
	 * @var string|null
	 */
	protected ?string $state = null;

	/**
	 * Materialised terminality. Written in the SAME statement as `state`,
	 * only ever by the lifecycle write path.
	 *
	 * @var boolean|null
	 */
	protected ?bool $isTerminal = false;

	/**
	 * The named transition action that produced the current state. Recorded
	 * because ADR-031 `transition(action)` notification triggers address the
	 * ACTION, not the resulting state.
	 *
	 * @var string|null
	 */
	protected ?string $lastAction = null;

	/**
	 * The outcome distinction that state collapsing preserved
	 * (`approved` vs `done`, `cancelled` vs `terminated`).
	 *
	 * @var string|null
	 */
	protected ?string $outcome = null;

	/**
	 * Why the task is blocked, when it is.
	 *
	 * @var string|null
	 */
	protected ?string $blockedReason = null;

	/**
	 * The uuid of the task this one waits on, when it waits on one.
	 *
	 * Only the declaration is stored. Whether the task is blocked NOW is
	 * derived on read from the blocker's terminality (see
	 * {@see \OCA\OpenRegister\Service\Task\TaskInboxService::row()}), so a
	 * blocker closed by any path releases it without a second write.
	 *
	 * @var string|null
	 */
	protected ?string $blockedBy = null;
}//end trait
