<?php

/**
 * OpenRegister MergeReferenceMover
 *
 * Moves every other reference to a merged-away object onto the survivor
 * through the ReferenceRelinker: previews them, refuses a merge referenced
 * from more places than the relinker's cap, and records the moves a reversal
 * puts back. Without a relinker it does nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Merge
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Merge;

use RuntimeException;

/**
 * The reference relink of a merge.
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
 */
final class MergeReferenceMover {

	/**
	 * Wire the relinker.
	 *
	 * @param ReferenceRelinker|null $relinker Moves every other reference to the loser onto the survivor; null moves none.
	 */
	public function __construct(
		private readonly ?ReferenceRelinker $relinker=null,
	) {
	}//end __construct()

	/**
	 * The references a merge would move, by schema and count; none without a relinker.
	 *
	 * @param string $from The record that would go away.
	 * @param string $into The record that would stay.
	 *
	 * @return array<int, array{schema: string, count: int}>
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	public function referencePreview(string $from, string $into): array {
		if ($this->relinker === null) {
			return [];
		}

		return $this->referencePlan(from: $from, into: $into)->references();
	}//end referencePreview()

	/**
	 * The relinker's plan without the survivor's own fields: the merge saves the
	 * survivor from its own recomputed payload, which would overwrite a move made
	 * on it here.
	 *
	 * @param string $from The record that goes away.
	 * @param string $into The record that stays.
	 *
	 * @return ReferenceRelinkPlan
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	private function referencePlan(string $from, string $into): ReferenceRelinkPlan {
		if ($this->relinker === null) {
			return new ReferenceRelinkPlan(moves: [], cap: ReferenceRelinker::DEFAULT_CAP);
		}

		$plan  = $this->relinker->plan(loserUuid: $from, survivorUuid: $into);
		$moves = array_values(array_filter($plan->moves, static fn (ReferenceMove $move): bool => $move->objectUuid !== $into));

		return new ReferenceRelinkPlan(moves: $moves, cap: $plan->cap, exceedsCap: $plan->exceedsCap);
	}//end referencePlan()

	/**
	 * Refuse a merge whose loser is referenced from more places than the relinker may move, before anything is written.
	 *
	 * @param MergeRun $run The merge.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the references exceed the cap.
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	public function guardReferenceCap(MergeRun $run): void {
		if ($this->relinker === null) {
			return;
		}

		$plan = $this->referencePlan(from: $run->instruction->from, into: $run->instruction->into);
		if ($plan->exceedsCap === true) {
			throw new RuntimeException(
				sprintf(
					'"%s" is referenced from more than %s places. Merge it with a bulk job instead.',
					$run->instruction->from,
					$plan->cap
				)
			);
		}
	}//end guardReferenceCap()

	/**
	 * Move every reference to the loser that the configured relink left onto the
	 * survivor, as the merging user, and keep each move in the snapshot.
	 *
	 * Planned after the configured relink, so a move that relink made is no
	 * longer a reference to the loser and is not made twice.
	 *
	 * @param MergeRun $run The merge; its snapshot, moved and skipped references are set.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
	 */
	public function relinkReferences(MergeRun $run): void {
		if ($this->relinker === null) {
			return;
		}

		$plan   = $this->referencePlan(from: $run->instruction->from, into: $run->instruction->into);
		$result = $this->relinker->apply(plan: $plan, actor: (string)$run->instruction->mergedBy);

		$run->snapshot['referenceMoves'] = $result['applied'];
		$run->skippedReferences = $result['skipped'];
		$run->movedReferences   = $this->writtenReferences(plan: $plan, applied: $result['applied']);
	}//end relinkReferences()

	/**
	 * The planned reference moves the relinker actually wrote.
	 *
	 * @param ReferenceRelinkPlan             $plan    The plan.
	 * @param array<int, array<string, mixed>> $applied The applied moves: object and path.
	 *
	 * @return array<int, mixed> The written moves as references.
	 */
	private function writtenReferences(ReferenceRelinkPlan $plan, array $applied): array {
		$written = [];
		foreach ($applied as $move) {
			$written[$move['object'] . "\0" . $move['path']] = true;
		}

		$moved = array_values(
			array_filter(
				$plan->moves,
				static fn (ReferenceMove $move): bool => isset($written[$move->objectUuid . "\0" . $move->path]) === true
			)
		);

		return (new ReferenceRelinkPlan(moves: $moved, cap: $plan->cap))->references();
	}//end writtenReferences()
}//end class
