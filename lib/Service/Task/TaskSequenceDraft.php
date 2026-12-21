<?php

/**
 * The rows an ordered task sequence is provisioned as: the sequence itself and one task per position.
 *
 * Pure builders split off {@see TaskSequenceService}: no lookups, no writes.
 * The service inserts what these return.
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

/**
 * Builds the unsaved sequence row and the task data of each of its positions.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 */
final class TaskSequenceDraft {

	/**
	 * The unsaved sequence row: the frozen template and tier, its anchor, and its provenance, opened now.
	 *
	 * @param ResolvedChain  $chain  The compiled template and the resolved amount tier, or null.
	 * @param SequenceAnchor $anchor The object the approval is about, who asked, its register, and optional flow provenance.
	 * @param string         $uuid   The new sequence's uuid.
	 *
	 * @return TaskSequence The unsaved, open row.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	public function sequence(ResolvedChain $chain, SequenceAnchor $anchor, string $uuid): TaskSequence {
		$sequence = $this->newSequence(chain: $chain, uuid: $uuid);
		$this->anchor(sequence: $sequence, anchor: $anchor);
		$this->open(sequence: $sequence, provenance: $anchor->provenance);

		return $sequence;
	}//end sequence()

	/**
	 * A new sequence row carrying the frozen template and, when given, the resolved tier.
	 *
	 * @param ResolvedChain $chain The compiled template, its positions and the resolved tier, or null.
	 * @param string        $uuid  The new sequence's uuid.
	 *
	 * @return TaskSequence The unsaved row.
	 */
	private function newSequence(ResolvedChain $chain, string $uuid): TaskSequence {
		$template = $chain->template;
		$sequence = new TaskSequence();
		$sequence->setUuid($uuid);
		$sequence->setTemplateId((string)($template['templateId'] ?? ''));
		$sequence->setTemplateVersion((int)($template['templateVersion'] ?? 1));
		$sequence->setTemplateSnapshot($template);
		$sequence->setSchemaId($this->schemaIdOf(template: $template));
		$sequence->setChainKey((string)($template['name'] ?? ''));
		if ($chain->tierPositions !== null) {
			$sequence->setResolvedTier(['positions' => $chain->tierPositions]);
		}

		$sequence->setPositionCursor((int)(($chain->positions()[0]['order'] ?? 1)));

		return $sequence;
	}//end newSequence()

	/**
	 * The schema id a template declares, as an int, or null.
	 *
	 * @param array<string, mixed> $template The compiled template.
	 *
	 * @return int|null The schema id.
	 */
	private function schemaIdOf(array $template): ?int {
		$schemaId = ($template['schemaId'] ?? null);
		if ($schemaId === null) {
			return null;
		}

		return (int)$schemaId;
	}//end schemaIdOf()

	/**
	 * Record what the approval is about and who asked for it.
	 *
	 * @param TaskSequence   $sequence The unsaved row.
	 * @param SequenceAnchor $anchor   The object the approval is about, who asked, and its register.
	 *
	 * @return void
	 */
	private function anchor(TaskSequence $sequence, SequenceAnchor $anchor): void {
		$sequence->setAnchorObjectUuid($anchor->objectUuid);
		$sequence->setRegisterId($anchor->registerId);
		$sequence->setRequesterId($anchor->requesterId);
	}//end anchor()

	/**
	 * Record the flow provenance and open the sequence now.
	 *
	 * @param TaskSequence            $sequence   The unsaved row.
	 * @param SequenceProvenance|null $provenance Optional flow-run and node provenance.
	 *
	 * @return void
	 */
	private function open(TaskSequence $sequence, ?SequenceProvenance $provenance): void {
		$sequence->setRunUuid($provenance?->runUuid);
		$sequence->setNodeId($provenance?->nodeId);
		$sequence->openNow();
	}//end open()

	/**
	 * The task one position is provisioned as.
	 *
	 * @param TaskSequence  $sequence The inserted sequence.
	 * @param ChainPosition $position The position as frozen onto its task, its 1-based place and the chain's length.
	 *
	 * @return array<string, mixed> The task data.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	public function positionTask(TaskSequence $sequence, ChainPosition $position): array {
		return $this->stepText(sequence: $sequence, position: $position)
			+ $this->routing(position: $position)
			+ $this->anchorFields(sequence: $sequence)
			+ $this->formOf(position: $position)
			+ [
				'templateSnapshot' => $position->snapshot,
				'sequenceUuid' => $sequence->getUuid(),
				'sequencePosition' => $position->order(),
				'runUuid' => $sequence->getRunUuid(),
				'nodeId' => $sequence->getNodeId(),
			];
	}//end positionTask()

	/**
	 * The form a position task presents, when its position declares one.
	 *
	 * The compiled position already carries the form in record shape
	 * ({@see ApprovalPositionForm}); the task gets it under `metadata.form`,
	 * where `TaskService::import()` refuses one that cannot be rendered and
	 * the completion path reads it. Copied, not referenced: an open task keeps
	 * the form it was opened with when the chain changes later.
	 *
	 * @param ChainPosition $position The position as frozen onto its task.
	 *
	 * @return array<string, mixed> `['metadata' => ['form' => ...]]`, or nothing.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-position-may-declare-the-form-its-task-presents
	 */
	private function formOf(ChainPosition $position): array {
		$form = ($position->snapshot['form'] ?? null);
		if (is_array($form) === false || $form === []) {
			return [];
		}

		return ['metadata' => ['form' => $form]];
	}//end formOf()

	/**
	 * A position task's title and description.
	 *
	 * @param TaskSequence  $sequence The sequence.
	 * @param ChainPosition $position The position: its ordinal and how many positions the sequence has.
	 *
	 * @return array{title: string, description: string} The text.
	 */
	private function stepText(TaskSequence $sequence, ChainPosition $position): array {
		$chainKey = (string)$sequence->getChainKey();
		$order = $position->order();
		$count = $position->count;

		return [
			'title' => sprintf('Approve %s (step %d of %d)', $chainKey, $order, $count),
			'description' => sprintf(
				'Approval step %d of %d for %s on object %s.',
				$order,
				$count,
				$chainKey,
				(string)$sequence->getAnchorObjectUuid()
			),
		];
	}//end stepText()

	/**
	 * Who a position task is offered to, and whether it starts enabled.
	 *
	 * @param ChainPosition $position The position and its 1-based place in the list.
	 *
	 * @return array<string, mixed> The state and routing fields.
	 */
	private function routing(ChainPosition $position): array {
		$state = Task::STATE_AVAILABLE;
		if ($position->index === 1) {
			$state = Task::STATE_ENABLED;
		}

		return [
			'state' => $state,
			'performerType' => Task::PERFORMER_GROUP,
			'candidateGroups' => [trim((string)($position->snapshot['role'] ?? ''))],
			'routingStrategy' => 'single-role',
		];
	}//end routing()

	/**
	 * The requester, anchor and template identity every position task carries.
	 *
	 * @param TaskSequence $sequence The sequence.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function anchorFields(TaskSequence $sequence): array {
		return [
			'requester' => $sequence->getRequesterId(),
			'objectUuid' => $sequence->getAnchorObjectUuid(),
			'registerId' => $sequence->getRegisterId(),
			'schemaId' => $sequence->getSchemaId(),
			'templateId' => $sequence->getTemplateId(),
			'templateVersion' => $sequence->getTemplateVersion(),
		];
	}//end anchorFields()
}//end class
