<?php

/**
 * OpenRegister ReviewEntryWait
 *
 * Whether a destruction-list entry has waited on its reviewer since a cutoff.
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
 * Reads an entry's assignment moment and compares it to a waiting cutoff.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class ReviewEntryWait {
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
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function waitedLongEnough(array $entry, ?DateTimeInterface $waitingSince): bool {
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
