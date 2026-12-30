<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * OwnFolderFiles directly: which keys are file properties, and that a file
 * property keeps only the files in the object's own folder.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\OwnFolderFiles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\OwnFolderFiles::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class OwnFolderFilesTest extends TestCase
{
    private function files(): OwnFolderFiles
    {
        return new OwnFolderFiles(
            fileProperties: [
                'photo' => ['type' => 'file', 'format' => 'base64'],
                'docs'  => ['type' => 'array', 'items' => ['type' => 'file']],
                'id'    => ['type' => 'file'],
            ],
            ownFileIds: [10 => 10, 20 => 20]
        );
    }

    public function testIsFileKeySkipsMetadataIdAndOtherProperties(): void
    {
        $files = $this->files();

        $this->assertTrue($files->isFileKey('photo'));
        $this->assertTrue($files->isFileKey('docs'));
        $this->assertFalse($files->isFileKey('id'));
        $this->assertFalse($files->isFileKey('@self'));
        $this->assertFalse($files->isFileKey('title'));
    }

    public function testConfigIsTheSchemaPropertyOrEmpty(): void
    {
        $this->assertSame(['type' => 'file', 'format' => 'base64'], $this->files()->config('photo'));
        $this->assertSame([], $this->files()->config('title'));
    }

    public function testHoldsOnlyNumericIdsOfTheOwnFolder(): void
    {
        $files = $this->files();

        $this->assertTrue($files->holds(10));
        $this->assertTrue($files->holds('20'));
        $this->assertFalse($files->holds(30));
        $this->assertFalse($files->holds('abc'));
        $this->assertFalse($files->holds(null));
    }

    public function testASingleFileOutsideTheFolderBecomesNull(): void
    {
        $this->assertNull($this->files()->ownedPart('photo', 30));
        $this->assertNull($this->files()->ownedPart('photo', '30'));
    }

    public function testASingleOwnFileOrANonIdStaysAsItIs(): void
    {
        $this->assertSame(10, $this->files()->ownedPart('photo', 10));
        $this->assertSame('some-string', $this->files()->ownedPart('photo', 'some-string'));
        $this->assertNull($this->files()->ownedPart('photo', null));
    }

    public function testAnArrayKeepsOnlyItsOwnFilesAsAList(): void
    {
        $this->assertSame([10, '20'], $this->files()->ownedPart('docs', [5 => 10, 6 => 30, 7 => '20', 8 => 'x']));
    }

    public function testAnArrayPropertyWithANonArrayValueStaysAsItIs(): void
    {
        $this->assertSame('not-array', $this->files()->ownedPart('docs', 'not-array'));
    }
}
