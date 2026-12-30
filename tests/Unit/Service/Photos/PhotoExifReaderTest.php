<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The reader reads a photo's EXIF from a read-only stream and makes its text storable.
 *
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Photos;

use OCA\OpenRegister\Service\Photos\PhotoExifReader;
use OCP\Files\File;
use OCP\Files\NotPermittedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for PhotoExifReader.
 */
#[CoversClass(PhotoExifReader::class)]
final class PhotoExifReaderTest extends TestCase {

	/**
	 * The file is opened for reading only, and a file without EXIF gives an empty array.
	 *
	 * @return void
	 */
	public function testAFileWithoutExifGivesNothing(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, 'not an image');
		rewind($stream);
		$file = $this->createMock(originalClassName: File::class);
		$file->expects($this->once())->method('fopen')->with('r')->willReturn($stream);
		$file->expects($this->never())->method('putContent');

		$this->assertSame(expected: [], actual: (new PhotoExifReader())->read(file: $file));
	}//end testAFileWithoutExifGivesNothing()

	/**
	 * A file that cannot be opened gives an empty array instead of an error.
	 *
	 * @return void
	 */
	public function testAnUnreadableFileGivesNothing(): void {
		$file = $this->createMock(originalClassName: File::class);
		$file->method('fopen')->willThrowException(new NotPermittedException('no'));

		$this->assertSame(expected: [], actual: (new PhotoExifReader())->read(file: $file));
	}//end testAnUnreadableFileGivesNothing()

	/**
	 * Latin-1 text becomes UTF-8, valid text and other values stay, nested values too.
	 *
	 * @return void
	 */
	public function testTextIsMadeValidUtf8(): void {
		$this->assertSame(
			expected: ['Artist' => 'Jos Gréve', 'Copyright' => 'Café', 'ISO' => 200, 'Nested' => ['Gréve']],
			actual: PhotoExifReader::utf8(value: ['Artist' => "Jos Gr\xE9ve", 'Copyright' => 'Café', 'ISO' => 200, 'Nested' => ["Gr\xE9ve"]])
		);
	}//end testTextIsMadeValidUtf8()
}//end class
