<?php

/**
 * Pseudonymise a data subject's values in an object's audit trail, keeping every entry in the chain
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Erasure
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Erasure;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use Symfony\Component\Uid\UuidV4;

/**
 * An erasure reaches the audit trail of the subject's objects, deleted ones
 * included. Every value in a stored diff (`changed`) that equals one of the
 * subject's values is replaced by its keyed pseudonym ({@see PseudonymKey}); the entry's `user`
 * field is never touched, because it names the acting official, not the
 * subject. No entry is deleted, so a legal hold keeps every entry. One
 * `gdpr.pseudonymized` entry records the act, and the hash chain is re-sealed
 * from the first rewritten entry so `verifyChain()` stays valid (ADR-003).
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
 */
class AuditTrailPseudonymiser {
	/**
	 * The action of the entry that records the act.
	 */
	public const ACTION = 'gdpr.pseudonymized';

	/**
	 * Constructor.
	 *
	 * @param AuditTrailAccess $trail The object's stored diffs and the hash chain.
	 * @param PseudonymKey     $key   Turns a value into its keyed pseudonym.
	 */
	public function __construct(
		private readonly AuditTrailAccess $trail,
		private readonly PseudonymKey $key,
	) {
	}//end __construct()

	/**
	 * Pseudonymise the subject's values in one object's audit diffs.
	 *
	 * @param TrailErasure $erasure The object, the subject's values and who carries out the erasure.
	 *
	 * @return array<int, int> The ids of the rewritten entries; empty when the trail held none of the values.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-erasure-request-for-personal-data-referenced-in-deletion-audit-trail
	 */
	public function pseudonymise(TrailErasure $erasure): array {
		$needles = $erasure->subject->needles();
		if ($needles === []) {
			return [];
		}

		$rewritten = $this->rewriteDiffs(objectUuid: $erasure->objectUuid, needles: $needles);
		if ($rewritten === []) {
			return [];
		}

		$this->trail->store->recordAct(entry: $this->actEntry(erasure: $erasure, entries: $rewritten));
		$this->trail->chain->resealFrom(fromId: min($rewritten));

		return $rewritten;
	}//end pseudonymise()

	/**
	 * Rewrite every stored diff of the object that holds one of the needles.
	 *
	 * @param string             $objectUuid The object.
	 * @param array<int, string> $needles    The lower-cased values.
	 *
	 * @return array<int, int> The ids of the rewritten entries.
	 */
	private function rewriteDiffs(string $objectUuid, array $needles): array {
		$rewritten = [];
		foreach ($this->trail->store->diffsOfObject(objectUuid: $objectUuid) as $id => $changed) {
			$scrubbed = $this->scrub(data: $changed, needles: $needles);
			if ($scrubbed !== $changed) {
				$this->trail->store->rewriteDiff(id: (int) $id, changed: $scrubbed);
				$rewritten[] = (int) $id;
			}
		}

		return $rewritten;
	}//end rewriteDiffs()

	/**
	 * Replace every string or integer value that equals a needle, at any depth (a BSN may be stored as a number).
	 *
	 * @param array<mixed>       $data    A diff or part of one.
	 * @param array<int, string> $needles The lower-cased values.
	 *
	 * @return array<mixed>
	 */
	private function scrub(array $data, array $needles): array {
		array_walk_recursive(
			$data,
			function (mixed &$value) use ($needles): void {
				$scalar = (is_string($value) === true || is_int($value) === true);
				if ($scalar === true && in_array(strtolower(trim((string) $value)), $needles, true) === true) {
					$value = $this->key->pseudonymOf(value: (string) $value);
				}
			}
		);

		return $data;
	}//end scrub()

	/**
	 * The entry that records the act: which entries were rewritten, by whom; no subject value.
	 *
	 * @param TrailErasure    $erasure The object and who carries out the erasure.
	 * @param array<int, int> $entries The rewritten entry ids.
	 *
	 * @return AuditTrail
	 */
	private function actEntry(TrailErasure $erasure, array $entries): AuditTrail {
		$entry = new AuditTrail();
		$entry->setUuid((string) new UuidV4());
		$entry->setAction(self::ACTION);
		$entry->setObjectUuid($erasure->objectUuid);
		$entry->setUser($erasure->subject->actorId);
		$entry->setChanged(['pseudonymized' => ['entries' => $entries]]);
		$entry->setCreated(new DateTime());

		return $entry;
	}//end actEntry()
}//end class
