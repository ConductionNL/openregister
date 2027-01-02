<?php

/**
 * Who a task is for and when it is due: performer, candidates, mandate, deadlines and SLA.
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

use DateTime;

/**
 * Who a task is for and when it is due: performer, candidates, mandate, deadlines and SLA.
 *
 * The properties stay Task columns: Nextcloud's Entity reads and writes them through
 * its magic accessors, which see a trait's properties as the class's own.
 */
trait TaskRoutingFields {
	/**
	 * user|group|agent|worker (extensible — see PERFORMER_TYPES).
	 *
	 * @var string|null
	 */
	protected ?string $performerType = null;

	/**
	 * The resolved current holder; empty while pooled.
	 *
	 * @var string|null
	 */
	protected ?string $assignee = null;

	/**
	 * Candidate uids — the readable half of the pool; the index half lives in
	 * `openregister_task_candidates` and one write path maintains both.
	 *
	 * @var array|null
	 */
	protected ?array $candidateUsers = null;

	/**
	 * Candidate group ids.
	 *
	 * @var array|null
	 */
	protected ?array $candidateGroups = null;

	/**
	 * A role name resolved to people at authorization time.
	 *
	 * @var string|null
	 */
	protected ?string $candidateRole = null;

	/**
	 * single-role|or-set|hierarchical|round-robin|least-loaded.
	 *
	 * @var string|null
	 */
	protected ?string $routingStrategy = null;

	/**
	 * Performer used when the strategy resolves to nobody. Absent one, the
	 * task stays POOLED — never implicitly assigned.
	 *
	 * @var string|null
	 */
	protected ?string $routingFallback = null;

	/**
	 * The original performer a delegate acts for.
	 *
	 * @var string|null
	 */
	protected ?string $onBehalfOf = null;

	/**
	 * The authority a delegation relies on.
	 *
	 * @var string|null
	 */
	protected ?string $mandate = null;

	/**
	 * The verb a delegate must hold on the task's subject to receive it
	 * (tasks-delegation-and-substitution). Null means the subject's read verb.
	 *
	 * @var string|null
	 */
	protected ?string $requiredMandate = null;

	/**
	 * The authority a delegation was granted on: `{verb, source, rule, until}`,
	 * recorded by TaskMandateGuard when the delegate was let through.
	 *
	 * @var array|null
	 */
	protected ?array $mandateEvidence = null;

	/**
	 * Who asked for this work. Distinct from the performer.
	 *
	 * @var string|null
	 */
	protected ?string $requester = null;

	/**
	 * Read visibility only; no lifecycle rights whatsoever.
	 *
	 * @var array|null
	 */
	protected ?array $watchers = null;

	/**
	 * Earliest sensible start. Stored here, interpreted by
	 * flow-business-timers.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $startAt = null;

	/**
	 * ADVISORY deadline: passing it changes reporting, never state.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $dueAt = null;

	/**
	 * ENFORCING deadline: passing it makes the task eligible for automatic
	 * termination (the sweep itself belongs to flow-business-timers).
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $expiresAt = null;

	/**
	 * Declared behaviour when the enforcing deadline passes: one value of
	 * the reserved timer-outcome vocabulary (skip|error|dead_letter). Null
	 * means no declared behaviour — the bare deadline enforces nothing.
	 *
	 * @var string|null
	 */
	protected ?string $onTimeout = null;

	/**
	 * Declared behaviour on a rejecting completion: one value of the
	 * reserved timer-outcome vocabulary. Only `dead_letter` reroutes the
	 * record; `skip` and `error` are the resuming consumer's contract.
	 *
	 * @var string|null
	 */
	protected ?string $onReject = null;

	/**
	 * SLA magnitude. Stored, not interpreted here.
	 *
	 * @var integer|null
	 */
	protected ?int $slaValue = null;

	/**
	 * SLA unit. Stored, not interpreted here.
	 *
	 * @var string|null
	 */
	protected ?string $slaUnit = null;

	/**
	 * Compliance period in days. Stored, not interpreted here.
	 *
	 * @var integer|null
	 */
	protected ?int $compliancePeriodDays = null;

	/**
	 * Until when the task is suspended. Stored, not interpreted here.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $suspendedUntil = null;

	/**
	 * Recurrence rule. Stored, not interpreted here.
	 *
	 * @var string|null
	 */
	protected ?string $recurrence = null;

	/**
	 * low|normal|high|urgent — the one normalised scale.
	 *
	 * @var string|null
	 */
	protected ?string $priority = 'normal';
}//end trait
