<?php

/**
 * Unit tests for ImageBurns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\Files\ImageBurnerInterface;
use OCA\OpenRegister\Service\File\AnonymiqRegionDetector;
use OCA\OpenRegister\Service\File\EmbeddedImageDocument;
use OCA\OpenRegister\Service\File\ImageBurns;
use OCA\OpenRegister\Service\File\ImageRedactionTools;
use OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

final class ImageBurnsTest extends TestCase {

	/**
	 * The image burner the service burns with.
	 *
	 * @var ImageBurnerInterface&MockObject
	 */
	private ImageBurnerInterface&MockObject $burner;

	protected function setUp(): void {
		$this->burner = $this->createMock(ImageBurnerInterface::class);
	}

	private function burns(): ImageBurns {
		return new ImageBurns(tools: new ImageRedactionTools(
			detectors: new ImageRegionDetectorRegistry($this->createMock(AnonymiqRegionDetector::class)),
			burner: $this->burner
		));
	}

	public function testAPdfAndAnOfficeFileHaveEmbeddedImagesAPlainTextFileDoesNot(): void {
		$burns = $this->burns();

		$this->assertTrue($burns->burnsEmbeddedImages(mimeType: 'application/pdf'));
		$this->assertTrue($burns->burnsEmbeddedImages(mimeType: 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'));
		$this->assertFalse($burns->burnsEmbeddedImages(mimeType: 'text/plain'));
	}

	public function testAPdfIsBurnedPageByPage(): void {
		$this->burner->expects($this->once())->method('burnPdfPages')->with('pdf', [], 'a.pdf')->willReturn('burned');

		$document = new EmbeddedImageDocument(bytes: 'pdf', mimeType: 'application/pdf', fileName: 'a.pdf');

		$this->assertSame('burned', $this->burns()->burnEmbeddedImages(document: $document, regions: []));
	}

	public function testATypeWithoutImagesIsRefused(): void {
		$this->expectException(ImageRegionNotBurnableException::class);

		$this->burns()->burnEmbeddedImages(document: new EmbeddedImageDocument(bytes: 'x', mimeType: 'text/plain', fileName: 'a.txt'), regions: []);
	}

	public function testAnImageInsideAnUnsupportedFileIsRefused(): void {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('text/plain');
		$file->method('getName')->willReturn('a.txt');

		$this->expectException(ImageRegionNotBurnableException::class);

		$this->burns()->redactImage(file: $file, regions: []);
	}

	public function testAStandaloneImageIsBurnedIntoAnAnonymisedSibling(): void {
		$this->burner->method('burn')->willReturn('burned-png');
		$sibling = $this->createMock(File::class);
		$parent  = $this->createMock(Folder::class);
		$parent->method('nodeExists')->with('scan_anonymized.png')->willReturn(false);
		$parent->expects($this->once())->method('newFile')->with('scan_anonymized.png', 'burned-png')->willReturn($sibling);
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('image/png');
		$file->method('getName')->willReturn('scan.png');
		$file->method('getContent')->willReturn('png');
		$file->method('getParent')->willReturn($parent);

		$this->assertSame($sibling, $this->burns()->redactImage(file: $file, regions: []));
	}

	public function testAnEarlierSiblingIsOverwritten(): void {
		$this->burner->method('burn')->willReturn('burned-png');
		$existing = $this->createMock(File::class);
		$existing->expects($this->once())->method('putContent')->with('burned-png');
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturn(true);
		$parent->method('get')->with('scan_anonymized')->willReturn($existing);
		$parent->expects($this->never())->method('newFile');
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn('image/jpeg');
		$file->method('getName')->willReturn('scan');
		$file->method('getContent')->willReturn('jpg');
		$file->method('getParent')->willReturn($parent);

		$this->assertSame($existing, $this->burns()->redactImage(file: $file, regions: []));
	}
}
