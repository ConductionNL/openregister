<?php

/**
 * OpenRegister FlowRunTerminalPlaceItems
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
 * Shrinks a finished run's per-place items to a bounded sample.
 *
 * `placeItems` is execution state: the items sitting on each marked place, so
 * a live run can resume. Once a run is terminal nothing resumes it (a retry
 * starts a new run from the context), yet the column kept every item of every
 * place, which made one large sync run tens of megabytes. A terminal run keeps
 * the first SAMPLE items per place, in the same `place => items` shape.
 *
 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-finished-run-keeps-a-bounded-sample-of-its-place-items
 */
final class FlowRunTerminalPlaceItems {

	/**
	 * How many items a terminal run keeps per place.
	 *
	 * @var integer
	 */
	public const SAMPLE = 5;

	/**
	 * The most items a debug run keeps per place, whatever it asks for.
	 *
	 * @var integer
	 */
	public const DEBUG_MAX = 1000;

	/**
	 * The run-context key a run sets to keep more items while debugging.
	 *
	 * @var string
	 */
	public const DEBUG_KEY = 'debugItems';

	/**
	 * Sample the run's place items when it is terminal; leave a live run alone.
	 *
	 * @param FlowRun $run The run about to be persisted.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-finished-run-keeps-a-bounded-sample-of-its-place-items
	 */
	public function compact(FlowRun $run): void {
		$stored = $run->getPlaceItems();
		$keep   = $this->keepFor(run: $run);
		if ($run->isTerminal() === false || is_array($stored) === false || $this->isBounded(placeItems: $stored, keep: $keep) === true) {
			return;
		}

		$run->setPlaceItems($this->sampled(placeItems: $stored, keep: $keep));
	}//end compact()

	/**
	 * Every place's items cut to the first `keep` (SAMPLE by default).
	 *
	 * @param array<string, mixed> $placeItems The items by place.
	 * @param int                  $keep       How many items each place keeps.
	 *
	 * @return array<string, list<mixed>> The sampled items by place.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-finished-run-keeps-a-bounded-sample-of-its-place-items
	 */
	public function sampled(array $placeItems, int $keep=self::SAMPLE): array {
		return array_map(
			static fn (mixed $bucket): array => array_slice(array_values((array)$bucket), 0, $keep),
			$placeItems
		);
	}//end sampled()

	/**
	 * How many items per place this run keeps: SAMPLE, or its debug request up to DEBUG_MAX.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return int The items to keep per place.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-debug-run-keeps-more-items-up-to-its-own-cap
	 */
	public function keepFor(FlowRun $run): int {
		$asked = (($run->getContext() ?? [])[self::DEBUG_KEY] ?? null);
		if (is_int($asked) === false || $asked <= self::SAMPLE) {
			return self::SAMPLE;
		}

		return min($asked, self::DEBUG_MAX);
	}//end keepFor()

	/**
	 * Whether no place holds more than `keep` items, so there is nothing to cut.
	 *
	 * @param array<string, mixed> $placeItems The items by place.
	 * @param int                  $keep       How many items each place keeps.
	 *
	 * @return boolean True when already bounded.
	 */
	private function isBounded(array $placeItems, int $keep): bool {
		$over = array_filter($placeItems, static fn (mixed $bucket): bool => count((array)$bucket) > $keep);

		return $over === [];
	}//end isBounded()
}//end class
