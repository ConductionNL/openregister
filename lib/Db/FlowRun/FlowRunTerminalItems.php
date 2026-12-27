<?php

/**
 * OpenRegister FlowRunTerminalItems
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowRun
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

namespace OCA\OpenRegister\Db\FlowRun;

use OCA\OpenRegister\Db\FlowRun;

/**
 * Stores a finished top-level run's final items as a bounded sample plus their exact count.
 *
 * A sync run's final `items` held every item it produced (1.0 MB for 1,000
 * items, measured 22 Dec 2026). Nothing reads them back whole once the run is
 * finished, except two readers that read the in-memory run right after the
 * terminal write: a waiting parent sub-flow and a webhook response. So only the
 * STORED row is cut, on a copy of the run; the caller's run keeps every item.
 * Child runs and webhook runs are never cut: a parent can read a child back.
 * The exact count goes into the context under COUNT_KEY, tagged with the run's
 * uuid, so a retry that copies the context does not inherit it.
 *
 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-finished-top-level-run-stores-a-bounded-sample-of-its-final-items
 */
final class FlowRunTerminalItems {

	/**
	 * The context key that holds the exact number of final items of a cut run.
	 *
	 * @var string
	 */
	public const COUNT_KEY = '_itemCount';

	/**
	 * The run to store: the run itself, or a copy with its final items cut.
	 *
	 * @param FlowRun $run The run about to be persisted.
	 *
	 * @return FlowRun The run to write.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-finished-top-level-run-stores-a-bounded-sample-of-its-final-items
	 */
	public function persistable(FlowRun $run): FlowRun {
		$items = array_values($run->getItems() ?? []);
		$keep  = (new FlowRunTerminalPlaceItems())->keepFor(run: $run);
		if ($this->isCuttable(run: $run) === false || count($items) <= $keep) {
			return $run;
		}

		$stored  = clone $run;
		$counted = [self::COUNT_KEY => ['run' => $run->getUuid(), 'count' => count($items)]];
		$stored->setItems(array_slice($items, 0, $keep));
		$stored->setContext($counted + ($run->getContext() ?? []));

		return $stored;
	}//end persistable()

	/**
	 * The run to hand back after the write: the caller's run, whole, when a copy was written.
	 *
	 * @param FlowRun $original The run the caller passed.
	 * @param FlowRun $written  The run that was written.
	 *
	 * @return FlowRun The run to return.
	 */
	public function returned(FlowRun $original, FlowRun $written): FlowRun {
		if ($written !== $original) {
			$original->resetUpdatedFields();
		}

		return $original;
	}//end returned()

	/**
	 * The exact number of final items a cut run had, or null when it was not cut.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return int|null The count.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-finished-top-level-run-stores-a-bounded-sample-of-its-final-items
	 */
	public function countOf(FlowRun $run): ?int {
		$counted = (($run->getContext() ?? [])[self::COUNT_KEY] ?? null);
		if (is_array($counted) === false || ($counted['run'] ?? null) !== $run->getUuid() || is_int($counted['count'] ?? null) === false) {
			return null;
		}

		return $counted['count'];
	}//end countOf()

	/**
	 * Whether this run's stored items may be cut: terminal, top-level and not webhook-triggered.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return boolean True when the stored items may be cut.
	 */
	private function isCuttable(FlowRun $run): bool {
		return $run->isTerminal() === true && $run->getParentRunUuid() === null && $run->getTrigger() !== 'webhook';
	}//end isCuttable()
}//end class
