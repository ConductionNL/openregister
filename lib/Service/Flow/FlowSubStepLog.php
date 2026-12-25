<?php

/**
 * The sub-steps one step records during a hop, nested and bounded.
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
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-sub-steps-of-a-step-are-bounded-req-frsp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * Collects sub-steps as a tree: a sub-step that is open receives the sub-steps
 * recorded while it runs as its children.
 *
 * Every level is bounded. Past its limit a level keeps failed sub-steps from a
 * reserve, so a failure late in a long read stays visible, and counts the rest
 * under `substepsOmitted`. Below {@see self::MAX_DEPTH} levels, sub-steps are
 * only counted.
 */
final class FlowSubStepLog {

	/**
	 * The most sub-steps a step keeps at its top level.
	 */
	public const MAX_SUBSTEPS = 200;

	/**
	 * The most children a sub-step keeps.
	 */
	public const MAX_CHILDREN = 50;

	/**
	 * How many failed sub-steps a level keeps past its limit.
	 */
	public const FAILED_RESERVE = 50;

	/**
	 * How many levels of sub-steps are kept; deeper ones are only counted.
	 */
	public const MAX_DEPTH = 3;

	/**
	 * The open levels, the step's own level first.
	 *
	 * @var list<array{step: FlowSubStep|null, entries: list<array<string, mixed>>, reserve: int, omitted: int, omittedFailed: int}>
	 */
	private array $levels = [];

	/**
	 * Start empty.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-sub-steps-of-a-step-are-bounded-req-frsp-002
	 */
	public function __construct() {
		$this->levels = [self::level(step: null)];
	}//end __construct()

	/**
	 * Record a finished sub-step at the current level.
	 *
	 * @param FlowSubStep $step The sub-step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-the-sub-steps-of-a-step-are-bounded-req-frsp-002
	 */
	public function add(FlowSubStep $step): void {
		$this->append(entry: $step->toArray(), failed: $step->isFailed());
	}//end add()

	/**
	 * Open a sub-step: what is recorded until {@see self::end()} becomes its children.
	 *
	 * @param FlowSubStep $step The sub-step.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-sub-steps-nest-req-frsp-003
	 */
	public function begin(FlowSubStep $step): void {
		$this->levels[] = self::level(step: $step);
	}//end begin()

	/**
	 * Close the innermost open sub-step and record it, with its children, one level up.
	 *
	 * Does nothing when no sub-step is open.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-sub-steps-nest-req-frsp-003
	 */
	public function end(): void {
		if (count($this->levels) < 2) {
			return;
		}

		$level = array_pop($this->levels);
		$step = $level['step'];
		if ($step === null) {
			return;
		}

		$entry = $step->toArray() + self::children(level: $level);
		$this->append(entry: $entry, failed: $step->isFailed());
	}//end end()

	/**
	 * Return the recorded sub-steps for the step's log entry and start empty.
	 *
	 * Sub-steps still open are closed first, so nothing recorded is lost.
	 *
	 * @return array<string, mixed> `substeps` and, when some were left out, `substepsOmitted`; empty when none.
	 *
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-run-substeps/spec.md#requirement-a-step-records-its-sub-steps-req-frsp-001
	 */
	public function take(): array {
		for ($open = (count($this->levels) - 1); $open > 0; $open--) {
			$this->end();
		}

		$root = $this->levels[0];
		$this->levels = [self::level(step: null)];

		return self::children(level: $root);
	}//end take()

	/**
	 * Add an entry to the current level, within its bounds.
	 *
	 * @param array<string, mixed> $entry  The sub-step's log form.
	 * @param bool                 $failed Whether it failed.
	 *
	 * @return void
	 */
	private function append(array $entry, bool $failed): void {
		$depth = (count($this->levels) - 1);
		$level = &$this->levels[$depth];
		$limit = self::limitAt(depth: $depth);
		$full = ((count($level['entries']) - $level['reserve']) >= $limit);

		// Past its limit a level keeps a failed sub-step from its reserve and counts the rest.
		if ($full === true && ($failed === false || self::reserveOpen(level: $level, limit: $limit) === false)) {
			$level['omitted']++;
			$level['omittedFailed'] += (int)$failed;
			return;
		}

		$level['entries'][] = $entry;
		$level['reserve'] += (int)$full;
	}//end append()

	/**
	 * Whether a full level still keeps a failed sub-step from its reserve.
	 *
	 * @param array{reserve: int} $level The level.
	 * @param int                 $limit The level's limit before its reserve.
	 *
	 * @return bool True when the reserve has room.
	 */
	private static function reserveOpen(array $level, int $limit): bool {
		return $limit > 0 && $level['reserve'] < self::FAILED_RESERVE;
	}//end reserveOpen()

	/**
	 * The most entries a level at this depth keeps before its reserve.
	 *
	 * @param int $depth 0 for the step's own level.
	 *
	 * @return int The limit.
	 */
	private static function limitAt(int $depth): int {
		if ($depth === 0) {
			return self::MAX_SUBSTEPS;
		}

		if ($depth < self::MAX_DEPTH) {
			return self::MAX_CHILDREN;
		}

		return 0;
	}//end limitAt()

	/**
	 * A level's entries in log form.
	 *
	 * @param array{entries: list<array<string, mixed>>, omitted: int, omittedFailed: int} $level The level.
	 *
	 * @return array<string, mixed> The fields; empty when the level recorded nothing.
	 */
	private static function children(array $level): array {
		$fields = [];
		if ($level['entries'] !== []) {
			$fields['substeps'] = $level['entries'];
		}

		if ($level['omitted'] > 0) {
			$fields['substepsOmitted'] = ['count' => $level['omitted'], 'failed' => $level['omittedFailed']];
		}

		return $fields;
	}//end children()

	/**
	 * An empty level.
	 *
	 * @param FlowSubStep|null $step The open sub-step, or null for the step's own level.
	 *
	 * @return array{step: FlowSubStep|null, entries: list<array<string, mixed>>, reserve: int, omitted: int, omittedFailed: int}
	 */
	private static function level(?FlowSubStep $step): array {
		return ['step' => $step, 'entries' => [], 'reserve' => 0, 'omitted' => 0, 'omittedFailed' => 0];
	}//end level()
}//end class
