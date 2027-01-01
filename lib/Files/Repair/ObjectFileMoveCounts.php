<?php

/**
 * OpenRegister ObjectFileMoveCounts
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Files\Repair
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

namespace OCA\OpenRegister\Files\Repair;

/**
 * The sentence the repair step and the occ command report an object file move's counts in.
 *
 * @spec exclude reporting plumbing shared by the repair step and the command, not a capability of its own
 */
final class ObjectFileMoveCounts {

	/**
	 * The counts of a move tally.
	 *
	 * @param array{foldersMoved: int, filesMoved: int, sharesReowned: int, foldersLeft: int, idsChanged?: int, alreadyMoved?: int} $tally The tally.
	 *
	 * @return string The sentence.
	 *
	 * @spec exclude reporting plumbing, not a capability of its own
	 */
	public function sentence(array $tally): string {
		$sentence = sprintf(
			'%d folders moved, %d files moved, %d shares re-owned, %d left where they are',
			$tally['foldersMoved'],
			$tally['filesMoved'],
			$tally['sharesReowned'],
			$tally['foldersLeft']
		);

		return $sentence.self::followUps(tally: $tally);
	}//end sentence()

	/**
	 * The clauses for moves an earlier run already did and for moves under a new file id,
	 * each only when its count is above zero.
	 *
	 * @param array<string, int> $tally The counts of the run.
	 *
	 * @return string The clauses, each starting with a comma, or an empty string.
	 */
	private static function followUps(array $tally): string {
		$clauses = '';

		$alreadyMoved = ($tally['alreadyMoved'] ?? 0);
		if ($alreadyMoved > 0) {
			$clauses .= sprintf(', %d already moved by an earlier run (the copy left behind was removed)', $alreadyMoved);
		}

		$idsChanged = ($tally['idsChanged'] ?? 0);
		if ($idsChanged > 0) {
			$clauses .= sprintf(', %d moved under a new file id (see the log)', $idsChanged);
		}

		return $clauses;
	}//end followUps()

	/**
	 * The sentence for a dry run.
	 *
	 * @param array{homes: int, folders: int, files: int, storages: array<string, int>, encrypted: bool, unreadable: int} $plan The plan.
	 *
	 * @return string The sentence.
	 *
	 * @spec exclude reporting plumbing, not a capability of its own
	 */
	public function planSentence(array $plan): string {
		$encryption = 'off';
		if ($plan['encrypted'] === true) {
			$encryption = 'on (files are re-encrypted for the openregister account)';
		}

		return sprintf(
			'Dry run, nothing moved: %d homes to move (%s), %d folders and %d files under them, %d homes that cannot be read; server-side encryption %s',
			$plan['homes'],
			self::storagesPhrase(storages: $plan['storages']),
			$plan['folders'],
			$plan['files'],
			$plan['unreadable'],
			$encryption
		);
	}//end planSentence()

	/**
	 * The homes per storage kind as a phrase, `none` when there are none.
	 *
	 * @param array<string, int> $storages The number of homes per storage kind.
	 *
	 * @return string Such as `3 on local storage, 1 on s3 storage`.
	 *
	 * @spec exclude reporting plumbing, not a capability of its own
	 */
	private static function storagesPhrase(array $storages): string {
		$parts = [];
		foreach ($storages as $kind => $homes) {
			$parts[] = $homes . ' on ' . $kind . ' storage';
		}

		if ($parts === []) {
			return 'none';
		}

		return implode(', ', $parts);
	}//end storagesPhrase()
}//end class
