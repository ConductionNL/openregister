<?php

/**
 * Named counts a step reports, added up into the run's summary.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The write outcomes say what a run created, updated or left alone. Some runs
 * have more to say that is not a write: how many links found no target yet,
 * how many records a dry run could only partly resolve. A step reports such a
 * number under a name of the author's choosing; the run summary adds the names
 * up over its steps, and a sub-flow step adds its children's counts to its own,
 * the same way it does with outcomes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-run-outcome-summary/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Adds named counts into a step's report and sums them.
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-run-outcome-summary/spec.md
 */
final class FlowStepCounts {

	/**
	 * The report key the counts live under.
	 */
	public const REPORT_KEY = 'counts';

	/**
	 * Two sets of counts added up, by name; anything that is not a whole number is left out.
	 *
	 * @param array $left  Counts by name.
	 * @param array $right Counts by name.
	 *
	 * @return array<string, int> The sum.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-run-outcome-summary/spec.md
	 */
	public function sum(array $left, array $right): array {
		$sum = [];
		foreach ([$left, $right] as $counts) {
			foreach ($counts as $name => $count) {
				if (is_string($name) === true && is_int($count) === true) {
					$sum[$name] = (($sum[$name] ?? 0) + $count);
				}
			}
		}

		return $sum;
	}//end sum()

	/**
	 * Add counts to what the step's report holds.
	 *
	 * @param array $context The step's context, its report at `FlowStepReport::CONTEXT_KEY`.
	 * @param array $counts  Counts by name.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-run-outcome-summary/spec.md
	 */
	public function add(array $context, array $counts): void {
		$report = ($context[FlowStepReport::CONTEXT_KEY] ?? null);
		if ($report instanceof FlowStepReport === false || $counts === []) {
			return;
		}

		$report->put(key: self::REPORT_KEY, value: $this->sum(left: (array)($report->value(key: self::REPORT_KEY) ?? []), right: $counts));
	}//end add()

	/**
	 * The counts a step declares, each summed over its items.
	 *
	 * @param array $expressions The JSONLogic expression per count name, evaluated per item.
	 * @param array $call        The items (`items`) and the context (`context`) they are evaluated against.
	 *
	 * @return array<string, int> The counts.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-run-outcome-summary/spec.md
	 */
	public function ofItems(array $expressions, array $call): array {
		$counts = [];
		foreach ($expressions as $name => $logic) {
			$counts[(string)$name] = $this->summed(logic: $logic, call: $call);
		}

		return $counts;
	}//end ofItems()

	/**
	 * One expression summed over the items.
	 *
	 * @param mixed $logic The JSONLogic expression.
	 * @param array $call  The items (`items`) and the context (`context`).
	 *
	 * @return int The sum.
	 */
	private function summed(mixed $logic, array $call): int {
		$items = (array)$call['items'];
		$expression = new FlowExpression();
		$sum = 0;
		foreach ($items as $index => $item) {
			$options = new FlowExpressionDataOptions(itemIndex: (int)$index, itemCount: count($items), context: (array)$call['context']);
			$sum += (int)$expression->evaluate(logic: $logic, data: $expression->documentFor(item: (array)$item, options: $options));
		}

		return $sum;
	}//end summed()
}//end class
