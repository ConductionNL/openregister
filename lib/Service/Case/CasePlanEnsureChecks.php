<?php

/**
 * Validation of an ensure call against the lifecycle table and the rows already held.
 *
 * Each check refuses on the first bad value, before anything is written.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Case
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Case;

use OCA\OpenRegister\Db\CaseItem;
use OCA\OpenRegister\Exception\CaseValidationException;

/**
 * The refusals of one ensure call: carried states, anchors and types.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
 */
final class CasePlanEnsureChecks {

	/**
	 * Constructor.
	 *
	 * @param CasePlanTransitions $transitions The one lifecycle table.
	 */
	public function __construct(
		private readonly CasePlanTransitions $transitions,
	) {

	}//end __construct()

	/**
	 * The rows the object already has, by key, each checked against the call's anchor.
	 *
	 * @param array<int, CaseItem> $rows The rows the object holds.
	 * @param CaseAnchor $anchor The anchoring object and the call's register and schema.
	 *
	 * @return array<string, CaseItem> The existing rows by key.
	 *
	 * @throws CaseValidationException On another anchor.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	public function existing(array $rows, CaseAnchor $anchor): array {
		$existing = [];
		foreach ($rows as $row) {
			$this->checkAnchor(row: $row, anchor: $anchor);
			$existing[(string)$row->getItemKey()] = $row;
		}

		return $existing;
	}//end existing()

	/**
	 * Every node's state must be one its type can reach from `available`.
	 *
	 * @param array<int, array<string, mixed>> $nodes A level of validated nodes.
	 * @param array<string, string> $types Collects key => type.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException Naming the item, its type and the state.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	public function states(array $nodes, array &$types): void {
		foreach ($nodes as $node) {
			$this->checkState(node: $node);
			$types[(string)$node['key']] = (string)$node['type'];
			$this->states(nodes: ($node['children'] ?? []), types: $types);
		}
	}//end states()

	/**
	 * One node's recorded state must be one its type can reach.
	 *
	 * @param array<string, mixed> $node A validated node: its key, its plan-item type and the state it carries.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException Naming the item, its type and the state.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	private function checkState(array $node): void {
		$key = (string)$node['key'];
		$type = (string)$node['type'];
		$state = (string)($node['state'] ?? CaseItem::STATE_AVAILABLE);
		$reachable = $this->reachable(type: $type);
		if (in_array($state, $reachable, true) === false) {
			throw new CaseValidationException(
				message: sprintf("'%s' (%s) cannot carry state '%s'; its lifecycle reaches %s.", $key, $type, $state, implode(', ', $reachable))
			);
		}
	}//end checkState()

	/**
	 * The states a type can be in: `available` and everything the table
	 * reaches from it.
	 *
	 * @param string $type The plan-item type.
	 *
	 * @return array<int, string> The reachable states.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	private function reachable(string $type): array {
		$seen = [CaseItem::STATE_AVAILABLE];
		$queue = [CaseItem::STATE_AVAILABLE];
		while ($queue !== []) {
			$from = array_shift($queue);
			foreach ($this->transitions->targetsFor(type: $type, from: $from) as $target) {
				if (in_array($target, $seen, true) === false) {
					$seen[] = $target;
					$queue[] = $target;
				}
			}
		}

		return $seen;
	}//end reachable()

	/**
	 * A plan is anchored to ONE object: an existing row that names another
	 * register or schema refuses the call.
	 *
	 * @param CaseItem $row An existing row.
	 * @param CaseAnchor $anchor The call's register and schema.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException On a mismatch.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	private function checkAnchor(CaseItem $row, CaseAnchor $anchor): void {
		if ($this->anchorDiffers(row: $row, anchor: $anchor) === true) {
			throw new CaseValidationException(
				message: sprintf(
					'The plan on this object is anchored to register %d schema %d, not register %d schema %d.',
					(int)$row->getRegisterId(),
					(int)$row->getSchemaId(),
					(int)$anchor->registerId,
					(int)$anchor->schemaId
				)
			);
		}
	}//end checkAnchor()

	/**
	 * Whether a plan row is anchored to another register or schema than the one asked for.
	 *
	 * @param CaseItem   $row    The plan row.
	 * @param CaseAnchor $anchor The register and schema asked for (either may be unknown).
	 *
	 * @return bool True when a known side differs.
	 */
	private function anchorDiffers(CaseItem $row, CaseAnchor $anchor): bool {
		$registerDiffers = $this->differs(asked: $anchor->registerId, held: $row->getRegisterId());
		$schemaDiffers   = $this->differs(asked: $anchor->schemaId, held: $row->getSchemaId());

		return ($registerDiffers === true || $schemaDiffers === true);
	}//end anchorDiffers()

	/**
	 * Whether a known asked id and a known held id are different.
	 *
	 * @param int|null $asked The id the call asked for, or null when unknown.
	 * @param int|null $held  The id the row holds, or null when unknown.
	 *
	 * @return bool True when both are known and differ.
	 */
	private function differs(?int $asked, ?int $held): bool {
		return ($asked !== null && $held !== null && $held !== $asked);
	}//end differs()

	/**
	 * An item that exists keeps its type: ensuring it as another is refused.
	 *
	 * @param array<string, string> $types The definition's key => type.
	 * @param array<string, CaseItem> $existing The existing rows by key.
	 *
	 * @return void
	 *
	 * @throws CaseValidationException Naming the key and both types.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	public function types(array $types, array $existing): void {
		foreach ($types as $key => $type) {
			if (isset($existing[$key]) === true && $existing[$key]->getPlanItemType() !== $type) {
				throw new CaseValidationException(
					message: sprintf("'%s' exists as a %s on this object; it cannot be ensured as a %s.", $key, (string)$existing[$key]->getPlanItemType(), $type)
				);
			}
		}
	}//end types()

}//end class
