<?php

/**
 * Unit tests for OfficeTokenGrant.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;
use DateTimeImmutable;

use OCA\OpenRegister\Files\Service\File\OfficeOpenRequest;
use OCA\OpenRegister\Files\Service\File\OfficeTokenGrant;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;

/**
 * What one Office token is issued for: the file id as the token stores it, and
 * the name the editor is shown under.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class OfficeTokenGrantTest extends TestCase {

	/**
	 * A grant for file 4711, opened by the given editor.
	 *
	 * @param string $displayName The editor's display name.
	 * @param bool   $writable    Whether the token may save.
	 *
	 * @return OfficeTokenGrant
	 */
	private function grant(string $displayName, bool $writable = true): OfficeTokenGrant {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('getId')->willReturn(4711);

		return new OfficeTokenGrant(
			request: new OfficeOpenRequest(file: $file, editorUid: 'j.devries', displayName: $displayName, canWrite: true),
			writable: $writable
		);
	}//end grant()

	/**
	 * The file id is stored as a string.
	 *
	 * @return void
	 */
	public function testTheFileIdIsStoredAsAString(): void {
		$this->assertSame(expected: '4711', actual: $this->grant(displayName: 'Jan de Vries')->fileId());
	}//end testTheFileIdIsStoredAsAString()

	/**
	 * The editor is shown under their display name.
	 *
	 * @return void
	 */
	public function testTheEditorIsShownUnderTheirDisplayName(): void {
		$this->assertSame(expected: 'Jan de Vries', actual: $this->grant(displayName: 'Jan de Vries')->guestName());
	}//end testTheEditorIsShownUnderTheirDisplayName()

	/**
	 * Without a display name the editor is shown under their uid, never as a blank.
	 *
	 * @return void
	 */
	public function testWithoutADisplayNameTheUidIsShown(): void {
		$this->assertSame(expected: 'j.devries', actual: $this->grant(displayName: '')->guestName());
	}//end testWithoutADisplayNameTheUidIsShown()

	/**
	 * The write right is the one the grant was issued with, not the caller's alone.
	 *
	 * @return void
	 */
	public function testTheWriteRightIsTheGrantsOwn(): void {
		$this->assertFalse(condition: $this->grant(displayName: 'Jan de Vries', writable: false)->writable);
		$this->assertTrue(condition: $this->grant(displayName: 'Jan de Vries', writable: false)->request->canWrite);
	}//end testTheWriteRightIsTheGrantsOwn()
}//end class
