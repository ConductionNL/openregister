<?php

/**
 * Transactional write of the missing items of one ensure call.
 *
 * Inserts each missing item with its state, audit and imported history.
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

use DateTime;
use OCA\OpenRegister\Db\CaseItem;
use Throwable;

/**
 * Inserts the items an ensure call found missing, in one transaction.
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
 */
final class CasePlanEnsureWriter {

	/**
	 * Constructor.
	 *
	 * @param CasePlanStore $store The plan-item table, the append-only audit and the transaction.
	 * @param CasePlanDefinition $definitions The one definition validator.
	 */
	public function __construct(
		private readonly CasePlanStore $store,
		private readonly CasePlanDefinition $definitions,
	) {

	}//end __construct()

	/**
	 * Insert the missing items in one transaction.
	 *
	 * @param array<int, array<string, mixed>> $nodes The validated top level.
	 * @param CaseEnsureRun                    $run   The insertion, history and existing rows; collects created and kept keys.
	 *
	 * @return void
	 *
	 * @throws Throwable Whatever failed, after rolling back.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	public function write(array $nodes, CaseEnsureRun $run): void {
		$this->store->db->beginTransaction();
		try {
			foreach ($nodes as $position => $node) {
				$this->ensureNode(placed: new CasePlanPlacement(node: $node, parentId: null, position: (int)$position), run: $run);
			}

			$this->store->db->commit();
		} catch (Throwable $failure) {
			$this->store->db->rollBack();
			throw $failure;
		}
	}//end write()

	/**
	 * Ensure one placed node and recurse into a stage's children.
	 *
	 * @param CasePlanPlacement $placed The validated node, its containing stage's row id and its position.
	 * @param CaseEnsureRun     $run    The insertion, history and existing rows; collects created and kept keys.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	private function ensureNode(CasePlanPlacement $placed, CaseEnsureRun $run): void {
		$key = (string)$placed->node['key'];
		$row = ($run->existing[$key] ?? null);
		if ($row instanceof CaseItem === true) {
			$run->kept[] = $key;
		}

		if ($row instanceof CaseItem === false) {
			$row = $this->insert(placed: $placed, run: $run);
			$run->created[] = $key;
		}

		foreach (($placed->node['children'] ?? []) as $position => $child) {
			$this->ensureNode(placed: new CasePlanPlacement(node: $child, parentId: (int)$row->getId(), position: (int)$position), run: $run);
		}
	}//end ensureNode()

	/**
	 * Insert one missing item with its recorded state, its creation audit and
	 * its imported history.
	 *
	 * @param CasePlanPlacement $placed The validated node, its containing stage's row id and its position.
	 * @param CaseEnsureRun     $run    The insertion every row is built from and the history.
	 *
	 * @return CaseItem The inserted row.
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	private function insert(CasePlanPlacement $placed, CaseEnsureRun $run): CaseItem {
		$row = $this->definitions->rowFrom(placed: $placed, insertion: $run->insertion);
		self::carryState(row: $row, node: $placed->node);
		$persisted = $this->store->items->insert($row);
		foreach ($run->history->auditsFor(item: $persisted, actor: (string)$run->insertion->actor) as $audit) {
			$this->store->audits->insert($audit);
		}

		return $persisted;
	}//end insert()

	/**
	 * Put the state a node carries on its unsaved row; a row that is past
	 * `available` is stamped as entered now.
	 *
	 * @param CaseItem $row The unsaved row.
	 * @param array<string, mixed> $node The validated node.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-cases/spec.md#requirement-plan-items-can-be-ensured-convergently-with-their-recorded-states
	 */
	private static function carryState(CaseItem $row, array $node): void {
		$state = (string)($node['state'] ?? CaseItem::STATE_AVAILABLE);
		$row->setState($state);
		$row->setIsTerminal(in_array($state, CaseItem::TERMINAL_STATES, true));
		if ($state !== CaseItem::STATE_AVAILABLE) {
			$row->setEnteredAt(new DateTime());
		}
	}//end carryState()

}//end class
