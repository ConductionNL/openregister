<?php

/**
 * A token's two app-data files: its record, read typed, and both deleted together.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-upload-tokens-must-hold-bytes-only-and-expire
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\FormUploadTokenFiles;
use OCA\OpenRegister\Tests\Unit\Service\Form\Fakes\MemoryFolder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Form\FormUploadTokenFiles::class)]
class FormUploadTokenFilesTest extends TestCase {

	private const TOKEN = '0123456789abcdef0123456789abcdef';

	public function testARecordWithItsBytesReadsTyped(): void {
		$folder = new MemoryFolder('form-uploads');
		$folder->newFile(self::TOKEN . '.bin', 'bytes');
		$folder->newFile(self::TOKEN . '.json', (string)json_encode(['formId' => 'f', 'property' => 'p', 'size' => '5', 'expiresAt' => 10]));

		$this->assertSame(
			['formId' => 'f', 'property' => 'p', 'name' => 'upload', 'type' => 'application/octet-stream', 'size' => 5, 'expiresAt' => 10],
			(new FormUploadTokenFiles(folder: $folder))->record(token: self::TOKEN)
		);
	}//end testARecordWithItsBytesReadsTyped()

	public function testAMalformedTokenARecordWithoutBytesOrWithoutExpiryIsNoRecord(): void {
		$folder = new MemoryFolder('form-uploads');
		$folder->newFile(self::TOKEN . '.json', (string)json_encode(['formId' => 'f', 'expiresAt' => 10]));
		$files = new FormUploadTokenFiles(folder: $folder);

		$this->assertNull($files->record(token: '../' . self::TOKEN));
		$this->assertNull($files->record(token: self::TOKEN));

		$folder->newFile(self::TOKEN . '.bin', 'bytes');
		$folder->getFile(self::TOKEN . '.json')->putContent((string)json_encode(['formId' => 'f']));
		$this->assertNull($files->record(token: self::TOKEN));
	}//end testAMalformedTokenARecordWithoutBytesOrWithoutExpiryIsNoRecord()

	public function testDeleteRemovesWhicheverFilesExist(): void {
		$folder = new MemoryFolder('form-uploads');
		$folder->newFile(self::TOKEN . '.bin', 'bytes');

		(new FormUploadTokenFiles(folder: $folder))->delete(token: self::TOKEN);

		$this->assertSame([], $folder->getDirectoryListing());
	}//end testDeleteRemovesWhicheverFilesExist()
}//end class
