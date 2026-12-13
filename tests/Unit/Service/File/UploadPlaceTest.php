<?php

/**
 * Tests for UploadPlace, where in an upload a scan finding sits.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Service\File\UploadPlace;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(UploadPlace::class)]
final class UploadPlaceTest extends TestCase {

	/**
	 * The file itself has no member and shows its own name.
	 *
	 * @return void
	 */
	public function testTheFileItselfShowsItsName(): void {
		$place = new UploadPlace(fileName: 'upload.zip');

		$this->assertSame(expected: 'upload.zip', actual: $place->fileName);
		$this->assertNull(actual: $place->member);
		$this->assertSame(expected: 'upload.zip', actual: $place->shownName());
	}//end testTheFileItselfShowsItsName()

	/**
	 * A member keeps the file's name and shows the member.
	 *
	 * @return void
	 */
	public function testAMemberKeepsTheFileAndShowsTheMember(): void {
		$file   = new UploadPlace(fileName: 'upload.zip');
		$member = $file->at(member: 'docs/eicar.txt');

		$this->assertSame(expected: 'upload.zip', actual: $member->fileName);
		$this->assertSame(expected: 'docs/eicar.txt', actual: $member->member);
		$this->assertSame(expected: 'docs/eicar.txt', actual: $member->shownName());
		$this->assertNull(actual: $file->member, message: 'at() returns a new place and leaves the file untouched');
	}//end testAMemberKeepsTheFileAndShowsTheMember()
}//end class
