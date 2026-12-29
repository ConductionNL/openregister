<?php

/**
 * The ordered task sequence: provision, advance, reject, terminate.
 *
 * The task equivalent of the twenty lines at the retired
 * `ApprovalService.php:193-204`, made explicit, authorized and audited
 * (flow-approval-consolidation design D-1). A sequence is ordinal on
 * purpose: no branching, no parallelism, no timers of its own. An approval
 * that needs a graph uses `openregister.user-task` nodes in a real flow.
 *
 * Every task mutation goes through {@see TaskService}'s lifecycle verbs;
 * this service never writes a task row directly. Progression is driven by
 * {@see \OCA\OpenRegister\Listener\TaskSequenceProgressListener} observing
 * committed task terminality, so the next position is enabled in the SAME
 * request as the completing decision.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskSequence;
use Psr\Log\LoggerInterface;

/**
 * Provisions and progresses ordered task sequences.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TaskState is the published, stateless
 * state vocabulary.
 */
class TaskSequenceService implements TaskSequenceServiceInterface {

	/**
	 * The system actor prefix a sequence writes into task audits.
	 *
	 * @var string
	 */
	public const ACTOR_PREFIX = 'task-sequence:';

	/**
	 * Progresses a sequence when one of its tasks ends.
	 *
	 * @var TaskSequenceProgress
	 */
	private readonly TaskSequenceProgress $progress;

	/**
	 * Constructor.
	 *
	 * @param TaskSequenceServices $services The sequence rows, the read-only
	 *                                       position reader, the authorized
	 *                                       task lifecycle and the dispatcher.
	 * @param LoggerInterface $logger Diagnostics.
	 */
	public function __construct(
		private readonly TaskSequenceServices $services,
		LoggerInterface $logger,
	) {
		$this->progress = new TaskSequenceProgress(services: $services, logger: $logger);
	}//end __construct()

	/**
	 * Provision a sequence from a compiled template.
	 *
	 * Creates every position and enables ONLY the first. The template
	 * snapshot and the resolved tier are FROZEN onto the sequence row, so a
	 * schema edit or an amount edit cannot re-shape or re-route an approval
	 * that is already running (design D-3).
	 *
	 * @param ResolvedChain  $chain  The compiled template
	 *                               ({@see \OCA\OpenRegister\Service\ApprovalChainAnnotationInstaller::compile()})
	 *                               and the resolved amount tier, or null for every declared position.
	 * @param SequenceAnchor $anchor The object the approval is about, who asked, its register, and optional flow provenance.
	 *
	 * @return TaskSequence The provisioned, running sequence.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	#[\Override]
	public function provision(ResolvedChain $chain, SequenceAnchor $anchor): TaskSequence {
		$sequence = (new TaskSequenceRows())->open(chain: $chain, anchor: $anchor);

		return $this->insertWithPositions(sequence: $sequence, chain: $chain);
	}//end provision()

	/**
	 * The approval chain a sequence walks: a compiled template and its resolved tier.
	 *
	 * Built here, so callers outside this component never name the chain class.
	 *
	 * @param array<string, mixed>                  $template      The compiled template.
	 * @param array<int, array<string, mixed>>|null $tierPositions The resolved amount tier, or null for every declared position.
	 *
	 * @return ResolvedChain The chain, to hand to {@see provision()}.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	#[\Override]
	public function chain(array $template, ?array $tierPositions = null): ResolvedChain {
		return new ResolvedChain(template: $template, tierPositions: $tierPositions);
	}//end chain()

	/**
	 * What a sequence is about: the object, the requester and the register.
	 *
	 * Built here, so callers outside this component never name the anchor class.
	 *
	 * @param string      $objectUuid  The object the approval is about.
	 * @param string|null $requesterId Who attempted the gated transition.
	 * @param int|null    $registerId  The anchor's register.
	 *
	 * @return SequenceAnchor The anchor, to hand to {@see provision()}.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	#[\Override]
	public function anchorOf(string $objectUuid, ?string $requesterId, ?int $registerId = null): SequenceAnchor {
		return new SequenceAnchor(objectUuid: $objectUuid, requesterId: $requesterId, registerId: $registerId);
	}//end anchorOf()

	/**
	 * Insert the sequence, then import one task per position, the first enabled.
	 *
	 * @param TaskSequence  $sequence The unsaved row.
	 * @param ResolvedChain $chain    The compiled template and the positions to provision.
	 *
	 * @return TaskSequence The inserted sequence.
	 */
	private function insertWithPositions(TaskSequence $sequence, ResolvedChain $chain): TaskSequence {
		$sequence = $this->services->sequences->insert($sequence);
		$this->importPositions(sequence: $sequence, chain: $chain);

		return $sequence;
	}//end insertWithPositions()

	/**
	 * Import one task per position of the chain, in order, created by the sequence's requester.
	 *
	 * @param TaskSequence  $sequence The inserted sequence.
	 * @param ResolvedChain $chain    The chain and its template.
	 *
	 * @return void
	 */
	private function importPositions(TaskSequence $sequence, ResolvedChain $chain): void {
		$positions = $chain->positions();
		$creator   = ($sequence->getRequesterId() ?? self::ACTOR_PREFIX . (string)$sequence->getUuid());
		$index     = 0;
		$taskData  = new PositionTaskData();
		foreach ($positions as $position) {
			$index++;
			$snapshot = $this->positionSnapshot(position: $position, template: $chain->template);
			$this->services->tasks->import(
				data: $taskData->of(sequence: $sequence, position: new ChainPosition(snapshot: $snapshot, index: $index, count: count($positions))),
				actor: $creator
			);
		}
	}//end importPositions()

	/**
	 * A position as frozen onto its task, carrying the chain's declared
	 * approving set so the task alone tells what approves it.
	 *
	 * @param array<string, mixed> $position The declared position.
	 * @param array<string, mixed> $template The compiled template.
	 *
	 * @return array<string, mixed> The position, with `approvingOutcomes` when declared.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-human-in-the-loop-semantic-is-not-retired-until-it-has-a-named-home
	 */
	private function positionSnapshot(array $position, array $template): array {
		$approving = TaskState::approvingSet(declared: ($template['approvingOutcomes'] ?? null));
		if ($approving !== []) {
			$position['approvingOutcomes'] = $approving;
		}

		return $position;
	}//end positionSnapshot()

	/**
	 * Progress a sequence after one of its tasks reached a terminal state.
	 *
	 * Called in the SAME request as the completing decision, after the
	 * task's own transaction committed. Three paths:
	 *
	 * - an approving completion enables the next position, or completes the
	 *   sequence and dispatches {@see TaskSequenceCompletedEvent}
	 * - a rejecting completion closes the sequence as rejected (KEPT, never
	 *   deleted; design D-5) and terminates every remaining task with a
	 *   reason naming the rejecting position
	 * - a completion that neither approves nor rejects closes the sequence as
	 *   undecided, terminates the remainder and dispatches
	 *   {@see TaskSequenceUndecidedEvent}
	 * - any other terminal end (cancelled, terminated, disabled) closes the
	 *   sequence as terminated and terminates the remainder
	 *
	 * An outcome approves only when it is in the frozen template's
	 * `approvingOutcomes`, or in {@see TaskState::APPROVING_OUTCOMES} when the
	 * template declares none.
	 *
	 * Idempotent: a terminal sequence absorbs every further report, which is
	 * exactly what the remainder-termination fan-out produces.
	 *
	 * @param Task $task The sequence task as persisted in a terminal state.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-rejection-terminates-the-sequence-and-every-task-it-still-owns
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-a-completion-that-neither-approves-nor-rejects-ends-the-sequence-as-undecided
	 */
	#[\Override]
	public function onTaskTerminal(Task $task): void {
		$this->progress->onTaskTerminal(task: $task);
	}//end onTaskTerminal()

}//end class
