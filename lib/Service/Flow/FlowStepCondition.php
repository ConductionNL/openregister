<?php

/**
 * A condition any step can carry, beside its `onError`.
 *
 * "Run this one step only if X" used to need either a node with a bespoke
 * gate (object-write's `skipWhen`) or a separate `filter` step plus two
 * edges. A step may now declare, on the step itself (not in `config`, which
 * belongs to the node):
 *
 *   "condition":     a flow expression (JSONLogic), checked per item;
 *   "conditionMode": "skip" or "drop", an authored choice, never assumed.
 *
 * - skip: an item the condition does not hold for passes through unchanged;
 *   the node's own action does not run for it.
 * - drop: an item the condition does not hold for is removed, inline, as a
 *   filter step would.
 *
 * The node only ever sees the items the condition holds for. Because a gate
 * buried in a step's settings could hide a count change from the person
 * reading a run, the step's own log entry always says it, in both modes:
 * "8 in, 8 out, 3 unactioned" or "8 in, 5 out, 3 dropped".
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use UnexpectedValueException;

/**
 * Splits a step's input on its condition and accounts for the result.
 */
final class FlowStepCondition {

	/**
	 * The step key holding the condition.
	 */
	public const CONDITION = 'condition';

	/**
	 * The step key holding the mode.
	 */
	public const MODE = 'conditionMode';

	/**
	 * Items the condition does not hold for pass through unchanged.
	 */
	public const MODE_SKIP = 'skip';

	/**
	 * Items the condition does not hold for are removed.
	 */
	public const MODE_DROP = 'drop';

	/**
	 * The modes a step may declare.
	 */
	public const MODES = [self::MODE_SKIP, self::MODE_DROP];

	/**
	 * The report key the accounting is written under.
	 */
	public const REPORT_KEY = 'condition';

	/**
	 * Input index => item, for the items the condition holds for.
	 *
	 * @var array<int, array>
	 */
	private array $matched = [];

	/**
	 * Input index => item, for the items it does not hold for.
	 *
	 * @var array<int, array>
	 */
	private array $unmatched = [];

	/**
	 * How many items the step received.
	 *
	 * @var integer
	 */
	private int $received = 0;

	/**
	 * Constructor.
	 *
	 * @param mixed  $logic The condition, a flow expression.
	 * @param string $mode  One of {@see self::MODES}.
	 */
	private function __construct(
		private readonly mixed $logic,
		private readonly string $mode,
	) {

	}//end __construct()

	/**
	 * The step's condition, or null when the step declares none.
	 *
	 * A step that is not well-formed is refused at save time by the preflight
	 * ({@see self::problemWith()}); one that reaches a run anyway fails the step
	 * loudly rather than running the node on every item.
	 *
	 * @param array $step The step.
	 *
	 * @return self|null The condition, or null for an ungated step.
	 *
	 * @throws \UnexpectedValueException When the step's condition is malformed.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
	 */
	public static function fromStep(array $step): ?self {
		if (self::declares(step: $step) === false) {
			return null;
		}

		$problem = self::problemWith(step: $step);
		if ($problem !== null) {
			throw new UnexpectedValueException($problem);
		}

		return new self(logic: $step[self::CONDITION], mode: (string)$step[self::MODE]);
	}//end fromStep()

	/**
	 * Whether the step declares a condition or a mode at all.
	 *
	 * @param array $step The step.
	 *
	 * @return boolean True when either key is present and not null.
	 */
	private static function declares(array $step): bool {
		return (($step[self::CONDITION] ?? null) !== null || ($step[self::MODE] ?? null) !== null);
	}//end declares()

	/**
	 * What is wrong with the step's condition, or null when nothing is.
	 *
	 * @param array $step The step.
	 *
	 * @return string|null The problem in plain words, or null.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowExpression wraps the static json-logic engine.
	 */
	public static function problemWith(array $step): ?string {
		if (self::declares(step: $step) === false) {
			return null;
		}

		$logic = ($step[self::CONDITION] ?? null);
		$mode  = ($step[self::MODE] ?? null);

		if ($logic === null || $logic === []) {
			return 'conditionMode is set but the step has no condition.';
		}

		if (is_string($mode) === false || in_array($mode, self::MODES, true) === false) {
			return 'A step condition needs conditionMode "skip" (the item passes through) or "drop" (the item is removed).';
		}

		if (is_array($logic) === false) {
			return 'A step condition must be an expression, not a fixed value: it would answer the same for every item.';
		}

		if (FlowExpression::isValid(logic: $logic) === false) {
			return 'The step condition is not a valid expression.';
		}

		return null;
	}//end problemWith()

	/**
	 * Split the input on the condition and keep the split for {@see self::merge()}.
	 *
	 * @param array $items   The step's input items.
	 * @param array $context Run-level metadata, readable by the expression.
	 *
	 * @return array<int, array> The items the node runs on, as a list.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) FlowExpression wraps the static json-logic engine.
	 */
	public function split(array $items, array $context): array {
		$items          = array_values($items);
		$this->received = count($items);
		$this->matched  = [];
		$this->unmatched = [];

		foreach ($items as $index => $item) {
			$data = FlowExpression::documentFor(
				item: (array)$item,
				options: new FlowExpressionDataOptions(itemIndex: $index, itemCount: $this->received, context: $context)
			);

			if (FlowExpression::isTrue(logic: $this->logic, data: $data) === true) {
				$this->matched[$index] = (array)$item;
				continue;
			}

			$this->unmatched[$index] = (array)$item;
		}

		return array_values($this->matched);
	}//end split()

	/**
	 * Whether the node has anything to run on.
	 *
	 * A step that received no items at all still runs (a step can produce
	 * from nothing); a step whose every item was gated out does not.
	 *
	 * @return boolean True when the node should be called.
	 */
	public function runsNode(): bool {
		return ($this->received === 0 || $this->matched !== []);
	}//end runsNode()

	/**
	 * The step's output: what the node returned, plus, in skip mode, the items it did not run on.
	 *
	 * The node's output is normalised as the engine would, and since the node
	 * saw the matched items renumbered from 0, each output item's `pairedItem`
	 * is mapped back to the input index it really came from.
	 * Passed-through items keep their record and attachments, are paired to
	 * their own input index, and lose any upstream output tag so they take the
	 * step's normal way out.
	 *
	 * @param array $nodeOut What the node returned (empty when it was not called).
	 *
	 * @return array<int, array> The step's output items.
	 */
	public function merge(array $nodeOut): array {
		$original = array_keys($this->matched);
		$out = [];
		foreach (FlowItemShape::normalise(value: $nodeOut) as $item) {
			$out[] = $this->repaired(item: $item, original: $original);
		}

		if ($this->mode === self::MODE_DROP) {
			return $out;
		}

		foreach ($this->unmatched as $index => $item) {
			unset($item[FlowItemShape::OUTPUT]);
			$item[FlowItemShape::PAIRED_ITEM] = ['item' => $index];
			$out[] = $item;
		}

		return $out;
	}//end merge()

	/**
	 * An output item with its `pairedItem` mapped from the node's numbering to the step's.
	 *
	 * @param array           $item     A normalised item the node returned.
	 * @param array<int, int> $original Node index => step input index.
	 *
	 * @return array The item, re-paired when it named a node index.
	 */
	private function repaired(array $item, array $original): array {
		$paired = ($item[FlowItemShape::PAIRED_ITEM]['item'] ?? null);
		if (is_int($paired) === true && array_key_exists($paired, $original) === true) {
			$item[FlowItemShape::PAIRED_ITEM]['item'] = $original[$paired];
		}

		return $item;
	}//end repaired()

	/**
	 * Write the accounting onto the step's own log entry.
	 *
	 * Always, in both modes, also when nothing was gated out: the entry says
	 * the step is gated and what that did to the count.
	 *
	 * @param array $context The node context, which may carry the step report.
	 * @param int   $out     How many items the step returned.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-any-step-can-be-gated-per-item-by-a-condition
	 */
	public function report(array $context, int $out): void {
		$report = ($context[FlowStepReport::CONTEXT_KEY] ?? null);
		if ($report instanceof FlowStepReport === false) {
			return;
		}

		$gated = count($this->unmatched);
		$label = 'unactioned';
		if ($this->mode === self::MODE_DROP) {
			$label = 'dropped';
		}

		$report->put(
			key: self::REPORT_KEY,
			value: [
				'mode' => $this->mode,
				'in' => $this->received,
				'matched' => count($this->matched),
				'out' => $out,
				$label => $gated,
			]
		);
		$report->line(level: 'info', message: sprintf('%d in, %d out, %d %s', $this->received, $out, $gated, $label));
	}//end report()
}//end class
