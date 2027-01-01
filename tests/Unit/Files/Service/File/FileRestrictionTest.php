<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A read restriction is built from its readers and its note, and reads as one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Files\Service\File\FileReaders;
use OCA\OpenRegister\Files\Service\File\FileRestriction;
use OCA\OpenRegister\Files\Service\File\RestrictionNote;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * FileRestriction, FileReaders and RestrictionNote.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-file-in-an-objects-folder-can-carry-a-read-restriction-req-pfrr-001
 */
#[CoversClass(FileRestriction::class)]
#[CoversClass(FileReaders::class)]
#[CoversClass(RestrictionNote::class)]
final class FileRestrictionTest extends TestCase {

	/**
	 * The readers' users and groups and the note's reason and author each land in their own field.
	 *
	 * @return void
	 */
	public function testTheReadersAndTheNoteFillTheirOwnFields(): void {
		$restriction = new FileRestriction(
			readers: new FileReaders(users: ['pieter', '1001'], groups: ['woo-team']),
			note: new RestrictionNote(reason: 'Commercially sensitive prices', setBy: 'pieter')
		);

		self::assertSame(
			expected: [['pieter', '1001'], ['woo-team'], 'Commercially sensitive prices', 'pieter'],
			actual: [$restriction->users, $restriction->groups, $restriction->reason, $restriction->setBy]
		);
	}//end testTheReadersAndTheNoteFillTheirOwnFields()

	/**
	 * A restriction to groups only keeps an empty user list, and the keys of the lists as given.
	 *
	 * @return void
	 */
	public function testAGroupOnlyRestrictionKeepsAnEmptyUserList(): void {
		$restriction = new FileRestriction(
			readers: new FileReaders(users: [], groups: [2 => 'board']),
			note: new RestrictionNote(reason: 'Board only', setBy: '')
		);

		self::assertSame(expected: [], actual: $restriction->users);
		self::assertSame(expected: [2 => 'board'], actual: $restriction->groups);
		self::assertSame(expected: '', actual: $restriction->setBy);
	}//end testAGroupOnlyRestrictionKeepsAnEmptyUserList()
}//end class
