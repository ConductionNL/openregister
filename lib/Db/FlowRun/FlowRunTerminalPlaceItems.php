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
		if ($run->isTerminal() === false || is_array($stored) === false || $this->isBounded(placeItems: $stored) === true) {
			return;
		}

		$run->setPlaceItems($this->sampled(placeItems: $stored));
	}//end compact()

	/**
	 * Every place's items cut to the first SAMPLE.
	 *
	 * @param array<string, mixed> $placeItems The items by place.
	 *
	 * @return array<string, list<mixed>> The sampled items by place.
	 *
	 * @spec openspec/changes/flow-run-log-size/specs/flow-runs/spec.md#requirement-a-finished-run-keeps-a-bounded-sample-of-its-place-items
	 */
	public function sampled(array $placeItems): array {
		return array_map(
			static fn (mixed $bucket): array => array_slice(array_values((array)$bucket), 0, self::SAMPLE),
			$placeItems
		);
	}//end sampled()

	/**
	 * Whether no place holds more than SAMPLE items, so there is nothing to cut.
	 *
	 * @param array<string, mixed> $placeItems The items by place.
	 *
	 * @return boolean True when already bounded.
	 */
	private function isBounded(array $placeItems): bool {
		$over = array_filter($placeItems, static fn (mixed $bucket): bool => count((array)$bucket) > self::SAMPLE);

		return $over === [];
	}//end isBounded()
}//end class
