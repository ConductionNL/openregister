<?php

/**
 * The task data one position of a task sequence is provisioned as: its
 * text, routing, anchor fields, form and sequence place.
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
 * The task one position of a sequence is provisioned as.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 */
final class PositionTaskData {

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
	public function of(TaskSequence $sequence, ChainPosition $position): array {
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
	}//end of()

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
