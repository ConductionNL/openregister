<?php

/**
 * ObjectFileMoveCounts: the sentences the object file move reports its tally and plan in.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Repair;

use OCA\OpenRegister\Files\Repair\ObjectFileMoveCounts;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Sentences of the object file move.
 *
 */
#[CoversClass(\OCA\OpenRegister\Files\Repair\ObjectFileMoveCounts::class)]
final class ObjectFileMoveCountsCoverageTest extends TestCase {

	/**
	 * A move that changed file ids says so.
	 *
	 * @return void
	 */
	public function testSentenceMentionsChangedIds(): void {
		$sentence = (new ObjectFileMoveCounts())->sentence(
			tally: ['foldersMoved' => 3, 'filesMoved' => 7, 'sharesReowned' => 1, 'foldersLeft' => 2, 'idsChanged' => 4]
		);

		self::assertSame(
			'3 folders moved, 7 files moved, 1 shares re-owned, 2 left where they are, 4 moved under a new file id (see the log)',
			$sentence
		);
	}//end testSentenceMentionsChangedIds()

	/**
	 * Files an earlier run already moved are counted apart from the files moved now.
	 *
	 * @return void
	 */
	public function testSentenceMentionsFilesAlreadyMoved(): void {
		$sentence = (new ObjectFileMoveCounts())->sentence(
			tally: ['foldersMoved' => 0, 'filesMoved' => 1, 'sharesReowned' => 0, 'foldersLeft' => 0, 'alreadyMoved' => 2]
		);

		self::assertSame(
			'0 folders moved, 1 files moved, 0 shares re-owned, 0 left where they are, 2 already moved by an earlier run (the copy left behind was removed)',
			$sentence
		);
	}//end testSentenceMentionsFilesAlreadyMoved()

	/**
	 * A move without changed ids, or with zero, leaves that clause out.
	 *
	 * @return void
	 */
	public function testSentenceOmitsZeroChangedIds(): void {
		$counts = new ObjectFileMoveCounts();
		$expect = '1 folders moved, 2 files moved, 0 shares re-owned, 0 left where they are';

		self::assertSame($expect, $counts->sentence(tally: ['foldersMoved' => 1, 'filesMoved' => 2, 'sharesReowned' => 0, 'foldersLeft' => 0]));
		self::assertSame($expect, $counts->sentence(tally: ['foldersMoved' => 1, 'filesMoved' => 2, 'sharesReowned' => 0, 'foldersLeft' => 0, 'idsChanged' => 0]));
	}//end testSentenceOmitsZeroChangedIds()

	/**
	 * A dry run lists each storage kind and says encryption is on.
	 *
	 * @return void
	 */
	public function testPlanSentenceWithStoragesAndEncryption(): void {
		$sentence = (new ObjectFileMoveCounts())->planSentence(
			plan: [
				'homes'      => 5,
				'folders'    => 12,
				'files'      => 40,
				'storages'   => ['local' => 3, 'object' => 2],
				'encrypted'  => true,
				'unreadable' => 1,
			]
		);

		self::assertSame(
			'Dry run, nothing moved: 5 homes to move (3 on local storage, 2 on object storage), 12 folders and 40 files under them, '
			. '1 homes that cannot be read; server-side encryption on (files are re-encrypted for the openregister account)',
			$sentence
		);
	}//end testPlanSentenceWithStoragesAndEncryption()

	/**
	 * A dry run without storages says none, and encryption off.
	 *
	 * @return void
	 */
	public function testPlanSentenceWithoutStoragesUnencrypted(): void {
		$sentence = (new ObjectFileMoveCounts())->planSentence(
			plan: ['homes' => 0, 'folders' => 0, 'files' => 0, 'storages' => [], 'encrypted' => false, 'unreadable' => 0]
		);

		self::assertSame(
			'Dry run, nothing moved: 0 homes to move (none), 0 folders and 0 files under them, 0 homes that cannot be read; server-side encryption off',
			$sentence
		);
	}//end testPlanSentenceWithoutStoragesUnencrypted()
}//end class
