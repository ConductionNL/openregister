<?php

/**
 * Unit tests for StoredRegionReader.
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
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Service\File\ImageRedactionRecords;
use OCA\OpenRegister\Service\File\PdfTextLayerWords;
use OCA\OpenRegister\Service\File\StoredRegionReader;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\File;
use PHPUnit\Framework\TestCase;

final class StoredRegionReaderTest extends TestCase {

	private function chunk(int $id, int $index, string $organisation, mixed $positionReference=null): Chunk {
		$chunk = new Chunk();
		$chunk->setId($id);
		$chunk->setChunkIndex($index);
		$chunk->setOrganisation($organisation);
		$chunk->setPositionReference($positionReference);
		return $chunk;
	}

	private function reader(array $chunks=[], array $relations=[], ?GdprEntityMapperInterface $entities=null, ?PdfTextLayerWords $textLayer=null): StoredRegionReader {
		$chunkReader = $this->createMock(ChunkSourceReaderInterface::class);
		$chunkReader->method('findBySource')->willReturn($chunks);
		$relationMapper = $this->createMock(EntityRelationMapperInterface::class);
		$relationMapper->method('findByFileId')->willReturn($relations);

		return new StoredRegionReader(records: new ImageRedactionRecords(
			chunks: $chunkReader,
			relations: $relationMapper,
			entities: ($entities ?? $this->createMock(GdprEntityMapperInterface::class))
		), textLayer: $textLayer);
	}

	public function testTheMetadataChunkCarriesTheOcrWords(): void {
		$words = [['text' => 'Jan', 'page' => 1, 'box' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1]]];

		$ocr = $this->reader(chunks: [$this->chunk(id: 4, index: 0, organisation: 'o'), $this->chunk(id: 9, index: -1, organisation: 'o', positionReference: ['ocrWords' => $words])])->ocrWordsOf(fileId: 1);

		$this->assertSame(9, $ocr['chunkId']);
		$this->assertSame(9, $ocr['anchorChunkId']);
		$this->assertSame('o', $ocr['organisation']);
		$this->assertCount(1, $ocr['words']);
		$this->assertSame('Jan', $ocr['words'][0]['text']);
	}

	public function testWithoutAMetadataChunkTheFirstChunkIsTheAnchorAndThereAreNoWords(): void {
		$ocr = $this->reader(chunks: [$this->chunk(id: 4, index: 0, organisation: 'o'), $this->chunk(id: 5, index: 1, organisation: 'o')])->ocrWordsOf(fileId: 1);

		$this->assertSame(['chunkId' => null, 'anchorChunkId' => 4, 'organisation' => 'o', 'words' => []], $ocr);
	}

	public function testOnlyRelationsWithABoxThatAreNotSkippedAreDecidedRegions(): void {
		$boxed = new EntityRelation();
		$boxed->setId(1);
		$boxed->setEntityId(7);
		$boxed->setPage(2);
		$boxed->setBox(['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4]);
		$boxed->setConfidence(0.9);
		$boxed->setDetectionMethod('ocr');
		$skipped = new EntityRelation();
		$skipped->setBox(['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4]);
		$skipped->setSkipAnonymization(true);
		$unboxed = new EntityRelation();
		$entity = new GdprEntity();
		$entity->setType('PERSON');
		$entities = $this->createMock(GdprEntityMapperInterface::class);
		$entities->method('find')->with(7)->willReturn($entity);
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(1);

		$regions = $this->reader(relations: [$boxed, $skipped, $unboxed], entities: $entities)->decidedRegions(file: $file);

		$this->assertCount(1, $regions);
		$this->assertSame(2, $regions[0]->page);
		$this->assertSame('PERSON', $regions[0]->entityType);
		$this->assertSame(1, $regions[0]->relationId);
	}

	public function testARegionWhoseEntityIsGoneHasNoType(): void {
		$relation = new EntityRelation();
		$relation->setId(1);
		$relation->setEntityId(7);
		$relation->setBox(['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.4]);
		$entities = $this->createMock(GdprEntityMapperInterface::class);
		$entities->method('find')->willThrowException(new DoesNotExistException('gone'));
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(1);

		$this->assertSame('', $this->reader(relations: [$relation], entities: $entities)->decidedRegions(file: $file)[0]->entityType);
	}

	public function testAScannedPdfWithoutStoredWordsIsLocatedOnItsTextLayer(): void {
		$words = [['text' => 'Jan', 'page' => 1, 'box' => ['x' => 0.1, 'y' => 0.1, 'w' => 0.1, 'h' => 0.1]]];
		$layer = $this->createMock(PdfTextLayerWords::class);
		$layer->expects($this->once())->method('words')->with('pdf-bytes')->willReturn($words);
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(1);
		$file->method('getMimeType')->willReturn('application/pdf');
		$file->method('getContent')->willReturn('pdf-bytes');

		$this->assertSame($words, $this->reader(textLayer: $layer)->locatingWords(file: $file));
	}

	public function testAnImageWithoutStoredWordsHasNoWordsToLocateBy(): void {
		$layer = $this->createMock(PdfTextLayerWords::class);
		$layer->expects($this->never())->method('words');
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(1);
		$file->method('getMimeType')->willReturn('image/png');

		$this->assertSame([], $this->reader(textLayer: $layer)->locatingWords(file: $file));
	}
}
