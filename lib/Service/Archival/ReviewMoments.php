<?php

/**
 * OpenRegister ReviewMoments
 *
 * The moments a destruction review reads: now, and whether an entry has
 * waited on its reviewer since a cutoff.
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
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Tells the time of a review decision, and compares an entry's assignment moment to a waiting cutoff.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class ReviewMoments {
	/**
	 * Build the reader.
	 *
	 * @param ITimeFactory|null $clock Tells the moment a decision is recorded; the system clock when null.
	 */
	public function __construct(
		private readonly ?ITimeFactory $clock = null,
	) {
	}//end __construct()

	/**
	 * The current moment, from the injected clock when there is one.
	 *
	 * @return DateTimeInterface Now.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function now(): DateTimeInterface {
		if ($this->clock === null) {
			return new DateTimeImmutable();
		}

		return $this->clock->now();
	}//end now()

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
