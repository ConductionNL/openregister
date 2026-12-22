<?php

/**
 * OpenRegister ownership cascader
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use Closure;
use OCA\OpenRegister\Db\ObjectEntity;
use Throwable;

/**
 * Carries a handover to the child records of the record that changed hands.
 *
 * Both halves of "child" are needed. The reference is what makes it a child
 * rather than an unrelated record; the shared owner is what makes moving it
 * right: a child somebody else owns is their record, and a handover must not
 * quietly take it from them.
 *
 * Fail-soft per child, and that is deliberate: the parent has already changed
 * hands and is recorded. A child that cannot be moved is logged and the walk
 * continues, because the alternative is a half-done cascade that reports a
 * failure for the whole handover that did in fact happen.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipCascader {

	/**
	 * How many generations of children one transfer walks.
	 *
	 * A depth rather than an unbounded walk: a relation graph in live data is not
	 * reliably a tree, and a cycle in it must not turn a handover into a scan of
	 * the register. The visited set already stops a cycle from repeating a row;
	 * this stops a long chain from being followed for minutes.
	 *
	 * @var integer
	 */
	public const MAX_DEPTH = 5;

	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipChildReader $children Reads the child candidates.
	 * @param OwnershipLog         $log      Where a child that could not be carried is noted.
	 * @param Closure              $transfer Moves one record: fn(OwnedRecord, OwnershipHandover): array.
	 */
	public function __construct(
		private readonly OwnershipChildReader $children,
		private readonly OwnershipLog $log,
		private readonly Closure $transfer,
	) {
	}//end __construct()

	/**
	 * Carry a handover to the children of a record that just changed hands.
	 *
	 * @param OwnedRecord       $parent   The record that just changed hands, with its previous owner.
	 * @param OwnershipHandover $handover The transfer run.
	 *
	 * @return array The per-child outcomes.
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function carry(OwnedRecord $parent, OwnershipHandover $handover): array {
		if ($parent->seedsCascade() === false) {
			return [];
		}

		return $this->carryToCandidates(
			uuid: (string)$parent->object->getUuid(),
			cascade: new OwnershipCascade(parent: $parent, handover: $handover)
		);
	}//end carry()

	/**
	 * Carry a cascade to every child candidate of a record, keeping the outcomes of the transfers that happened.
	 *
	 * @param string           $uuid    The parent record's uuid.
	 * @param OwnershipCascade $cascade The cascade to carry.
	 *
	 * @return array<int, array<string, mixed>> The outcome per child that was carried.
	 */
	private function carryToCandidates(string $uuid, OwnershipCascade $cascade): array {
		$outcomes = [];
		foreach ($this->children->candidates(uuid: $uuid) as $candidate) {
			$outcome = $this->carryToCandidate(candidate: $candidate, cascade: $cascade);
			if ($outcome !== null) {
				$outcomes[] = $outcome;
			}
		}

		return $outcomes;
	}//end carryToCandidates()

	/**
	 * Carry a handover to one candidate child; null when it is not carried or that failed (logged).
	 *
	 * @param ObjectEntity     $candidate The candidate from the relation lookup.
	 * @param OwnershipCascade $cascade   The parent and the transfer run.
	 *
	 * @return array|null The child's outcome.
	 */
	private function carryToCandidate(ObjectEntity $candidate, OwnershipCascade $cascade): ?array {
		$child = $this->children->whole(child: $candidate);
		if ($child === null || $cascade->handover->carries(child: $child, previousOwner: $cascade->parent->previousOwner) === false) {
			return null;
		}

		return $this->carryToChild(child: $child, cascade: $cascade);
	}//end carryToCandidate()

	/**
	 * Carry a handover to one child, or null when that failed (logged).
	 *
	 * @param ObjectEntity     $child   The child.
	 * @param OwnershipCascade $cascade The parent being handed over, and the run.
	 *
	 * @return array<string, mixed>|null The child's outcome, or null.
	 */
	private function carryToChild(ObjectEntity $child, OwnershipCascade $cascade): ?array {
		try {
			return ($this->transfer)(
				$this->children->recordOf(child: $child, depth: $cascade->childDepth()),
				$cascade->handover
			);
		} catch (Throwable $e) {
			$this->log->logger->warning(
				message: '[ObjectOwnershipService] Could not carry a handover to a child record',
				context: ['file' => __FILE__, 'line' => __LINE__, 'uuid' => $child->getUuid(), 'error' => $e->getMessage()]
			);
			return null;
		}//end try
	}//end carryToChild()

}//end class
