<?php

/**
 * OpenRegister NoteSourceVersions
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service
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

namespace OCA\OpenRegister\Files\Service;

use DateTimeImmutable;
use Exception;

/**
 * Compares two source versions: as numbers, as times, or else as text.
 *
 * A source states its version as a revision number or as its own
 * last-modified time; both are carried as text in a note's source link.
 *
 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-applies-the-newest-source-version-and-records-a-conflict-req-syn-010
 */
final class NoteSourceVersions {

	/**
	 * Compare two versions.
	 *
	 * @param string $left  One version.
	 * @param string $right The other.
	 *
	 * @return integer Below zero when left is older, zero when equal, above zero when newer.
	 *
	 * @spec openspec/changes/synced-notes/specs/flow-object-notes-and-follows/spec.md#requirement-a-sync-applies-the-newest-source-version-and-records-a-conflict-req-syn-010
	 */
	public function compare(string $left, string $right): int {
		if (is_numeric($left) === true && is_numeric($right) === true) {
			return ((float) $left <=> (float) $right);
		}

		$times = [$this->timeOf(version: $left), $this->timeOf(version: $right)];
		if ($times[0] !== null && $times[1] !== null) {
			return ($times[0] <=> $times[1]);
		}

		return strcmp($left, $right);
	}//end compare()

	/**
	 * A version read as a time, or null when it is not one.
	 *
	 * @param string $version The version.
	 *
	 * @return DateTimeImmutable|null The time.
	 */
	private function timeOf(string $version): ?DateTimeImmutable {
		// Only a dated text is a time: the parser would also read words such as "a" or "now".
		if (preg_match('/^\d{4}-\d{2}-\d{2}/', $version) !== 1) {
			return null;
		}

		try {
			return new DateTimeImmutable($version);
		} catch (Exception) {
			return null;
		}
	}//end timeOf()
}//end class
