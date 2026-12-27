<?php

/**
 * A repeat step that runs in slices: a bounded number of passes per process.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A backfill of a million records cannot finish in one request or one worker
 * job. With `passesPerRun` or `maxSecondsPerRun` the repeat step keeps where it
 * is (the next pass and the next page cursor) in its resume slot after every
 * pass, and once a slice is used up it suspends the run to resume at once. The
 * flow worker picks the run up in a new process, and the step goes on from the
 * page it kept. One run, one log, one summary; a pass that fails leaves the
 * slot at the last completed pass, so a retry goes on from there.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use DateTime;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use UnexpectedValueException;

/**
 * Where a sliced repeat step starts, what it keeps after a pass, and when it pauses.
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */
final class IterationSlice {

	/**
	 * The keys that make a repeat step run in slices.
	 */
	public const SLICE_KEYS = ['passesPerRun', 'maxSecondsPerRun'];

	/**
	 * The seconds a slice runs when only `passesPerRun` is set.
	 */
	public const DEFAULT_MAX_SECONDS = 600;

	/**
	 * The resume slot key of the progress a run list shows.
	 */
	public const PROGRESS_KEY = FlowRun::PROGRESS_KEY;

	/**
	 * The step's resume slot, or null when the run keeps none.
	 *
	 * @var FlowNodeResumeState|null
	 */
	private readonly ?FlowNodeResumeState $slot;

	/**
	 * The pass this slice started at.
	 *
	 * @var int
	 */
	private readonly int $firstPass;

	/**
	 * When this slice started, in nanoseconds.
	 *
	 * @var float
	 */
	private readonly float $startedAt;

	/**
	 * Which slice of the run this is, counting from 1.
	 *
	 * @var int
	 */
	private readonly int $slice;

	/**
	 * Read the step's slicing and where an earlier slice stopped.
	 *
	 * @param NodeInvocation $step The repeat step's invocation.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function __construct(private readonly NodeInvocation $step) {
		$slot = ($step->context[FlowNodeResumeState::CONTEXT_KEY] ?? null);
		if ($slot instanceof FlowNodeResumeState === false) {
			$slot = null;
		}

		$this->slot = $slot;
		$this->firstPass = (int)($this->slot?->get(key: 'index', default: 0) ?? 0);
		$this->slice = ((int)(((array)($this->slot?->get(key: self::PROGRESS_KEY) ?? []))['slices'] ?? 0) + 1);
		$this->startedAt = (float)hrtime(true);
	}//end __construct()

	/**
	 * Whether the step runs in slices: it sets `passesPerRun` or `maxSecondsPerRun`.
	 *
	 * @return bool True when it does.
	 */
	private function isSliced(): bool {
		return array_intersect_key($this->step->config, array_flip(self::SLICE_KEYS)) !== [];
	}//end isSliced()

	/**
	 * The pass to start at: 0, or the one after the last pass an earlier slice completed.
	 *
	 * @return int The pass index.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function firstPass(): int {
		return $this->firstPass;
	}//end firstPass()

	/**
	 * The page cursor to start at, or null for the first page.
	 *
	 * @return mixed The cursor.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function firstCursor(): mixed {
		return $this->slot?->get(key: 'cursor');
	}//end firstCursor()

	/**
	 * Keep where the step is after a completed pass, and pause the run once the slice is used up.
	 *
	 * @param int                 $next The pass to run next.
	 * @param FlowPageCursor|null $page The cursor of the pass that completed, null when paging by index.
	 *
	 * @return void
	 *
	 * @throws FlowSuspension When the slice is used up.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	public function passed(int $next, ?FlowPageCursor $page): void {
		if ($this->isSliced() === false || $this->slot === null) {
			return;
		}

		$this->slot->merge(values: ['index' => $next, 'cursor' => $page?->nextCursor()]);
		$this->slot->set(key: self::PROGRESS_KEY, value: ['passesDone' => $next, 'cursor' => $page?->nextCursor(), 'slices' => $this->slice]);
		if ($this->isUsedUp(next: $next) === true) {
			$this->suspend(next: $next);
		}
	}//end passed()

	/**
	 * Whether this slice has run its passes or its seconds.
	 *
	 * @param int $next The pass to run next.
	 *
	 * @return bool True when the run must pause.
	 */
	private function isUsedUp(int $next): bool {
		$passes = $this->size(key: 'passesPerRun', default: 0);
		if ($passes > 0 && ($next - $this->firstPass) >= $passes) {
			return true;
		}

		$seconds = $this->size(key: 'maxSecondsPerRun', default: self::DEFAULT_MAX_SECONDS);

		return (((float)hrtime(true) - $this->startedAt) / 1.0e9) >= (float)$seconds;
	}//end isUsedUp()

	/**
	 * A slice size: the configured number, or the value its `{{ path }}` placeholder names on the step's first input item.
	 *
	 * @param string $key     `passesPerRun` or `maxSecondsPerRun`.
	 * @param int    $default The size when the key is not set.
	 *
	 * @return int The size.
	 *
	 * @throws UnexpectedValueException When a placeholder resolves to anything but a positive whole number.
	 *
	 * @spec openspec/changes/flow-slice-size-from-input/specs/flow-iteration/spec.md
	 */
	private function size(string $key, int $default): int {
		$value = ($this->step->config[$key] ?? null);
		if ($value === null) {
			return $default;
		}

		$size = self::wholeNumber(value: $this->resolved(value: $value));
		if ($size === null) {
			throw new UnexpectedValueException(sprintf('The "%s" field must resolve to a positive whole number on the item that enters the step.', $key));
		}

		return $size;
	}//end size()

	/**
	 * A configured value, with a `{{ path }}` placeholder resolved on the step's first input item.
	 *
	 * @param mixed $value The configured value.
	 *
	 * @return mixed The resolved value.
	 */
	private function resolved(mixed $value): mixed {
		if (is_string($value) === false) {
			return $value;
		}

		return FlowValueTemplate::render(value: $value, json: (array)($this->step->items[0]['json'] ?? []));
	}//end resolved()

	/**
	 * A value as a positive whole number, or null when it is not one.
	 *
	 * @param mixed $value A number or a string of digits.
	 *
	 * @return int|null The number.
	 */
	private static function wholeNumber(mixed $value): ?int {
		if (is_int($value) === false && is_string($value) === false) {
			return null;
		}

		$number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

		if (is_int($number) === false) {
			return null;
		}

		return $number;
	}//end wholeNumber()

	/**
	 * Pause the run, to resume at once in a new process from the pass kept in the slot.
	 *
	 * @param int $next The pass to run next.
	 *
	 * @return never
	 *
	 * @throws FlowSuspension Always.
	 */
	private function suspend(int $next): never {
		throw new FlowSuspension(
			resumeAt: new DateTime(),
			reason: sprintf('Paused after pass %d to go on in a new process (slice of %d passes).', $next, ($next - $this->firstPass))
		);
	}//end suspend()
}//end class
