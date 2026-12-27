<?php

/**
 * OpenRegister PendingReviewSelection
 *
 * Which entries of a destruction list are still waiting on their reviewer,
 * and the row a reminder shows for each.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Archival;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Selects the assigned, unanswered entries of one list that match a pending-review query.
 *
 * Pure: it reads only the entries it is given. {@see DestructionReviewService}
 * builds it and asks it for the reviewer named on an entry as well, so the
 * reminder and the sign-off agree on who holds an entry.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class PendingReviewSelection {
	/**
	 * The entries that match a pending-review query, each naming its list.
	 *
	 * @param array<int, array<string, mixed>> $entries    The list's entries, in list order.
	 * @param PendingReviewQuery               $query      The list's uuid, the reviewer (every assigned entry when null)
	 *                                                     and how long an entry must have waited.
	 * @param mixed                            $listStatus The list's status, carried onto each row.
	 *
	 * @return array<int, array<string, mixed>> The pending rows.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function select(array $entries, PendingReviewQuery $query, mixed $listStatus): array {
		$list    = ['list' => $query->listUuid, 'listStatus' => $listStatus];
		$pending = [];
		foreach ($this->openEntries(entries: $entries, reviewer: $query->reviewer) as $entry) {
			if ($this->waitedLongEnough(entry: $entry, waitingSince: $query->waitingSince) === true) {
				$pending[] = $this->pendingRow(list: $list, entry: $entry);
			}
		}

		return $pending;
	}//end select()

	/**
	 * The reviewer named on an entry, or null when nobody is.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return string|null The reviewer's user id.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function reviewerOf(array $entry): ?string {
		$reviewer = ($entry['reviewer'] ?? null);
		if (is_string($reviewer) === false || trim($reviewer) === '') {
			return null;
		}

		return $reviewer;
	}//end reviewerOf()

	/**
	 * The entries that are assigned, unanswered and this reviewer's, in list order.
	 *
	 * @param array<int, array<string, mixed>> $entries  The list's entries.
	 * @param string|null                      $reviewer Only this reviewer's entries, or every assigned entry when null.
	 *
	 * @return array<int, array<string, mixed>> The open entries.
	 */
	private function openEntries(array $entries, string|null $reviewer): array {
		$open = [];
		foreach ($entries as $entry) {
			if ($this->isOpenFor(entry: $entry, reviewer: $reviewer) === true) {
				$open[] = $entry;
			}
		}

		return $open;
	}//end openEntries()

	/**
	 * Is this entry assigned, unanswered and this reviewer's?
	 *
	 * Whether it has waited long enough is asked separately, and only of an open entry.
	 *
	 * @param array<string, mixed> $entry    The entry.
	 * @param string|null          $reviewer Only this reviewer's entries, or every assigned entry when null.
	 *
	 * @return bool True when the entry is open for the reviewer.
	 */
	private function isOpenFor(array $entry, string|null $reviewer): bool {
		$assigned = $this->reviewerOf(entry: $entry);
		if ($assigned === null || ($entry['decision'] ?? null) !== null) {
			return false;
		}

		return ($reviewer === null || $assigned === $reviewer);
	}//end isOpenFor()

	/**
	 * One pending entry, naming its list.
	 *
	 * @param array{list: string, listStatus: mixed} $list  The list's uuid and status.
	 * @param array<string, mixed>                   $entry The pending entry.
	 *
	 * @return array<string, mixed> The pending row.
	 */
	private function pendingRow(array $list, array $entry): array {
		$uuid = (string)($entry['uuid'] ?? '');

		return $list + [
			'uuid' => $uuid,
			'title' => (string)($entry['title'] ?? $uuid),
			'reviewer' => $this->reviewerOf(entry: $entry),
			'assignedAt' => ($entry['assignedAt'] ?? null),
			'archiefactiedatum' => ($entry['archiefactiedatum'] ?? null),
			'classification' => ($entry['classification'] ?? null),
		];
	}//end pendingRow()

	/**
	 * Has this entry been waiting since before the cutoff?
	 *
	 * AN ENTRY WITH NO ASSIGNMENT TIME COUNTS AS WAITING. Lists written before
	 * assignment existed carry entries with a reviewer and no `assignedAt`, and
	 * treating those as freshly assigned would mean the reminder for the oldest
	 * work on the instance never fires.
	 *
	 * @param array<string, mixed>   $entry        The entry.
	 * @param DateTimeInterface|null $waitingSince The cutoff, or null for no cutoff.
	 *
	 * @return bool True when the entry counts as waiting.
	 */
	private function waitedLongEnough(array $entry, ?DateTimeInterface $waitingSince): bool {
		if ($waitingSince === null) {
			return true;
		}

		$moment = $this->assignedMoment(entry: $entry);
		if ($moment === null) {
			return true;
		}

		return ($moment->getTimestamp() <= $waitingSince->getTimestamp());
	}//end waitedLongEnough()

	/**
	 * When this entry was assigned, or null when that is not recorded readably.
	 *
	 * @param array<string, mixed> $entry The entry.
	 *
	 * @return DateTimeImmutable|null The moment of assignment.
	 */
	private function assignedMoment(array $entry): ?DateTimeImmutable {
		$assignedAt = ($entry['assignedAt'] ?? null);
		if (is_string($assignedAt) === false || $assignedAt === '') {
			return null;
		}

		$moment = date_create_immutable($assignedAt);
		if ($moment === false) {
			return null;
		}

		return $moment;
	}//end assignedMoment()
}//end class
