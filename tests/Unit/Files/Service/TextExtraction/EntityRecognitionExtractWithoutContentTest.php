<?php

/**
 * EntityRecognitionHandler::extractEntities called directly over a source without content chunks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\TextExtraction;

use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityExtractionRequest;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;
use ReflectionProperty;

/**
 * Only content chunks are read for entities; the metadata chunk (index -1) is not.
 */
final class EntityRecognitionExtractWithoutContentTest extends TestCase {

	public function testASourceWithOnlyItsMetadataChunkYieldsEmptyTotals(): void {
		$metadata = new Chunk();
		$metadata->setChunkIndex(-1);

		$chunks = $this->createMock(ChunkSourceReaderInterface::class);
		$chunks->expects($this->once())->method('findBySource')->with('file', 42)->willReturn([$metadata]);

		$entities = $this->createMock(GdprEntityMapperInterface::class);
		$entities->expects($this->never())->method($this->anything());

		$handler = (new ReflectionClass(EntityRecognitionHandler::class))->newInstanceWithoutConstructor();
		$stores  = new EntityRecognitionStores(
			chunkMapper: $chunks,
			entityMapper: $entities,
			entityRelationMapper: $this->createMock(EntityRelationMapperInterface::class),
			db: $this->createMock(IDBConnection::class)
		);
		(new ReflectionProperty(EntityRecognitionHandler::class, 'stores'))->setValue($handler, $stores);
		(new ReflectionProperty(EntityRecognitionHandler::class, 'logger'))->setValue($handler, new NullLogger());

		$totals = $handler->extractEntities(new EntityExtractionRequest(sourceType: 'file', sourceId: 42));

		$this->assertSame(['chunks_processed' => 0, 'entities_found' => 0, 'relations_created' => 0], $totals);
	}//end testASourceWithOnlyItsMetadataChunkYieldsEmptyTotals()
}//end class
