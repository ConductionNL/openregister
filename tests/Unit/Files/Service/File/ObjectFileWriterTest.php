<?php

/**
 * ObjectFileWriter saves a file on a stored object and refuses anything else.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\ObjectFileWriter;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Files\Service\File\ObjectFileWriter
 */
class ObjectFileWriterTest extends TestCase
{
    /**
     * A stored object's file goes through FileService's upsert.
     *
     * @return void
     */
    public function testAStoredObjectGetsItsFile(): void
    {
        $object = new ObjectEntity();
        $file   = $this->createMock(File::class);
        $files  = $this->createMock(FileServiceInterface::class);
        $files->expects($this->once())
            ->method('saveFile')
            ->with(
                $this->identicalTo($object),
                $this->callback(fn (FileUpload $upload): bool => true)
            )
            ->willReturn($file);

        $written = (new ObjectFileWriter(files: $files))->writeObjectFile(object: $object, fileName: 'a.txt', content: 'x', share: true);

        $this->assertSame(expected: $file, actual: $written);
    }//end testAStoredObjectGetsItsFile()

    /**
     * Anything that is not a stored object entity has no folder and is refused before FileService.
     *
     * @return void
     */
    public function testAnObjectWithoutAFolderIsRefused(): void
    {
        $files = $this->createMock(FileServiceInterface::class);
        $files->expects($this->never())->method('saveFile');

        $this->expectException(InvalidArgumentException::class);
        $notStored = $this->createMock(ObjectEntityInterface::class);
        (new ObjectFileWriter(files: $files))->writeObjectFile(object: $notStored, fileName: 'a.txt', content: 'x');
    }//end testAnObjectWithoutAFolderIsRefused()
}//end class
