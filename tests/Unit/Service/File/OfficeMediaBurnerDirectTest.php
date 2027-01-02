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

use OCA\OpenRegister\Service\File\FileRegions;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\RegionFinding;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\OfficeMediaBurner;
use OCA\OpenRegister\Service\File\TypedImage;
use PHPUnit\Framework\TestCase;
use ZipArchive;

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

    private const DOCX = 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

    public function testBurnReplacesOnlyTheAddressedMediaPartWithStandaloneRegions(): void
    {
        $burner = $this->createMock(ImageBurner::class);
        $burner->expects($this->once())->method('burn')
            ->willReturnCallback(function (TypedImage $image, FileRegions $burn): string {
                $this->assertSame('second', $image->bytes);
                $this->assertSame('image/jpeg', $image->mimeType);
                $this->assertSame('besluit.docx', $burn->fileName);
                $regions = $burn->regions;
                $this->assertCount(2, $regions);
                $this->assertNull($regions[0]->page);
                $this->assertSame('PERSON', $regions[0]->entityType);
                $this->assertSame(7, $regions[1]->relationId);
                return 'burned';
            });

        $docx = $this->archive(['word/document.xml' => '<w/>', 'word/media/a.png' => 'first', 'word/media/b.JPG' => 'second']);
        $out  = (new OfficeMediaBurner($burner))->burn($docx, self::DOCX, [$this->region(2), $this->region(2, 7)], 'besluit.docx');

        $parts = $this->parts($out);
        $this->assertSame(['word/document.xml' => '<w/>', 'word/media/a.png' => 'first', 'word/media/b.JPG' => 'burned'], $parts);
    }

    public function testBurnRefusesARegionAddressingNoImage(): void
    {
        $burner = $this->createMock(ImageBurner::class);
        $burner->expects($this->never())->method($this->anything());
        $docx = $this->archive(['word/media/a.png' => 'first']);

        try {
            (new OfficeMediaBurner($burner))->burn($docx, self::DOCX, [$this->region(3)], 'besluit.docx');
            $this->fail('A region on a third image of one must be refused.');
        } catch (ImageRegionNotBurnableException $e) {
            $this->assertSame('the document has 1 images, so the region addresses none of them.', $e->reason);
        }
    }

    public function testBurnRefusesAnImageFormatItCannotReencode(): void
    {
        $burner = $this->createMock(ImageBurner::class);
        $burner->expects($this->never())->method($this->anything());
        $docx = $this->archive(['word/media/a.emf' => 'vector']);

        try {
            (new OfficeMediaBurner($burner))->burn($docx, self::DOCX, [$this->region(1)], 'besluit.docx');
            $this->fail('An EMF image must be refused.');
        } catch (ImageRegionNotBurnableException $e) {
            $this->assertSame('the image word/media/a.emf is in a format that cannot be burned.', $e->reason);
        }
    }

    private function region(int $page, ?int $relationId = null): ImageRegion
    {
        return new ImageRegion(page: $page, box: ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'detector', relationId: $relationId));
    }

    /**
     * @param array<string, string> $parts
     */
    private function archive(array $parts): string
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'or-test-');
        $zip  = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($parts as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = (string)file_get_contents($path);
        unlink($path);
        return $bytes;
    }

    /**
     * @return array<string, string>
     */
    private function parts(string $bytes): array
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'or-test-');
        file_put_contents($path, $bytes);
        $zip = new ZipArchive();
        $zip->open($path);
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name         = (string)$zip->getNameIndex($i);
            $parts[$name] = (string)$zip->getFromName($name);
        }
        $zip->close();
        unlink($path);
        return $parts;
    }
}
