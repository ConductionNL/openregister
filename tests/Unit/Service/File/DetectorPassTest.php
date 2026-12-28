<?php

/**
 * Unit tests for DetectorPass.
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

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ImageBurnerInterface;
use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;
use OCA\OpenRegister\Service\File\AnonymiqRegionDetector;
use OCA\OpenRegister\Service\File\DetectorPass;
use OCA\OpenRegister\Service\File\DetectorRegionStore;
use OCA\OpenRegister\Service\File\ImageDetection;
use OCA\OpenRegister\Service\File\ImageRedactionRecords;
use OCA\OpenRegister\Service\File\ImageRedactionTools;
use OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry;
use OCA\OpenRegister\Service\File\OcrWordLocator;
use OCP\Files\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DetectorPassTest extends TestCase {

	private AnonymiqRegionDetector&MockObject $anonymiq;

	private EntityRelationMapperInterface&MockObject $relations;

	protected function setUp(): void {
		$this->anonymiq = $this->createMock(AnonymiqRegionDetector::class);
		$this->anonymiq->method('name')->willReturn('anonymiq');
		$this->relations = $this->createMock(EntityRelationMapperInterface::class);
	}

	private function pass(?PdfPageImagesInterface $pdfImages=null): DetectorPass {
		$entities = $this->createMock(GdprEntityMapperInterface::class);
		$entities->method('findOneInOrganisation')->willReturnCallback(
			function (): GdprEntity {
				$entity = new GdprEntity();
				$entity->setId(7);
				return $entity;
			}
		);
		$records = new ImageRedactionRecords(chunks: $this->createMock(ChunkSourceReaderInterface::class), relations: $this->relations, entities: $entities);
		$tools   = new ImageRedactionTools(
			detectors: new ImageRegionDetectorRegistry($this->anonymiq),
			locator: new OcrWordLocator(),
			burner: $this->createMock(ImageBurnerInterface::class),
			pdfImages: $pdfImages
		);

		return new DetectorPass(tools: $tools, store: new DetectorRegionStore(records: $records, newRelation: static fn (): EntityRelation => new EntityRelation()));
	}

	private function file(string $mimeType, string $content='bytes'): File {
		$file = $this->createMock(File::class);
		$file->method('getMimeType')->willReturn($mimeType);
		$file->method('getContent')->willReturn($content);
		$file->method('getName')->willReturn('scan');
		return $file;
	}

	public function testAStandaloneImageIsHandedOverAsItself(): void {
		$this->assertSame(['standalone' => 'png-bytes'], $this->pass()->pagesOf(file: $this->file(mimeType: 'image/png', content: 'png-bytes'), mimeType: 'image/png'));
	}

	public function testAPdfWithoutAPageImageReaderSaysWhy(): void {
		$pages = $this->pass()->pagesOf(file: $this->file(mimeType: 'application/pdf'), mimeType: 'application/pdf');

		$this->assertSame(['reason' => 'page images of application/pdf files are not handed to detectors yet'], $pages);
	}

	public function testAPdfWhosePagesCannotBeReadReportsTheError(): void {
		$reader = $this->createMock(PdfPageImagesInterface::class);
		$reader->method('pageImages')->willThrowException(new RuntimeException('broken PDF'));

		$this->assertSame(['reason' => 'broken PDF'], $this->pass(pdfImages: $reader)->pagesOf(file: $this->file(mimeType: 'application/pdf'), mimeType: 'application/pdf'));
	}

	public function testADetectorThatIsNotInstalledReportsSoAndFindsNothing(): void {
		$this->anonymiq->method('isInstalled')->willReturn(false);

		$found = $this->pass()->runDetectors(pages: ['standalone' => 'x'], target: ['fileId' => 1, 'chunkId' => 2, 'sourceOrganisation' => null]);

		$this->assertSame([], $found['regions']);
		$this->assertSame(ImageDetection::DETECTOR_NOT_INSTALLED, $found['statuses']['anonymiq']['status']);
	}

	public function testPdfPageRegionsAreStoredOnTheirPageWithTheClassesEveryPageChecked(): void {
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->method('detect')->willReturnCallback(
			fn (string $bytes, ?int $page): array => [
				'detector' => ['name' => 'anonymiq', 'version' => '0.4.1', 'classes' => ($page === 1 ? ['FACE', 'PLATE'] : ['FACE'])],
				'regions' => [['entityType' => 'face', 'confidence' => 0.8, 'box' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2]]],
			]
		);
		$this->relations->method('findByEntityId')->willReturn([]);
		$this->relations->method('insert')->willReturnCallback(
			function (EntityRelation $relation): EntityRelation {
				$relation->setId(100 + (int) $relation->getPage());
				return $relation;
			}
		);

		$found = $this->pass()->runDetectors(pages: ['images' => [1 => 'p1', 2 => 'p2']], target: ['fileId' => 1, 'chunkId' => 2, 'sourceOrganisation' => null]);

		$this->assertSame([1, 2], array_map(fn ($region) => $region->page, $found['regions']));
		$this->assertSame([101, 102], array_map(fn ($region) => $region->relationId, $found['regions']));
		$this->assertSame('FACE', $found['regions'][0]->entityType);
		$this->assertSame(['status' => ImageDetection::DETECTOR_RAN, 'reason' => null, 'classes' => ['FACE']], $found['statuses']['anonymiq']);
	}

	public function testADetectorThatFailsIsReportedAsFailed(): void {
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->method('detect')->willThrowException(new RuntimeException('ExApp timed out'));

		$found = $this->pass()->runDetectors(pages: ['standalone' => 'x'], target: ['fileId' => 1, 'chunkId' => 2, 'sourceOrganisation' => null]);

		$this->assertSame(['status' => ImageDetection::DETECTOR_FAILED, 'reason' => 'ExApp timed out'], $found['statuses']['anonymiq']);
	}
}
