<?php

/**
 * Keeps a run's Petri-net marking on its FlowRun row.
 *
 * `symfony/workflow` reads and writes the marking through a
 * `MarkingStoreInterface`, and the in-memory implementations put it on a
 * property of the subject. That is fine for a run that starts and finishes
 * inside one request, and useless for one that does not.
 *
 * This store puts the marking where it survives: on the run. Resuming a
 * suspended run is then handing the stored places back to Symfony, not
 * replaying the graph from the beginning — which matters because replaying
 * would re-run every side effect the run already performed.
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
 * @spec openspec/specs/flow-runs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use Symfony\Component\Workflow\Marking;
use Symfony\Component\Workflow\MarkingStore\MarkingStoreInterface;

/**
 * A marking store backed by a FlowRun row.
 */
class FlowRunMarkingStore implements MarkingStoreInterface {

	/**
	 * The delta the last `setMarking()` applied.
	 *
	 * @var array{consumed: array<int, string>, produced: array<int, string>}
	 */
	private array $lastDelta = ['consumed' => [], 'produced' => []];

	/**
	 * Constructor.
	 *
	 * @param FlowRun $run The run whose marking this store reads and writes.
	 */
	public function __construct(
		private readonly FlowRun $run,
	) {

	}//end __construct()

	/**
	 * Read the marking.
	 *
	 * The subject is ignored: the marking belongs to the RUN, not to the object
	 * the run is about. Two runs over one object hold two independent markings,
	 * which is the whole reason this is not stored on the subject.
	 *
	 * @param object $subject The subject (unused).
	 *
	 * @return Marking The current marking.
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) MarkingStoreInterface fixes the signature; the store holds one run's marking.
	 */
	#[\Override]
	public function getMarking(object $subject): Marking {
		// Stored as `place => tokens`. A list of place names is also accepted,
		// because that is the shape a hand-authored fixture tends to take.
		return new Marking(FlowRunValues::normaliseMarking(places: ($this->run->getMarking() ?? [])));
	}//end getMarking()

	/**
	 * Write the marking back onto the run.
	 *
	 * Only mutates the entity; persisting is the caller's job, so a whole hop
	 * (marking, items, log) is written in one update rather than three.
	 *
	 * @param object $subject The subject (unused).
	 * @param Marking $marking The new marking.
	 * @param array<string,mixed> $context Transition context (unused).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-runs/spec.md
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) MarkingStoreInterface fixes the signature; the store holds one run's marking.
	 */
	#[\Override]
	public function setMarking(object $subject, Marking $marking, array $context = []): void {
		// A DELTA, never the whole value. Symfony hands over the marking it
		// computed; the difference against what the run holds is exactly one
		// token off each consumed place and one onto each produced one, and
		// THAT is what is applied — so the write mentions no other place and
		// cannot resurrect a token another writer consumed or drop one it
		// produced. The whole-value assignment that used to live here is gone,
		// not wrapped: leaving it reachable leaves the lost update reachable.
		$current = $this->normalise(places: ($this->run->getMarking() ?? []));
		$next = $this->normalise(places: $marking->getPlaces());

		$this->run->setMarking($this->applied(current: $current, next: $next));
	}//end setMarking()

	/**
	 * The current marking with the delta towards `$next` applied, recording that delta.
	 *
	 * @param array<string, int> $current The marking the run holds.
	 * @param array<string, int> $next    The marking Symfony computed.
	 *
	 * @return array<string, int> The marking to store.
	 */
	private function applied(array $current, array $next): array {
		$this->lastDelta = ['consumed' => [], 'produced' => []];

		foreach (array_unique(array_merge(array_keys($current), array_keys($next))) as $place) {
			$diff = (($next[$place] ?? 0) - ($current[$place] ?? 0));
			if (self::isUnchanged(diff: $diff) === true) {
				continue;
			}

			$this->lastDelta[$this->deltaSide(diff: $diff)][] = (string)$place;
			$current[$place] = (($current[$place] ?? 0) + $diff);
			if ($diff < 0) {
				$current = self::withoutDrained(marking: $current, place: $place);
			}
		}

		return $current;
	}//end applied()

	/**
	 * Whether a place's token count did not move.
	 *
	 * @param int|float $diff The change in tokens.
	 *
	 * @return bool
	 */
	private static function isUnchanged(int|float $diff): bool {
		return ($diff < 0) === false && ($diff > 0) === false;
	}//end isUnchanged()

	/**
	 * The marking without a place that consumption left with no tokens.
	 *
	 * @param array<string, int> $marking The marking.
	 * @param int|string         $place   The place just consumed from.
	 *
	 * @return array<string, int>
	 */
	private static function withoutDrained(array $marking, int|string $place): array {
		if ($marking[$place] <= 0) {
			unset($marking[$place]);
		}

		return $marking;
	}//end withoutDrained()

	/**
	 * Which side of the delta a non-zero difference lands on.
	 *
	 * @param integer|float $diff The token difference for one place.
	 *
	 * @return 'consumed'|'produced' `consumed` for a loss, `produced` for a gain.
	 */
	private function deltaSide(int|float $diff): string {
		if ($diff < 0) {
			return 'consumed';
		}

		return 'produced';
	}//end deltaSide()

	/**
	 * The delta the last `setMarking()` applied: the places it took a token
	 * off and the places it put one onto.
	 *
	 * @return array{consumed: array<int, string>, produced: array<int, string>} The delta.
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
	 */
	public function lastDelta(): array {
		return $this->lastDelta;
	}//end lastDelta()

	/**
	 * Replace the run's marking with a COMMITTED one, read back from the
	 * database under the run-row lock. The one legitimate whole write: the
	 * value came from the lock, not from a read taken before the step ran.
	 *
	 * @param array<string, int> $marking The committed marking.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-parallel-streams/spec.md#requirement-a-marking-must-be-written-as-a-delta-never-as-a-whole-overwrite
	 */
	public function syncCommitted(array $marking): void {
		$this->run->setMarking($this->normalise(places: $marking));
	}//end syncCommitted()

	/**
	 * A stored marking as `place => tokens`.
	 *
	 * @param mixed $places The raw value (a map, or a list of place names).
	 *
	 * @return array<string, int> The normalised marking.
	 */
	private function normalise(mixed $places): array {
		return FlowRunValues::normaliseMarking(places: $places);
	}//end normalise()
}//end class
