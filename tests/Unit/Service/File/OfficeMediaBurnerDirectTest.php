<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of OfficeMediaBurner::handles and ::burn, which no test called
 * by name: only DOCX and ODT carry a media folder it knows; a type without
 * one is refused before the bytes are opened, naming the file.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\OfficeMediaBurner;
use PHPUnit\Framework\TestCase;

class OfficeMediaBurnerDirectTest extends TestCase
{
    public function testHandlesOnlyKnownOfficeTypes(): void
    {
        $media = new OfficeMediaBurner($this->createMock(ImageBurner::class));
        $this->assertTrue($media->handles('application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
        $this->assertTrue($media->handles('application/vnd.oasis.opendocument.text'));
        $this->assertFalse($media->handles('application/pdf'));
        $this->assertFalse($media->handles('image/png'));
        $this->assertFalse($media->handles(''));
    }

    public function testBurnRefusesATypeWithoutAMediaFolder(): void
    {
        $burner = $this->createMock(ImageBurner::class);
        $burner->expects($this->never())->method($this->anything());

        try {
            (new OfficeMediaBurner($burner))->burn('not a zip', 'application/pdf', [], 'besluit.pdf');
            $this->fail('A PDF must be refused.');
        } catch (ImageRegionNotBurnableException $e) {
            $this->assertStringStartsWith('besluit.pdf could not be redacted', $e->getMessage());
            $this->assertSame('application/pdf files have no media folder this burner knows.', $e->reason);
        }
    }
}
