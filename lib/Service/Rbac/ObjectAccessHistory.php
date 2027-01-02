<?php

/**
 * How one object's access set changed, and what it was on a day last year.
 *
 * The other half of the auditor's question. {@see ObjectPermissionsResolver}
 * answers who holds what NOW; this answers who held what THEN, and which rule
 * took it away afterwards. They are separate classes because they are separate
 * questions: one reads the rules as they stand, the other reads a trail.
 *
 * READ FROM THE AUDIT TRAIL, NOT FROM A SECOND TABLE. An object's
 * `authorization` column is versioned by the same trail that versions its data,
 * so the set at a past moment is reconstructible from what is already recorded.
 * A dedicated table would have had to be written from the day it shipped to
 * answer a question about last year, which is exactly when it cannot.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectTrailReaderInterface;

/**
 * Reconstructs an object's access set from its audit trail.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class ObjectAccessHistory {

	/**
	 * The audit-trail change key this report reads.
	 *
	 * @var string
	 */
	private const AUTHORIZATION_KEY = 'authorization';

	/**
	 * Constructor.
	 *
	 * @param ObjectPermissionsResolver $holders Reads an access set out of a block.
	 */
	public function __construct(
		private readonly ObjectPermissionsResolver $holders = new ObjectPermissionsResolver(),
	) {
	}//end __construct()

	/**
	 * The history of one object's access set.
	 *
	 * Every trail entry whose change set touches the authorization column is one
	 * moment the access set moved, and the entry names who moved it. An entry
	 * that changed only the object's data is not one, and is dropped rather than
	 * reported as a change nobody made.
	 *
	 * @param list<array<string, mixed>> $entries The object's audit trail, newest first, as
	 *                                          {@see ObjectTrailReaderInterface::objectTrail()} reads it.
	 * @param string|null                $moment  An ISO-8601 moment to report the set AS OF, or null for every change.
	 *
	 * @return array{changes: array<int, array<string, mixed>>, asOf: array<string, mixed>|null}
	 *         The changes, and the set as it stood at the named moment.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function forEntries(array $entries, ?string $moment = null): array {
		$asked   = $this->timestampOf(value: $moment);
		$changes = $this->authorizationChanges(entries: $entries);

		return ['changes' => $changes, 'asOf' => $this->firstSetAsOf(asked: $asked, changes: $changes)];
	}//end of()

	/**
	 * The authorization changes among the trail entries, in the entries' order.
	 *
	 * @param list<array<string, mixed>> $entries The object's audit trail, newest first.
	 *
	 * @return array<int, array<string, mixed>> The changes.
	 */
	private function authorizationChanges(array $entries): array {
		$changes = [];
		foreach ($entries as $entry) {
			$change = $this->authorizationChangeIn(entry: $entry);
			if ($change !== null) {
				$changes[] = $change;
			}
		}

		return $changes;
	}//end authorizationChanges()

	/**
	 * The set standing at the moment asked about: the one the first change at or
	 * before it produced, read with the changes up to and including that one.
	 *
	 * @param integer|null                     $asked   The moment asked about.
	 * @param array<int, array<string, mixed>> $changes The changes, newest first.
	 *
	 * @return array<string, mixed>|null The set, or null when no change answers.
	 */
	private function firstSetAsOf(?int $asked, array $changes): ?array {
		$seen = [];
		foreach ($changes as $change) {
			$seen[] = $change;
			$asOf   = $this->setAsOf(asked: $asked, changes: $seen);
			if ($asOf !== null) {
				return $asOf;
			}
		}

		return null;
	}//end firstSetAsOf()

	/**
	 * The set this change produced, when this is the change that was standing.
	 *
	 * The entries arrive newest first, so the first change at or before the
	 * moment asked about is the one that produced the set standing then:
	 * everything after it had not happened yet.
	 *
	 * @param integer|null                     $asked   The moment asked about.
	 * @param array<int, array<string, mixed>> $changes Every change collected so far, newest first; the
	 *                                                  last one is the change under consideration.
	 *
	 * @return array<string, mixed>|null The set, or null when this change is not the one.
	 */
	private function setAsOf(?int $asked, array $changes): ?array {
		$change = $changes[array_key_last($changes)];
		if (self::madeBy(change: $change, asked: $asked) === false) {
			return null;
		}

		return [
			'at' => $change['at'],
			'holders' => $this->holders->holders(blocks: ['object' => $change['to']])['holders'],
			'setBy' => $change['by'],
			'changedAfterwardsBy' => $this->laterChangeIn(changes: $changes),
		];
	}//end setAsOf()

	/**
	 * Whether a change was made at or before the moment asked about.
	 *
	 * @param array<string, mixed> $change The change.
	 * @param integer|null         $asked  The moment asked about.
	 *
	 * @return bool False when nothing was asked, or the change has no readable moment or came later.
	 */
	private static function madeBy(array $change, ?int $asked): bool {
		if ($asked === null || $change['at'] === null) {
			return false;
		}

		$changedAt = strtotime((string)$change['at']);
		return $changedAt !== false && $changedAt <= $asked;
	}//end madeBy()

	/**
	 * The change that came after the one answering for a past moment.
	 *
	 * "The grant was held then, and this is the rule that removed it afterwards"
	 * is the whole of the auditor's question, and the second half is the half a
	 * point-in-time read usually leaves out.
	 *
	 * @param array<int, array<string, mixed>> $changes The changes collected so far, newest first.
	 *
	 * @return array<string, mixed>|null The later change, or null when nothing changed since.
	 */
	private function laterChangeIn(array $changes): ?array {
		if (count($changes) < 2) {
			return null;
		}

		$later = $changes[(count($changes) - 2)];

		return ['at' => $later['at'], 'by' => $later['by'], 'to' => $later['to']];
	}//end laterChangeIn()

	/**
	 * One trail entry's authorization change, or null when it carried none.
	 *
	 * @param array<string, mixed> $entry The trail entry: action, user, userName, changed and created.
	 *
	 * @return array<string, mixed>|null The change.
	 */
	private function authorizationChangeIn(array $entry): ?array {
		$change = self::rawAuthorizationChange(changed: $entry['changed']);
		if ($change === null) {
			return null;
		}

		return [
			'at' => $entry['created']?->format('c'),
			'by' => $entry['user'],
			'byName' => $entry['userName'],
			'action' => $entry['action'],
			'from' => $this->blockOf(value: ($change['old'] ?? null)),
			'to' => $this->blockOf(value: ($change['new'] ?? null)),
		];
	}//end authorizationChangeIn()

	/**
	 * The stored old and new value of the authorization column in one entry's
	 * change set, or null when the entry did not change it.
	 *
	 * @param mixed $changed The entry's change set.
	 *
	 * @return array|null The column's change.
	 */
	private static function rawAuthorizationChange(mixed $changed): ?array {
		if (is_array($changed) === false || isset($changed[self::AUTHORIZATION_KEY]) === false) {
			return null;
		}

		$change = $changed[self::AUTHORIZATION_KEY];
		if (is_array($change) === false) {
			return null;
		}

		return $change;
	}//end rawAuthorizationChange()

	/**
	 * One side of a change, as a block.
	 *
	 * @param mixed $value The stored value, which may be JSON text.
	 *
	 * @return array|null The block.
	 */
	private function blockOf(mixed $value): ?array {
		if (is_string($value) === true && $value !== '') {
			$value = json_decode($value, true);
		}

		if (is_array($value) === false) {
			return null;
		}

		return $value;
	}//end blockOf()

	/**
	 * The moment a request asked about, as a timestamp.
	 *
	 * @param string|null $value The request's value.
	 *
	 * @return integer|null The timestamp, or null when nothing usable was asked.
	 */
	private function timestampOf(?string $value): ?int {
		if (trim((string)$value) === '') {
			return null;
		}

		$moment = strtotime($value);
		if ($moment === false) {
			return null;
		}

		return $moment;
	}//end timestampOf()
}//end class
