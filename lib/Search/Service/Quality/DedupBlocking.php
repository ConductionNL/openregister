<?php

/**
 * OpenRegister DedupBlocking
 *
 * The blocking half of duplicate detection: which objects are even compared.
 * Objects are bucketed by their normalised blocking token, and an unsaved
 * candidate is scored only against the stored objects in its own bucket, so the
 * sweep and the candidate check can never disagree about which objects were
 * eligible to pair.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Quality
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Quality;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * Buckets objects by blocking token and scores a candidate within its bucket.
 *
 * @spec openspec/specs/duplicate-detection/spec.md
 */
final class DedupBlocking {
	/**
	 * Wire the comparator that normalises tokens and scores payloads.
	 *
	 * @param PayloadComparator $comparator The shared payload comparator.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly PayloadComparator $comparator,
	) {
	}//end __construct()

	/**
	 * Partition objects into comparison buckets by blocking key.
	 *
	 * Objects whose blocking-key token is empty are dropped from blocking
	 * (they would otherwise dominate a single bucket). With no blocking keys
	 * declared, every object lands in one bucket.
	 *
	 * @param array<int, ObjectEntity> $objects      Candidate objects.
	 * @param array<int, string>       $blockingKeys Field names to block on.
	 *
	 * @return array<string, array<int, ObjectEntity>>
	 *
	 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
	 */
	public function partition(array $objects, array $blockingKeys): array {
		if (count($blockingKeys) === 0) {
			return ['*' => $objects];
		}

		// Drop singleton buckets — a bucket of one has no pair to compare.
		return array_filter(
			$this->bucketsOf(objects: $objects, blockingKeys: $blockingKeys),
			static fn (array $bucket) => count($bucket) > 1
		);
	}//end partition()

	/**
	 * The objects that share the candidate's blocking token; all of them when nothing blocks.
	 *
	 * @param string   $token The candidate's blocking token, empty when no keys are declared.
	 * @param DedupRun $run   The run.
	 *
	 * @return array<int, ObjectEntity>
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function inBucket(string $token, DedupRun $run): array {
		if ($token === '') {
			return $run->getObjects();
		}

		return array_values(
			array_filter(
				$run->getObjects(),
				fn (ObjectEntity $object): bool => $this->comparator->blockingToken(
					data: $object->getObject(),
					keys: $run->getBlockingKeys()
				) === $token
			)
		);
	}//end inBucket()

	/**
	 * Score an unsaved candidate against each object of the run, keeping those at or above the cut-off.
	 *
	 * @param array<string, mixed> $candidate The unsaved body.
	 * @param DedupRun             $run       The run.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function candidateMatches(array $candidate, DedupRun $run): array {
		$matches = [];
		foreach ($run->getObjects() as $object) {
			$result = $this->comparator->score(payloads: [$candidate, ($object->getObject() ?? [])], rules: $run->getRules());
			if ($result['score'] >= $run->getCutOff()) {
				$matches[] = (['uuid' => (string) $object->getUuid()] + $result);
			}
		}

		return $matches;
	}//end candidateMatches()

	/**
	 * Group objects by their blocking-key token, leaving out those with an empty token.
	 *
	 * @param array<int, ObjectEntity> $objects      Candidate objects.
	 * @param array<int, string>       $blockingKeys Field names to block on.
	 *
	 * @return array<string, array<int, ObjectEntity>>
	 */
	private function bucketsOf(array $objects, array $blockingKeys): array {
		$buckets = [];
		foreach ($objects as $object) {
			$token = $this->comparator->blockingToken(data: ($object->getObject() ?? []), keys: $blockingKeys);
			if ($token !== '') {
				$buckets[$token][] = $object;
			}
		}

		return $buckets;
	}//end bucketsOf()
}//end class
