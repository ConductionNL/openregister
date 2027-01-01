<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One presentation read and its clean-up, directly: closing releases the
 * package and the temporary file, and is safe before either is opened.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Files\Service\TextExtraction\PresentationRead;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;
use ZipArchive;

class PresentationReadTest extends TestCase
{
    public function testItKeepsTheFileAndTypeAndStartsUnopened(): void
    {
        $file = $this->createMock(File::class);
        $read = new PresentationRead($file, 'application/vnd.ms-powerpoint');

        self::assertSame($file, $read->file);
        self::assertSame('application/vnd.ms-powerpoint', $read->mimeType);
        self::assertNull($read->tempFile);
        self::assertNull($read->zip);

        $read->close();
    }

    public function testCloseReleasesTheTemporaryFileAndThePackage(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'pptx');
        $zip  = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('ppt/presentation.xml', '<p/>');
        $zip->close();
        $zip->open($path);

        $read           = new PresentationRead($this->createMock(File::class), 'pptx');
        $read->zip      = $zip;
        $read->tempFile = fopen('php://memory', 'r+');
        $handle         = $read->tempFile;

        $read->close();

        self::assertFalse(is_resource($handle));
        unlink($path);
    }

    public function testCloseIgnoresATemporaryFileThatIsAlreadyClosed(): void
    {
        $read           = new PresentationRead($this->createMock(File::class), 'pptx');
        $read->tempFile = fopen('php://memory', 'r+');
        fclose($read->tempFile);

        $read->close();

        $this->addToAssertionCount(1);
    }
}
