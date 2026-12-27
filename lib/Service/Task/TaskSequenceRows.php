<?php

/**
 * Builds the unsaved row of a new task sequence: the frozen template, the
 * resolved tier, what it is about and its flow provenance.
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

use OCA\OpenRegister\Db\TaskSequence;
use Symfony\Component\Uid\Uuid;

/**
 * Builds the unsaved row a task sequence is provisioned from.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
 */
final class TaskSequenceRows {

	/**
	 * A new, opened sequence row for a chain and its anchor.
	 *
	 * @param ResolvedChain  $chain  The compiled template and the resolved tier, or null.
	 * @param SequenceAnchor $anchor The object the approval is about, who asked, its register and provenance.
	 *
	 * @return TaskSequence The unsaved row.
	 *
	 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-an-approval-is-an-ordered-task-sequence-with-one-position-enabled-at-a-time
	 */
	public function open(ResolvedChain $chain, SequenceAnchor $anchor): TaskSequence {
		$sequence = self::newSequence(chain: $chain);
		self::anchor(sequence: $sequence, anchor: $anchor);
		self::opened(sequence: $sequence, provenance: $anchor->provenance);

		return $sequence;
	}//end open()

	/**
	 * A new sequence row carrying the frozen template and, when given, the resolved tier.
	 *
	 * @param ResolvedChain $chain The compiled template, its positions and the resolved tier, or null.
	 *
	 * @return TaskSequence The unsaved row.
	 */
	private static function newSequence(ResolvedChain $chain): TaskSequence {
		$template = $chain->template;
		$sequence = new TaskSequence();
		$sequence->setUuid(Uuid::v4()->toRfc4122());
		$sequence->setTemplateId((string)($template['templateId'] ?? ''));
		$sequence->setTemplateVersion((int)($template['templateVersion'] ?? 1));
		$sequence->setTemplateSnapshot($template);
		$sequence->setSchemaId(self::schemaIdOf(template: $template));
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
	private static function schemaIdOf(array $template): ?int {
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
	private static function anchor(TaskSequence $sequence, SequenceAnchor $anchor): void {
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
	private static function opened(TaskSequence $sequence, ?SequenceProvenance $provenance): void {
		$sequence->setRunUuid($provenance?->runUuid);
		$sequence->setNodeId($provenance?->nodeId);
		$sequence->openNow();
	}//end opened()
}//end class
