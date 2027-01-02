<?php

/**
 * ImageRedactionService: regions found through OCR words and detectors, burned into pixels.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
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

namespace OCA\OpenRegister\Tests\Unit\Service\File;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\AnonymisationLog;
use OCA\OpenRegister\Files\Db\AnonymisationLogMapper;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Service\Anonymisation\PipelineSteps;
use OCA\OpenRegister\Service\File\AnonymiqRegionDetector;
use OCA\OpenRegister\Service\File\ImageBurner;
use OCA\OpenRegister\Service\File\ImageRedactionBookkeeping;
use OCA\OpenRegister\Service\File\ImageRedactionRecords;
use OCA\OpenRegister\Service\File\ImageRedactionService;
use OCA\OpenRegister\Service\File\ImageRedactionTools;
use OCA\OpenRegister\Service\File\ImageRegion;
use OCA\OpenRegister\Service\File\RegionFinding;
use OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry;
use OCA\OpenRegister\Service\File\ImageRegionNotBurnableException;
use OCA\OpenRegister\Service\File\OcrWordLocator;
use OCA\OpenRegister\Service\File\OfficeDocument;
use OCA\OpenRegister\Service\File\OfficeMediaBurner;
use OCA\OpenRegister\Kernel\Contracts\PdfPageImagesInterface;
use OCA\OpenRegister\Service\File\PdfImageBurner;
use OCA\OpenRegister\Service\File\TiffCodec;
use OCP\Files\File;
use OCP\Files\Folder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\File\ImageRedactionService::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\ImageBurner::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\OfficeMediaBurner::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OfficeDocument::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\PdfImageBurner::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\TiffCodec::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\TiffEncoder::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\TiffColourModel::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\TiffLayoutCheck::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\TiffBytes::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\TiffPageRows::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\TiffPageShape::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\AnonymisationLog::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageDetection::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegion::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegionDetectorRegistry::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRegionNotBurnableException::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWordLocator::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OcrWords::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation\EntityRelationFieldTypes::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
#[UsesClass(\OCA\OpenRegister\Db\GdprEntity::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\PipelineSteps::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfPageBlanker::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfScanPage::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfTextLayerWords::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\TiffLzwDecoder::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageDecoder::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PdfImageUnreadableException::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRedactionRecords::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ImageRedactionTools::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\Pdf\PdfPageTreeGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\OfficeDocument::class)]
final class ImageRedactionServiceTest extends TestCase {

	private ChunkSourceReaderInterface&MockObject $chunks;

	private EntityRelationMapperInterface&MockObject $relations;

	private GdprEntityMapperInterface&MockObject $entities;

	private AnonymiqRegionDetector&MockObject $anonymiq;

	/**
	 * Where detection runs are recorded.
	 *
	 * @var AnonymisationLogMapper&MockObject
	 */
	private AnonymisationLogMapper&MockObject $runs;

	/** @var list<AnonymisationLog> Detection runs recorded on the log. */
	private array $recorded = [];

	/** @var array<string, string> Files written next to the source, by name. */
	private array $written = [];

	protected function setUp(): void {
		$this->chunks = $this->createMock(ChunkSourceReaderInterface::class);
		$this->relations = $this->createMock(EntityRelationMapperInterface::class);
		$this->entities = $this->createMock(GdprEntityMapperInterface::class);
		$this->anonymiq = $this->createMock(AnonymiqRegionDetector::class);
		$this->anonymiq->method('name')->willReturn('anonymiq');
		$this->runs = $this->createMock(AnonymisationLogMapper::class);
		$this->runs->method('insert')->willReturnCallback(
			function (AnonymisationLog $run): AnonymisationLog {
				$this->recorded[] = $run;
				return $run;
			}
		);
	}//end setUp()

	private function service(): ImageRedactionService {
		return new ImageRedactionService(
			records: new ImageRedactionRecords(
				chunks: $this->chunks,
				relations: $this->relations,
				entities: $this->entities,
				bookkeeping: new ImageRedactionBookkeeping(runs: $this->runs)
			),
			tools: new ImageRedactionTools(
				detectors: new ImageRegionDetectorRegistry($this->anonymiq),
				burner: new ImageBurner()
			)
		);
	}//end service()

	/**
	 * An office archive holding the given parts.
	 *
	 * @param array<string, string> $parts The part bytes by name, in archive order.
	 *
	 * @return string The archive bytes.
	 */
	private static function archive(array $parts): string {
		$path = (string)tempnam(sys_get_temp_dir(), 'or-test-');
		$zip = new \ZipArchive();
		$zip->open($path, \ZipArchive::OVERWRITE);
		foreach ($parts as $name => $bytes) {
			$zip->addFromString($name, $bytes);
		}

		$zip->close();
		$bytes = (string)file_get_contents($path);
		unlink($path);

		return $bytes;
	}//end archive()

	/**
	 * The parts of an office archive.
	 *
	 * @param string $bytes The archive bytes.
	 *
	 * @return array<string, string> The part bytes by name.
	 */
	private static function parts(string $bytes): array {
		$path = (string)tempnam(sys_get_temp_dir(), 'or-test-');
		file_put_contents($path, $bytes);
		$zip = new \ZipArchive();
		$zip->open($path);
		$parts = [];
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$parts[(string)$zip->getNameIndex($i)] = (string)$zip->getFromIndex($i);
		}

		$zip->close();
		unlink($path);

		return $parts;
	}//end parts()

	/**
	 * A file whose parent records what is written next to it.
	 */
	private function file(string $name, string $mimeType, string $content = 'bytes', bool $siblingExists = false): File&MockObject {
		$parent = $this->createMock(Folder::class);
		$parent->method('nodeExists')->willReturn($siblingExists);
		$parent->method('newFile')->willReturnCallback(
			function (string $path, ?string $content): File {
				$this->written[$path] = (string)$content;
				$created = $this->createMock(File::class);
				$created->method('getName')->willReturn($path);
				return $created;
			}
		);
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(42);
		$file->method('getName')->willReturn($name);
		$file->method('getMimeType')->willReturn($mimeType);
		$file->method('getContent')->willReturn($content);
		$file->method('getParent')->willReturn($parent);
		return $file;
	}//end file()

	/**
	 * The file's metadata chunk with the given OCR words (null: no OCR at all).
	 */
	private function ocrWords(?array $words, ?string $organisation = null): void {
		$metadata = new Chunk();
		$metadata->setId(900);
		$metadata->setOrganisation($organisation);
		$metadata->setChunkIndex(-1);
		$reference = ['type' => 'metadata'];
		if ($words !== null) {
			$reference['ocrWords'] = $words;
		}

		$metadata->setPositionReference($reference);
		$content = new Chunk();
		$content->setChunkIndex(0);
		$this->chunks->method('findBySource')->with('file', 42)->willReturn([$content, $metadata]);
	}//end ocrWords()

	private static function janJansen(): array {
		return [
			['text' => 'Geachte', 'page' => 1, 'box' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.02]],
			['text' => 'Jan', 'page' => 1, 'box' => ['x' => 0.25, 'y' => 0.1, 'w' => 0.05, 'h' => 0.02]],
			['text' => 'Jansen,', 'page' => 1, 'box' => ['x' => 0.31, 'y' => 0.1, 'w' => 0.09, 'h' => 0.025]],
		];
	}//end janJansen()

	/**
	 * A PNG of the given size filled with a gradient, so no pixel is black by accident.
	 */
	private static function gradient(int $width, int $height, string $format): string {
		$image = imagecreatetruecolor($width, $height);
		for ($x = 0; $x < $width; $x++) {
			for ($y = 0; $y < $height; $y++) {
				imagesetpixel($image, $x, $y, imagecolorallocate($image, 60 + ($x % 190), 80 + ($y % 170), 200));
			}
		}

		ob_start();
		if ($format === 'jpeg') {
			imagejpeg($image, null, 90);
		} else {
			imagepng($image);
		}

		return (string)ob_get_clean();
	}//end gradient()

	/**
	 * The distinct colours inside a pixel rectangle of an encoded image.
	 *
	 * @return list<int>
	 */
	private static function colours(string $bytes, int $left, int $top, int $right, int $bottom): array {
		$image = imagecreatefromstring($bytes);
		$seen = [];
		for ($x = $left; $x <= $right; $x++) {
			for ($y = $top; $y <= $bottom; $y++) {
				$seen[imagecolorat($image, $x, $y)] = true;
			}
		}

		return array_keys($seen);
	}//end colours()

	public function testAnOcrLocatedNameBecomesARegion(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->with(42)->willReturn(
			[['relation_id' => 5, 'entity_id' => 3, 'position_start' => 8, 'position_end' => 18, 'confidence' => 0.9, 'entity_type' => 'PERSON', 'entity_value' => 'Jan Jansen', 'category' => 'personal_data']]
		);
		$relation = new EntityRelation();
		$relation->setId(5);
		$this->relations->method('find')->with(5)->willReturn($relation);
		$this->relations->expects($this->once())->method('update')->with($this->identicalTo($relation));

		$detection = $this->service()->detectImage($this->file('scan.pdf', 'application/pdf'));

		$this->assertTrue($detection->detected);
		$this->assertCount(1, $detection->regions);
		$this->assertSame('PERSON', $detection->regions[0]->entityType);
		$this->assertSame(ImageRegion::SOURCE_OCR, $detection->regions[0]->source);
		$this->assertSame(5, $detection->regions[0]->relationId);
		$this->assertSame(1, $relation->getPage());
		$this->assertEqualsWithDelta(['x' => 0.25, 'y' => 0.1, 'w' => 0.15, 'h' => 0.025], $relation->getBox(), 1e-9);
	}//end testAnOcrLocatedNameBecomesARegion()

	public function testTheSecondRelationOfAValueTakesItsSecondPlace(): void {
		$words = array_merge(self::janJansen(), [['text' => 'Jansen', 'page' => 2, 'box' => ['x' => 0.5, 'y' => 0.5, 'w' => 0.1, 'h' => 0.02]]]);
		$this->ocrWords($words);
		$row = ['entity_type' => 'PERSON', 'entity_value' => 'Jansen', 'confidence' => 0.8];
		$this->relations->method('findEntitiesForFile')->willReturn([$row + ['relation_id' => 1], $row + ['relation_id' => 2], $row + ['relation_id' => 3]]);
		$this->relations->method('find')->willReturnCallback(static fn (int $id): EntityRelation => new EntityRelation());

		$detection = $this->service()->detectImage($this->file('scan.pdf', 'application/pdf'));

		$this->assertSame([1, 2], array_map(static fn (ImageRegion $region): ?int => $region->page, $detection->regions), 'The third relation has no third place and gets no box.');
		$this->assertSame([1, 2], array_map(static fn (ImageRegion $region): ?int => $region->relationId, $detection->regions));
	}//end testTheSecondRelationOfAValueTakesItsSecondPlace()

	public function testAFindingStoredAfterTheOcrIsLocatedOnItsWords(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->with(42)->willReturn(
			[['relation_id' => 5, 'entity_id' => 3, 'confidence' => 1.0, 'entity_type' => 'PERSON', 'entity_value' => 'Jan Jansen']]
		);
		$relation = new EntityRelation();
		$relation->setId(5);
		$this->relations->method('find')->with(5)->willReturn($relation);
		$this->relations->expects($this->once())->method('update')->with($this->identicalTo($relation));
		$this->anonymiq->expects($this->never())->method('detect');

		$located = $this->service()->locateTextFindings($this->file('scan.pdf', 'application/pdf'));

		$this->assertSame(1, $located);
		$this->assertSame(1, $relation->getPage());
		$this->assertEqualsWithDelta(['x' => 0.25, 'y' => 0.1, 'w' => 0.15, 'h' => 0.025], $relation->getBox(), 1e-9);
	}//end testAFindingStoredAfterTheOcrIsLocatedOnItsWords()

	public function testAScanWhoseOcrLayerWasReadAsTextIsLocatedOnItsTextLayer(): void {
		$this->ocrWords(null);
		$this->relations->method('findEntitiesForFile')->with(42)->willReturn(
			[['relation_id' => 5, 'entity_id' => 3, 'confidence' => 0.85, 'entity_type' => 'SSN', 'entity_value' => '123456782']]
		);
		$relation = new EntityRelation();
		$relation->setId(5);
		$this->relations->method('find')->with(5)->willReturn($relation);
		$this->relations->expects($this->once())->method('update')->with($this->identicalTo($relation));
		$service = new ImageRedactionService(
			records: new ImageRedactionRecords(
				chunks: $this->chunks,
				relations: $this->relations,
				entities: $this->entities,
				bookkeeping: new ImageRedactionBookkeeping(runs: $this->runs)
			),
			tools: new ImageRedactionTools(
				detectors: new ImageRegionDetectorRegistry($this->anonymiq),
				burner: new ImageBurner()
			)
		);
		$scan = PdfImageFixture::onePage(PdfImageFixture::jpegImage(), 'BSN 123456782');

		$located = $service->locateTextFindings($this->file('scan.pdf', 'application/pdf', $scan));

		$this->assertSame(1, $located);
		$this->assertSame(1, $relation->getPage());
		$box = $relation->getBox();
		$this->assertGreaterThan(0.1, $box['x'], 'The BSN starts after "BSN ".');
		$this->assertEqualsWithDelta(0.38, $box['y'], 0.01, 'From one font size above the baseline at 50 pt of 100.');
	}//end testAScanWhoseOcrLayerWasReadAsTextIsLocatedOnItsTextLayer()

	public function testWithoutOcrWordsNoFindingIsLocated(): void {
		$this->ocrWords(null);
		$this->relations->expects($this->never())->method('update');

		$this->assertSame(0, $this->service()->locateTextFindings($this->file('photo.png', 'image/png')));
	}//end testWithoutOcrWordsNoFindingIsLocated()

	public function testAnImageWithoutOcrIsNotDetectable(): void {
		$this->ocrWords(null);
		$this->relations->expects($this->never())->method('update');
		$this->relations->expects($this->never())->method('insert');
		$this->anonymiq->expects($this->never())->method('detect');

		$detection = $this->service()->detectImage($this->file('photo.png', 'image/png'));

		$this->assertFalse($detection->detected);
		$this->assertSame([], $detection->regions);
		$this->assertStringContainsString('No OCR words with positions were provided', (string)$detection->reason);
		$this->assertStringContainsString('extractFromProvidedText()', (string)$detection->reason);
	}//end testAnImageWithoutOcrIsNotDetectable()

	public function testAnImageThatWasNeverExtractedIsNotDetectable(): void {
		$this->chunks->method('findBySource')->willReturn([]);

		$this->assertFalse($this->service()->detectImage($this->file('photo.png', 'image/png'))->detected);
	}//end testAnImageThatWasNeverExtractedIsNotDetectable()

	public function testAnAbsentDetectorIsRecordedAsNotRun(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(false);
		$this->anonymiq->expects($this->never())->method('detect');

		$detection = $this->service()->detectImage($this->file('photo.png', 'image/png'));

		$this->assertTrue($detection->detected);
		$this->assertSame(['anonymiq' => ['status' => 'not-installed', 'reason' => 'not-installed']], $detection->detectors);
		$this->assertSame('not-run', $detection->toArray()['objectDetection']);

		$this->assertCount(1, $this->recorded, 'The detection run is recorded on the anonymisation log.');
		$run = $this->recorded[0];
		$this->assertSame('ImageDetection', $run->getEngine());
		$this->assertSame('success', $run->getStatus());
		$step = $run->getStepsArray()['image-detection'];
		$this->assertSame('not-run', $step['objectDetection']);
		$this->assertSame(['anonymiq' => ['status' => 'not-installed', 'reason' => 'not-installed']], $step['detectors']);
	}//end testAnAbsentDetectorIsRecordedAsNotRun()

	public function testAnImageThatCouldNotBeDetectedIsRecordedAsAFailedRunNotAsClean(): void {
		$this->ocrWords(null);

		$this->service()->detectImage($this->file('scan.png', 'image/png'));

		$this->assertCount(1, $this->recorded);
		$this->assertSame('failure', $this->recorded[0]->getStatus());
		$this->assertSame(ImageRedactionService::NO_OCR, $this->recorded[0]->getReason());
		$this->assertSame('skipped', $this->recorded[0]->getStepsArray()['image-detection']['outcome']);
	}//end testAnImageThatCouldNotBeDetectedIsRecordedAsAFailedRunNotAsClean()

	public function testARanDetectorIsRecordedWithItsRegions(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->method('detect')->willThrowException(new RuntimeException('ExApp timed out'));

		$this->service()->detectImage($this->file('photo.png', 'image/png'));

		$step = $this->recorded[0]->getStepsArray()['image-detection'];
		$this->assertSame(['anonymiq' => ['status' => 'failed', 'reason' => 'ExApp timed out']], $step['detectors']);
		$this->assertSame('not-run', $step['objectDetection']);
		$this->assertSame(0, $step['regions']);
	}//end testARanDetectorIsRecordedWithItsRegions()

	public function testADetectorRegionIsStoredWithPageBoxAndSource(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->expects($this->once())->method('detect')->with('PNG', null)->willReturn(
			[
				'regions' => [['page' => null, 'box' => ['x' => 0.6, 'y' => 0.8, 'w' => 0.25, 'h' => 0.1], 'entityType' => 'SIGNATURE', 'confidence' => 0.93]],
				'detector' => ['name' => 'anonymiq', 'version' => '0.4.1'],
			]
		);
		$this->entities->method('findOneInOrganisation')->willReturn(null);
		$this->entities->expects($this->once())->method('insert')->willReturnCallback(
			static function (GdprEntity $entity): GdprEntity {
				$entity->setId(77);
				return $entity;
			}
		);
		$this->relations->method('findByEntityId')->willReturn([]);
		$stored = null;
		$this->relations->expects($this->once())->method('insert')->willReturnCallback(
			static function (EntityRelation $relation) use (&$stored): EntityRelation {
				$relation->setId(500);
				$stored = $relation;
				return $relation;
			}
		);

		$detection = $this->service()->detectImage($this->file('photo.png', 'image/png', 'PNG'));

		$this->assertSame('ran', $detection->objectDetection());
		$this->assertSame(500, $detection->regions[0]->relationId);
		$this->assertSame(77, $stored->getEntityId());
		$this->assertSame(900, $stored->getChunkId(), 'Tied to the metadata chunk that holds the OCR words.');
		$this->assertSame(42, $stored->getFileId());
		$this->assertNull($stored->getPage());
		$this->assertSame(['x' => 0.6, 'y' => 0.8, 'w' => 0.25, 'h' => 0.1], $stored->getBox());
		$this->assertSame('anonymiq 0.4.1', $stored->getDetectionMethod());
	}//end testADetectorRegionIsStoredWithPageBoxAndSource()

	public function testADetectorRegionAlreadyStoredForTheFileIsNotStoredTwice(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->method('detect')->willReturn(
			['regions' => [['box' => ['x' => 0, 'y' => 0, 'w' => 0.1, 'h' => 0.1], 'entityType' => 'FACE', 'confidence' => 0.5]], 'detector' => ['name' => 'anonymiq', 'version' => '1']]
		);
		$entity = new GdprEntity();
		$entity->setId(77);
		$this->entities->method('findOneInOrganisation')->with('FACE region p1 0.0000,0.0000,0.1000,0.1000', 'FACE', null)->willReturn($entity);
		$other = new EntityRelation();
		$other->setId(1);
		$other->setFileId(41);
		$mine = new EntityRelation();
		$mine->setId(2);
		$mine->setFileId(42);
		$this->relations->method('findByEntityId')->with(77)->willReturn([$other, $mine]);
		$this->relations->expects($this->never())->method('insert');

		$detection = $this->service()->detectImage($this->file('photo.png', 'image/png'));

		$this->assertSame(2, $detection->regions[0]->relationId);
	}//end testADetectorRegionAlreadyStoredForTheFileIsNotStoredTwice()

	public function testADetectorRegionEntityCarriesTheOrganisationOfTheFile(): void {
		$this->ocrWords(self::janJansen(), 'org-zuiddrecht');
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->method('detect')->willReturn(
			['regions' => [['box' => ['x' => 0, 'y' => 0, 'w' => 0.1, 'h' => 0.1], 'entityType' => 'FACE', 'confidence' => 0.5]], 'detector' => ['name' => 'anonymiq', 'version' => '1']]
		);
		$this->entities->expects($this->once())->method('findOneInOrganisation')
			->with('FACE region p1 0.0000,0.0000,0.1000,0.1000', 'FACE', 'org-zuiddrecht')->willReturn(null);
		$inserted = null;
		$this->entities->expects($this->once())->method('insert')->willReturnCallback(
			static function (GdprEntity $entity) use (&$inserted): GdprEntity {
				$entity->setId(78);
				$inserted = $entity;
				return $entity;
			}
		);
		$this->relations->method('findByEntityId')->willReturn([]);
		$this->relations->method('insert')->willReturnCallback(
			static function (EntityRelation $relation): EntityRelation {
				$relation->setId(501);
				return $relation;
			}
		);

		$this->service()->detectImage($this->file('photo.png', 'image/png', 'PNG'));

		$this->assertSame('org-zuiddrecht', $inserted?->getOrganisation());
	}//end testADetectorRegionEntityCarriesTheOrganisationOfTheFile()

	public function testAFailingDetectorIsRecordedAsFailedWithTheReason(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->method('detect')->willThrowException(new RuntimeException('anonymiq answered HTTP 500.'));

		$detection = $this->service()->detectImage($this->file('photo.png', 'image/png'));

		$this->assertSame(['anonymiq' => ['status' => 'failed', 'reason' => 'anonymiq answered HTTP 500.']], $detection->detectors);
		$this->assertSame('not-run', $detection->objectDetection());
	}//end testAFailingDetectorIsRecordedAsFailedWithTheReason()

	public function testAnInstalledDetectorIsNotHandedAPdfItCannotLookAt(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->expects($this->never())->method('detect');

		$detection = $this->service()->detectImage($this->file('scan.pdf', 'application/pdf'));

		$this->assertSame('failed', $detection->detectors['anonymiq']['status']);
		$this->assertSame('page images of application/pdf files are not handed to detectors yet', $detection->detectors['anonymiq']['reason']);
	}//end testAnInstalledDetectorIsNotHandedAPdfItCannotLookAt()

	/**
	 * The service with a PDF page image reader.
	 *
	 * @return ImageRedactionService
	 */
	private function pdfService(): ImageRedactionService {
		return new ImageRedactionService(
			records: new ImageRedactionRecords(
				chunks: $this->chunks,
				relations: $this->relations,
				entities: $this->entities,
				bookkeeping: new ImageRedactionBookkeeping(runs: $this->runs)
			),
			tools: new ImageRedactionTools(
				detectors: new ImageRegionDetectorRegistry($this->anonymiq),
				burner: new ImageBurner(),
				pdfImages: new PdfImageBurner(new ImageBurner())
			)
		);
	}//end pdfService()

	/**
	 * A born-digital PDF: text chunks, no OCR metadata chunk.
	 *
	 * @return void
	 */
	private function textChunksOnly(): void {
		$content = new Chunk();
		$content->setId(901);
		$content->setChunkIndex(0);
		$this->chunks->method('findBySource')->with('file', 42)->willReturn([$content]);
	}//end textChunksOnly()

	public function testABornDigitalPdfHandsItsPageImageToTheDetectorAndStoresTheRegionOnThatPage(): void {
		$this->textChunksOnly();
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->expects($this->once())->method('detect')->with(
			$this->callback(
				static fn (string $png): bool => str_starts_with($png, "\x89PNG")
					&& imagesx(imagecreatefromstring($png)) === PdfImageFixture::SIZE
			),
			1
		)->willReturn(
			[
				'regions' => [
					[
						'page'       => null,
						'box'        => ['x' => 0.5, 'y' => 0.5, 'w' => 0.25, 'h' => 0.25],
						'entityType' => 'SIGNATURE',
						'confidence' => 0.9,
					],
				],
				'detector' => ['name' => 'anonymiq', 'version' => '0.4.1'],
			]
		);
		$this->entities->method('findOneInOrganisation')->willReturn(null);
		$this->entities->method('insert')->willReturnCallback(
			static function (GdprEntity $entity): GdprEntity {
				$entity->setId(77);
				return $entity;
			}
		);
		$this->relations->method('findByEntityId')->willReturn([]);
		$stored = null;
		$this->relations->expects($this->once())->method('insert')->willReturnCallback(
			static function (EntityRelation $relation) use (&$stored): EntityRelation {
				$relation->setId(501);
				$stored = $relation;
				return $relation;
			}
		);

		$pdf = PdfImageFixture::onePage(PdfImageFixture::jpegImage(), 'Born digital');
		$detection = $this->pdfService()->detectImage($this->file('letter.pdf', 'application/pdf', $pdf));

		$this->assertTrue($detection->detected);
		$this->assertSame('ran', $detection->objectDetection());
		$this->assertSame(1, $detection->regions[0]->page);
		$this->assertSame(1, $stored->getPage());
		$this->assertSame(901, $stored->getChunkId(), 'The region is stored on the file\'s first chunk.');
	}//end testABornDigitalPdfHandsItsPageImageToTheDetectorAndStoresTheRegionOnThatPage()

	public function testItSaysWhetherPdfPageImagesReachTheDetectors(): void {
		$this->assertTrue($this->pdfService()->detectsPdfPageImages());
		$this->assertFalse($this->service()->detectsPdfPageImages());
	}//end testItSaysWhetherPdfPageImagesReachTheDetectors()

	public function testABornDigitalPdfWithoutAnImageIsStillNotDetected(): void {
		$this->textChunksOnly();
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->expects($this->never())->method('detect');
		$pdf = PdfImageFixture::pdf(
			[
				'<< /Type /Catalog /Pages 2 0 R >>',
				'<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
				'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Contents 4 0 R >>',
				PdfImageFixture::stream('', 'q Q'),
			]
		);

		$detection = $this->pdfService()->detectImage($this->file('text.pdf', 'application/pdf', $pdf));

		$this->assertFalse($detection->detected);
		$this->assertSame(ImageRedactionService::NO_OCR, $detection->reason);
	}//end testABornDigitalPdfWithoutAnImageIsStillNotDetected()

	public function testAPdfWithoutAnyChunkIsNotDetected(): void {
		$this->chunks->method('findBySource')->willReturn([]);
		$this->anonymiq->expects($this->never())->method('detect');

		$pdf = PdfImageFixture::onePage(PdfImageFixture::jpegImage());
		$detection = $this->pdfService()->detectImage($this->file('letter.pdf', 'application/pdf', $pdf));

		$this->assertFalse($detection->detected);
	}//end testAPdfWithoutAnyChunkIsNotDetected()

	public function testAScannedPdfWithOcrWordsAlsoHandsItsPageImage(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->expects($this->once())->method('detect')->with($this->anything(), 1)->willReturn(
			['regions' => [], 'detector' => ['name' => 'anonymiq', 'version' => '0.4.1']]
		);

		$pdf = PdfImageFixture::onePage(PdfImageFixture::jpegImage());
		$detection = $this->pdfService()->detectImage($this->file('scan.pdf', 'application/pdf', $pdf));

		$this->assertSame(['anonymiq' => ['status' => 'ran', 'reason' => null]], $detection->detectors);
	}//end testAScannedPdfWithOcrWordsAlsoHandsItsPageImage()

	public function testARunRecordsOnlyTheClassesTheDetectorChecked(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->expects($this->exactly(2))->method('detect')->willReturnOnConsecutiveCalls(
			['regions' => [], 'detector' => ['name' => 'anonymiq', 'version' => '0.4.1', 'classes' => ['FACE', 'SIGNATURE']]],
			['regions' => [], 'detector' => ['name' => 'anonymiq', 'version' => '0.4.1', 'classes' => ['SIGNATURE']]]
		);

		$page = static fn (int $image): string => '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 100 100] /Resources << /XObject << /Im1 '.$image.' 0 R >> >> /Contents 5 0 R >>';
		$pdf = PdfImageFixture::pdf(
			[
				'<< /Type /Catalog /Pages 2 0 R >>',
				'<< /Type /Pages /Kids [3 0 R 4 0 R] /Count 2 >>',
				$page(6),
				$page(7),
				PdfImageFixture::stream('/Filter /FlateDecode', (string)gzcompress('q 100 0 0 100 0 0 cm /Im1 Do Q')),
				PdfImageFixture::jpegImage(),
				PdfImageFixture::jpegImage(),
			]
		);
		$detection = $this->pdfService()->detectImage($this->file('scan.pdf', 'application/pdf', $pdf));

		$this->assertSame(['anonymiq' => ['status' => 'ran', 'reason' => null, 'classes' => ['SIGNATURE']]], $detection->detectors);
		$this->assertSame(['SIGNATURE'], $detection->checkedClasses());
		$this->assertSame(['SIGNATURE'], $detection->toArray()['checkedClasses']);
	}//end testARunRecordsOnlyTheClassesTheDetectorChecked()

	public function testADetectorThatDoesNotNameItsClassesLeavesThemUnknown(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->method('detect')->willReturn(['regions' => [], 'detector' => ['name' => 'anonymiq', 'version' => '0.4.1']]);

		$pdf = PdfImageFixture::onePage(PdfImageFixture::jpegImage());
		$detection = $this->pdfService()->detectImage($this->file('scan.pdf', 'application/pdf', $pdf));

		$this->assertNull($detection->checkedClasses());
	}//end testADetectorThatDoesNotNameItsClassesLeavesThemUnknown()

	public function testARegionIsUniformFillAfterBurning(): void {
		$region = new ImageRegion(page: null, box: ['x' => 0.25, 'y' => 0.25, 'w' => 0.5, 'h' => 0.25], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));

		$this->service()->redactImage($this->file('form.png', 'image/png', self::gradient(100, 80, 'png')), [$region]);

		$out = $this->written['form_anonymized.png'];
		$this->assertSame([0], self::colours($out, 25, 20, 74, 39), 'Every pixel of the region is the fill.');
		$this->assertNotContains(0, self::colours($out, 0, 0, 24, 19), 'Outside the region nothing is filled.');
		$this->assertNotContains(0, self::colours($out, 75, 40, 99, 79));
	}//end testARegionIsUniformFillAfterBurning()

	public function testAJpegRegionReadsBackAsOneColour(): void {
		$region = new ImageRegion(page: 1, box: ['x' => 0.3, 'y' => 0.3, 'w' => 0.2, 'h' => 0.2], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));

		$this->service()->redactImage($this->file('photo.jpg', 'image/jpeg', self::gradient(160, 160, 'jpeg')), [$region]);

		$this->assertCount(1, self::colours($this->written['photo_anonymized.jpg'], 48, 48, 79, 79));
	}//end testAJpegRegionReadsBackAsOneColour()

	public function testExifAndXmpAreGone(): void {
		$jpeg = self::gradient(64, 64, 'jpeg');
		$exif = "Exif\0\0" . 'GPS 52.09 5.12 Canon';
		$xmp = "http://ns.adobe.com/xap/1.0/\0" . '<x:xmpmeta>Jan Jansen</x:xmpmeta>';
		$segment = static fn (string $marker, string $data): string => $marker . pack('n', (strlen($data) + 2)) . $data;
		$withMetadata = substr($jpeg, 0, 2) . $segment("\xFF\xE1", $exif) . $segment("\xFF\xE1", $xmp) . substr($jpeg, 2);
		$this->assertNotFalse(imagecreatefromstring($withMetadata), 'The fixture is a valid JPEG.');

		$this->service()->redactImage($this->file('photo.jpeg', 'image/jpeg', $withMetadata), []);

		$out = $this->written['photo_anonymized.jpeg'];
		$this->assertStringNotContainsString('Exif', $out);
		$this->assertStringNotContainsString('ns.adobe.com/xap', $out);
		$this->assertStringNotContainsString('Jan Jansen', $out);
	}//end testExifAndXmpAreGone()

	public function testAnUnburnableRegionLeavesNoOutput(): void {
		$region = new ImageRegion(page: null, box: ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));

		try {
			$this->service()->redactImage($this->file('broken.png', 'image/png', "\x89PNG corrupt"), [$region]);
			$this->fail('A corrupt image must be refused.');
		} catch (ImageRegionNotBurnableException $e) {
			$this->assertStringStartsWith('broken.png could not be redacted', $e->getMessage());
		}

		$this->assertSame([], $this->written, 'No _anonymized sibling is left behind.');
	}//end testAnUnburnableRegionLeavesNoOutput()

	public function testATiffScanIsBurnedAndItsMetadataIsGone(): void {
		$scan = (string)file_get_contents(__DIR__ . '/../../../fixtures/tiff/rgb-lzw-xmp.tif');
		$this->assertStringContainsString('Jan Jansen', $scan, 'The fixture names a person in its metadata.');
		$region = new ImageRegion(page: null, box: ['x' => 0.25, 'y' => 0.2, 'w' => 0.5, 'h' => 0.5], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));

		$this->service()->redactImage($this->file('scan.tif', 'image/tiff', $scan), [$region]);

		$out = $this->written['scan_anonymized.tif'];
		$this->assertStringNotContainsString('Jan Jansen', $out);
		$this->assertStringNotContainsString('xmpmeta', $out);
		$page = (new TiffCodec())->decode($out, 'scan_anonymized.tif')[0];
		$filled = '';
		for ($y = 6; $y <= 20; $y++) {
			$filled .= substr($page['pixels'], ((($y * 40) + 10) * 3), (20 * 3));
		}

		$this->assertSame(str_repeat("\x00", strlen($filled)), $filled, 'Every pixel of the region is the fill.');
		$this->assertSame('3c3cc8', bin2hex(substr($page['pixels'], 0, 3)), 'Outside the region nothing is filled.');
	}//end testATiffScanIsBurnedAndItsMetadataIsGone()

	public function testARegionOnAPageAStandaloneImageDoesNotHaveIsRefused(): void {
		$region = new ImageRegion(page: 3, box: ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1], entityType: 'FACE', finding: new RegionFinding(confidence: 0.9, source: 'anonymiq 1'));

		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('region FACE on page 3');

		$this->service()->redactImage($this->file('a.png', 'image/png', self::gradient(10, 10, 'png')), [$region]);
	}//end testARegionOnAPageAStandaloneImageDoesNotHaveIsRefused()

	/**
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function unsupported(): array {
		return [
			'HEIC' => ['photo.heic', 'image/heic'],
			'plain text' => ['notes.txt', 'text/plain'],
		];
	}//end unsupported()

	#[DataProvider('unsupported')]
	public function testATypeThatCannotBeBurnedYetIsRefusedWithoutOutput(string $name, string $mimeType): void {
		try {
			$this->service()->redactImage($this->file($name, $mimeType), []);
			$this->fail('An unsupported type must be refused.');
		} catch (ImageRegionNotBurnableException $e) {
			$this->assertStringContainsString($mimeType, $e->getMessage());
		}

		$this->assertSame([], $this->written);
	}//end testATypeThatCannotBeBurnedYetIsRefusedWithoutOutput()

	public function testAnImageOnlyPdfPageIsBurnedNotOverlaid(): void {
		$scan = PdfImageFixture::onePage(PdfImageFixture::jpegImage());
		$region = new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.25, 'h' => 0.25], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));

		$this->service()->redactImage($this->file('scan.pdf', 'application/pdf', $scan), [$region]);

		$out = $this->written['scan_anonymized.pdf'];
		$this->assertStringNotContainsString(PdfImageFixture::jpeg(), $out, 'The original image stream is absent from the output.');
		$this->assertStringNotContainsString('/Annot', $out, 'No annotation is drawn over the page.');
		$samples = (string)PdfImageFixture::pageImages($out)['Im1']->get_stream(false);
		$this->assertSame(["\0\0\0"], PdfImageFixture::pixels($samples, 3, [0, 0, 15, 15]), 'The region is burned into the page image.');
	}//end testAnImageOnlyPdfPageIsBurnedNotOverlaid()

	public function testAPdfRegionThatCannotBeBurnedLeavesNoOutput(): void {
		$region = new ImageRegion(page: 3, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.25, 'h' => 0.25], entityType: 'PERSON', finding: new RegionFinding(confidence: 0.9, source: 'ocr-text'));

		try {
			$this->service()->redactImage($this->file('scan.pdf', 'application/pdf', PdfImageFixture::onePage(PdfImageFixture::jpegImage())), [$region]);
			$this->fail('A region on a page the PDF does not have must be refused.');
		} catch (ImageRegionNotBurnableException $e) {
			$this->assertStringContainsString('scan.pdf', $e->getMessage());
		}

		$this->assertSame([], $this->written);
	}//end testAPdfRegionThatCannotBeBurnedLeavesNoOutput()

	public function testTheEmbeddedImageTypesAreOfficeAndPdf(): void {
		$service = $this->service();

		$this->assertTrue($service->burnsEmbeddedImages('application/pdf'));
		$this->assertTrue($service->burnsEmbeddedImages('application/vnd.oasis.opendocument.text'));
		$this->assertFalse($service->burnsEmbeddedImages('image/png'));
	}//end testTheEmbeddedImageTypesAreOfficeAndPdf()

	public function testEmbeddedImagesOfATypeWithoutThemAreRefused(): void {
		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('text/plain files hold no images this seam burns');

		$this->service()->burnEmbeddedImages('bytes', 'text/plain', [], 'notes.txt');
	}//end testEmbeddedImagesOfATypeWithoutThemAreRefused()

	public function testAnImageInsideADocxIsBurned(): void {
		$first = self::gradient(40, 40, 'png');
		$second = self::gradient(80, 80, 'png');
		$document = '<w:document>Jan Jansen</w:document>';
		$docx = self::archive(['word/document.xml' => $document, 'word/media/image1.png' => $first, 'word/media/image2.png' => $second]);
		$region = new ImageRegion(page: 2, box: ['x' => 0.25, 'y' => 0.25, 'w' => 0.5, 'h' => 0.5], entityType: 'SIGNATURE', finding: new RegionFinding(confidence: 0.9, source: 'anonymiq 1'));

		$this->service()->redactImage(
			$this->file('letter.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $docx),
			[$region]
		);

		$parts = self::parts($this->written['letter_anonymized.docx']);
		$this->assertSame([0], self::colours($parts['word/media/image2.png'], 20, 20, 59, 59), 'The addressed image is filled in its pixels.');
		$this->assertNotContains(0, self::colours($parts['word/media/image2.png'], 0, 0, 19, 19));
		$this->assertSame($first, $parts['word/media/image1.png'], 'Another image is left as it was.');
		$this->assertSame($document, $parts['word/document.xml'], 'The text part is not touched by the image seam.');
	}//end testAnImageInsideADocxIsBurned()

	public function testATiffInsideADocxIsBurned(): void {
		$tiff = (string)file_get_contents(__DIR__ . '/../../../fixtures/tiff/grey-lzw.tif');
		$docx = self::archive(['word/document.xml' => '<w:document/>', 'word/media/image1.tif' => $tiff]);
		$region = new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.5, 'h' => 0.1], entityType: 'SIGNATURE', finding: new RegionFinding(confidence: 0.9, source: 'anonymiq 1'));

		$this->service()->redactImage(
			$this->file('scan.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $docx),
			[$region]
		);

		$page = (new TiffCodec())->decode(self::parts($this->written['scan_anonymized.docx'])['word/media/image1.tif'], 'image1.tif')[0];
		$this->assertSame(str_repeat("\x00", 20) . str_repeat("\x46", 20), substr($page['pixels'], 0, 40), 'Half the first row is filled, the rest kept.');
	}//end testATiffInsideADocxIsBurned()

	public function testAnImageInsideAnOdtIsBurned(): void {
		$odt = self::archive(
			[
				'mimetype' => 'application/vnd.oasis.opendocument.text',
				'content.xml' => '<office/>',
				'Pictures/photo.jpg' => self::gradient(64, 64, 'jpeg'),
			]
		);
		$region = new ImageRegion(page: 1, box: ['x' => 0.0, 'y' => 0.0, 'w' => 0.5, 'h' => 0.5], entityType: 'FACE', finding: new RegionFinding(confidence: 0.9, source: 'anonymiq 1'));

		$this->service()->redactImage($this->file('note.odt', 'application/vnd.oasis.opendocument.text', $odt), [$region]);

		$parts = self::parts($this->written['note_anonymized.odt']);
		$this->assertCount(1, self::colours($parts['Pictures/photo.jpg'], 0, 0, 31, 31));
		$this->assertSame('application/vnd.oasis.opendocument.text', $parts['mimetype']);
	}//end testAnImageInsideAnOdtIsBurned()

	public function testARegionAddressingNoImageOfTheDocumentLeavesNoOutput(): void {
		$docx = self::archive(['word/document.xml' => '<w:document/>', 'word/media/image1.png' => self::gradient(10, 10, 'png')]);
		$region = new ImageRegion(page: 2, box: ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1], entityType: 'FACE', finding: new RegionFinding(confidence: 0.9, source: 'anonymiq 1'));

		try {
			$this->service()->redactImage($this->file('a.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $docx), [$region]);
			$this->fail('A region beyond the last image must be refused.');
		} catch (ImageRegionNotBurnableException $e) {
			$this->assertStringContainsString('the document has 1 images', $e->getMessage());
		}

		$this->assertSame([], $this->written);
	}//end testARegionAddressingNoImageOfTheDocumentLeavesNoOutput()

	public function testAMediaFormatThatCannotBeBurnedLeavesNoOutput(): void {
		$docx = self::archive(['word/document.xml' => '<w:document/>', 'word/media/image1.emf' => 'EMF bytes']);
		$region = new ImageRegion(page: 1, box: ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1], entityType: 'FACE', finding: new RegionFinding(confidence: 0.9, source: 'anonymiq 1'));

		try {
			$this->service()->redactImage($this->file('a.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', $docx), [$region]);
			$this->fail('An EMF image must be refused.');
		} catch (ImageRegionNotBurnableException $e) {
			$this->assertStringContainsString('word/media/image1.emf is in a format that cannot be burned', $e->getMessage());
		}

		$this->assertSame([], $this->written);
	}//end testAMediaFormatThatCannotBeBurnedLeavesNoOutput()

	public function testACorruptDocumentLeavesNoOutput(): void {
		$this->expectException(ImageRegionNotBurnableException::class);
		$this->expectExceptionMessage('not a readable archive');

		$this->service()->redactImage($this->file('a.odt', 'application/vnd.oasis.opendocument.text', 'not a zip'), []);
	}//end testACorruptDocumentLeavesNoOutput()

	public function testTheMediaPartsAreListedInArchiveOrder(): void {
		$docx = self::archive(['word/document.xml' => 'x', 'word/media/b.png' => 'b', 'word/media/a.png' => 'a', 'word/styles.xml' => 'y']);

		$burner = new OfficeMediaBurner(new ImageBurner());
		$parts = $burner->mediaParts(new OfficeDocument($docx, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'), 'a.docx');

		$this->assertSame(['word/media/b.png', 'word/media/a.png'], $parts);
	}//end testTheMediaPartsAreListedInArchiveOrder()

	public function testAnExistingSiblingIsOverwritten(): void {
		$sibling = $this->createMock(File::class);
		$sibling->expects($this->once())->method('putContent')->with($this->callback(static fn (string $bytes): bool => imagecreatefromstring($bytes) !== false));
		$file = $this->file('a.png', 'image/png', self::gradient(10, 10, 'png'), true);
		$file->getParent()->method('get')->with('a_anonymized.png')->willReturn($sibling);

		$this->assertSame($sibling, $this->service()->redactImage($file, []));
		$this->assertSame([], $this->written);
	}//end testAnExistingSiblingIsOverwritten()

	public function testDecidedRegionsLeaveOutSkippedAndTextOnlyRelations(): void {
		$boxed = new EntityRelation();
		$boxed->setId(1);
		$boxed->setEntityId(10);
		$boxed->setPage(2);
		$boxed->setBox(['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2]);
		$boxed->setConfidence(0.7);
		$boxed->setDetectionMethod('ocr-text');
		$skipped = new EntityRelation();
		$skipped->setId(2);
		$skipped->setBox(['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2]);
		$skipped->setSkipAnonymization(true);
		$textOnly = new EntityRelation();
		$textOnly->setId(3);
		$this->relations->method('findByFileId')->with(42)->willReturn([$boxed, $skipped, $textOnly]);
		$entity = new GdprEntity();
		$entity->setType('PERSON');
		$this->entities->method('find')->with(10)->willReturn($entity);

		$regions = $this->service()->decidedRegions($this->file('a.png', 'image/png'));

		$this->assertCount(1, $regions);
		$this->assertSame(
			['page' => 2, 'box' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2], 'entityType' => 'PERSON', 'confidence' => 0.7, 'source' => 'ocr-text', 'relationId' => 1],
			$regions[0]->toArray()
		);
	}//end testDecidedRegionsLeaveOutSkippedAndTextOnlyRelations()

	public function testARelationWhoseEntityCannotBeReadIsDecidedWithoutAType(): void {
		$boxed = new EntityRelation();
		$boxed->setId(4);
		$boxed->setEntityId(11);
		$boxed->setPage(1);
		$boxed->setBox(['x' => 0.1, 'y' => 0.1, 'w' => 0.2, 'h' => 0.2]);
		$this->relations->method('findByFileId')->willReturn([$boxed]);
		$this->entities->expects($this->once())->method('find')->with(11)->willThrowException(new RuntimeException('gone'));

		$regions = $this->service()->decidedRegions($this->file('a.png', 'image/png'));

		$this->assertCount(1, $regions);
		$this->assertSame('', $regions[0]->toArray()['entityType']);
	}//end testARelationWhoseEntityCannotBeReadIsDecidedWithoutAType()

	public function testWithoutARunLogTheDetectionIsAnsweredUnrecorded(): void {
		$this->ocrWords(null);
		$this->runs->expects($this->never())->method('insert');
		$service = new ImageRedactionService(
			records: new ImageRedactionRecords(
				chunks: $this->chunks,
				relations: $this->relations,
				entities: $this->entities
			),
			tools: new ImageRedactionTools(
				detectors: new ImageRegionDetectorRegistry($this->anonymiq),
				burner: new ImageBurner()
			)
		);

		$detection = $service->detectImage($this->file('photo.png', 'image/png'));

		$this->assertFalse($detection->detected);
		$this->assertSame(ImageRedactionService::NO_OCR, $detection->reason);
	}//end testWithoutARunLogTheDetectionIsAnsweredUnrecorded()

	public function testAPdfWhosePageImagesCannotBeReadFailsTheDetectorWithTheReason(): void {
		$this->ocrWords(self::janJansen());
		$this->relations->method('findEntitiesForFile')->willReturn([]);
		$this->anonymiq->method('isInstalled')->willReturn(true);
		$this->anonymiq->expects($this->never())->method('detect');
		$pages = $this->createMock(PdfPageImagesInterface::class);
		$pages->expects($this->once())->method('pageImages')->willThrowException(new RuntimeException('the PDF is corrupt or encrypted.'));
		$service = new ImageRedactionService(
			records: new ImageRedactionRecords(
				chunks: $this->chunks,
				relations: $this->relations,
				entities: $this->entities,
				bookkeeping: new ImageRedactionBookkeeping(runs: $this->runs)
			),
			tools: new ImageRedactionTools(
				detectors: new ImageRegionDetectorRegistry($this->anonymiq),
				burner: new ImageBurner(),
				pdfImages: $pages
			)
		);

		$detection = $service->detectImage($this->file('scan.pdf', 'application/pdf'));

		$this->assertSame('failed', $detection->detectors['anonymiq']['status']);
		$this->assertSame('the PDF is corrupt or encrypted.', $detection->detectors['anonymiq']['reason']);
	}//end testAPdfWhosePageImagesCannotBeReadFailsTheDetectorWithTheReason()

	/**
	 * The seam detects exactly the image types the anonymisation pipeline names, with today's values.
	 *
	 * @return void
	 */
	public function testTheStandaloneTypesAreThePipelineImageTypes(): void {
		$this->assertSame(['image/png', 'image/jpeg', 'image/tiff', 'image/webp'], ImageRedactionService::STANDALONE_TYPES);
		$this->assertSame(PipelineSteps::IMAGE_TYPES, ImageRedactionService::STANDALONE_TYPES);
		$this->assertSame(
			[...PipelineSteps::IMAGE_TYPES, 'application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/vnd.oasis.opendocument.text'],
			(new PipelineSteps())->mimeTypes(PipelineSteps::IMAGE_BURNER)
		);
	}//end testTheStandaloneTypesAreThePipelineImageTypes()
}//end class
