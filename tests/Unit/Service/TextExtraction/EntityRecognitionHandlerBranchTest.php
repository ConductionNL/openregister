<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\TextExtraction;

use OCA\OpenRegister\Files\Service\TextExtraction\EntityExtractionRequest;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendService;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use OCA\OpenRegister\Service\SettingsService;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler;
use OCA\OpenRegister\Service\TextExtraction\EntityRecognitionBackends;
use OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionStores;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Branch coverage tests for EntityRecognitionHandler — targets remaining
 * uncovered branches in detection methods, category mapping, entity storage.
 */
class EntityRecognitionHandlerBranchTest extends TestCase {
	private EntityRecognitionHandler $handler;
	private ChunkMapper&MockObject $chunkMapper;
	private GdprEntityMapper&MockObject $entityMapper;
	private EntityRelationMapper&MockObject $entityRelationMapper;
	private IDBConnection&MockObject $db;
	private LoggerInterface&MockObject $logger;
	private SettingsService&MockObject $settingsService;
	private AnonymisationBackendService&MockObject $anonymisationBackendService;

	protected function setUp(): void {
		parent::setUp();

		$this->chunkMapper = $this->createMock(ChunkMapper::class);
		$this->entityMapper = $this->createMock(GdprEntityMapper::class);
		$this->entityRelationMapper = $this->createMock(EntityRelationMapper::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->settingsService = $this->createMock(SettingsService::class);
		$this->anonymisationBackendService = $this->createMock(AnonymisationBackendService::class);

		$this->handler = new EntityRecognitionHandler(
			stores: new EntityRecognitionStores(
				chunkMapper: $this->chunkMapper,
				entityMapper: $this->entityMapper,
				entityRelationMapper: $this->entityRelationMapper,
				db: $this->db
			),
			backends: new EntityRecognitionBackends(
				settingsService: $this->settingsService,
				anonymiser: $this->anonymisationBackendService
			),
			logger: $this->logger
		);
	}

	/**
	 * Create Chunk mock with addMethods for magic getters.
	 */
	private function createChunkMock(
		int $id,
		string $sourceType,
		int $sourceId,
		string $textContent,
		int $chunkIndex = 0,
	): Chunk {
		$chunk = new Chunk();
		$chunk->setId($id);
		$chunk->setSourceType($sourceType);
		$chunk->setSourceId($sourceId);
		$chunk->setTextContent($textContent);
		$chunk->setChunkIndex($chunkIndex);
		return $chunk;
	}

	/**
	 * Create Chunk mock where getTextContent throws.
	 */
	private function createChunkMockThrowsOnText(int $id): Chunk {
		$chunk = new class extends Chunk {
			/**
			 * Fails the way this test needs.
			 *
			 * @return string
			 */
			public function getTextContent(): string {
				throw new \Exception('Chunk error');
			}
		};
		$chunk->setId($id);
		$chunk->setSourceType('file');
		$chunk->setSourceId(1);
		$chunk->setChunkIndex(0);
		return $chunk;
	}

	/**
	 * Create a real GdprEntity with id set (avoids mock issues with Entity::getId).
	 */
	private function createGdprEntity(int $id): GdprEntity {
		$entity = new GdprEntity();
		$entity->setId($id);
		return $entity;
	}

	public function testExtractFromChunkWithEmptyText(): void {
		$chunk = $this->createChunkMock(1, 'file', 42, '');
		$result = $this->handler->extractFromChunk($chunk);
		$this->assertSame(0, $result['entities_found']);
		$this->assertSame(0, $result['relations_created']);
		$this->assertSame([], $result['entities']);
	}

	public function testExtractFromChunkWithWhitespace(): void {
		$chunk = $this->createChunkMock(1, 'file', 42, '   ');
		$result = $this->handler->extractFromChunk($chunk);
		$this->assertSame(0, $result['entities_found']);
	}

	public function testExtractFromChunkLLMFallsBackToRegex(): void {
		$chunk = $this->createChunkMock(1, 'object', 99, 'No entities here at all.');
		$result = $this->handler->extractFromChunk($chunk, ['method' => 'llm']);
		$this->assertSame(0, $result['entities_found']);
	}

	public function testExtractFromChunkHybridMethod(): void {
		$chunk = $this->createChunkMock(1, 'file', 1, 'No PII data here.');
		$result = $this->handler->extractFromChunk($chunk, ['method' => 'hybrid']);
		$this->assertSame(0, $result['entities_found']);
	}

	public function testExtractFromChunkUnknownMethodFallsBackToRegex(): void {
		// The backend resolves an unknown method to the effective one, here regex.
		$this->anonymisationBackendService->method('effectiveMethod')->willReturn('regex');
		// Since resolveMethod() was added, unknown methods fall back to regex
		// (via AnonymisationBackendService::getState()->effectiveMethod or regex
		// as last resort) instead of throwing. "Some text" contains no PII patterns
		// so the result has 0 entities.
		$chunk = $this->createChunkMock(1, 'file', 1, 'Some text');
		$result = $this->handler->extractFromChunk($chunk, ['method' => 'unknown_method']);
		$this->assertSame(0, $result['entities_found']);
	}

	public function testExtractFromChunkUnknownMethodThrows(): void {
		$chunk = $this->createChunkMock(1, 'file', 1, 'Some text');

		// resolveMethod delegates unknown methods to AnonymisationBackendService.
		// Return a BackendState that echoes the unknown method so detectEntities throws.
		$this->anonymisationBackendService->method('effectiveMethod')->willReturn('unknown_method');

		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Unknown detection method');
		$this->handler->extractFromChunk($chunk, ['method' => 'unknown_method']);
	}

	public function testProcessSourceChunksWithNoChunks(): void {
		$this->chunkMapper->method('findBySource')->willReturn([]);
		$result = $this->handler->processSourceChunks('file', 1);
		$this->assertSame(0, $result['chunks_processed']);
	}

	public function testProcessSourceChunksFiltersMetadataChunks(): void {
		$chunk = $this->createChunkMock(1, 'file', 1, 'text', -1);
		$this->chunkMapper->method('findBySource')->willReturn([$chunk]);
		$result = $this->handler->processSourceChunks('file', 1);
		$this->assertSame(0, $result['chunks_processed']);
	}

	public function testProcessSourceChunksReadsAnObjectsChunksByItsUuid(): void {
		$metadata = $this->createChunkMock(1, 'object', 42, 'metadata', -1);
		$content = $this->createChunkMock(2, 'object', 42, 'nothing personal here');
		$this->chunkMapper->expects($this->once())->method('findByObjectUuid')->with('uuid-of-a')->willReturn([$metadata, $content]);
		$this->chunkMapper->expects($this->never())->method('findBySource');

		$result = $this->handler->extractEntities(new EntityExtractionRequest(sourceType: 'object', sourceId: 42, options: ['method' => 'regex'], objectUuid: 'uuid-of-a'));

		$this->assertSame(1, $result['chunks_processed'], 'the object\'s one content chunk, found by its uuid, is processed');
	}

	public function testProcessSourceChunksWithoutAUuidReadsByTheSourceId(): void {
		$this->chunkMapper->expects($this->once())->method('findBySource')->with('file', 7)->willReturn([]);
		$this->chunkMapper->expects($this->never())->method('findByObjectUuid');

		$this->assertSame(0, $this->handler->processSourceChunks('file', 7)['chunks_processed']);
	}

	public function testProcessSourceChunksHandlesChunkException(): void {
		$chunk = $this->createChunkMockThrowsOnText(1);
		$this->chunkMapper->method('findBySource')->willReturn([$chunk]);
		$result = $this->handler->processSourceChunks('file', 1);
		$this->assertSame(0, $result['chunks_processed']);
	}

	public function testHighConfidenceThresholdFiltersLowConfidence(): void {
		$chunk = $this->createChunkMock(1, 'file', 1, 'Call +31612345678 now');
		$result = $this->handler->extractFromChunk($chunk, [
			'method' => 'regex',
			'confidence_threshold' => 0.95,
		]);
		$this->assertSame(0, $result['entities_found']);
	}

	public function testPresidioFallsBackToRegexWhenNotConfigured(): void {
		$this->settingsService->method('getFileSettingsOnly')->willReturn([
			'presidioApiEndpoint' => '',
		]);

		$chunk = $this->createChunkMock(1, 'file', 1, 'No entities here');
		$result = $this->handler->extractFromChunk($chunk, ['method' => 'presidio']);
		$this->assertSame(0, $result['entities_found']);
	}

	public function testOpenAnonymiserFallsBackToRegex(): void {
		$this->settingsService->method('getFileSettingsOnly')->willReturn([
			'openAnonymiserApiEndpoint' => '',
		]);

		$chunk = $this->createChunkMock(1, 'file', 1, 'No entities here');
		$result = $this->handler->extractFromChunk($chunk, ['method' => 'openanonymiser']);
		$this->assertSame(0, $result['entities_found']);
	}

	private function setupDbMock(): void {
		$qb = $this->createMock(\OCP\DB\QueryBuilder\IQueryBuilder::class);
		$expr = $this->createMock(\OCP\DB\QueryBuilder\IExpressionBuilder::class);
		$this->db->method('getQueryBuilder')->willReturn($qb);
		$qb->method('select')->willReturnSelf();
		$qb->method('from')->willReturnSelf();
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('setMaxResults')->willReturnSelf();
		$qb->method('expr')->willReturn($expr);
		$expr->method('eq')->willReturn('1=1');
		$qb->method('createNamedParameter')->willReturn('?');
		$result = $this->createMock(\OCP\DB\IResult::class);
		$result->method('fetch')->willReturn(false);
		$qb->method('executeQuery')->willReturn($result);
	}

	public function testEntityTypeFilterInRegex(): void {
		$this->setupDbMock();

		$newEntity = $this->createGdprEntity(1);
		$this->entityMapper->method('findEntitiesPublic')->willReturn([]);
		$this->entityMapper->method('insert')->willReturn($newEntity);

		$chunk = $this->createChunkMock(1, 'file', 1, 'Email: test@example.com Phone: +31612345678');
		$result = $this->handler->extractFromChunk($chunk, [
			'method' => 'regex',
			'entity_types' => [EntityRecognitionHandler::ENTITY_TYPE_PHONE],
		]);
		$this->assertIsArray($result);
		// Only the requested phone type is extracted; the e-mail address is skipped.
		$this->assertSame(['PHONE'], array_column($result['entities'], 'type'));
	}

	public function testExtractEmailAndCreateEntity(): void {
		$this->setupDbMock();
		$chunk = $this->createChunkMock(1, 'file', 42, 'Contact us at test@example.com for info.');

		$this->entityMapper->method('findEntitiesPublic')->willReturn([]);

		$newEntity = $this->createGdprEntity(1);
		$this->entityMapper->method('insert')->willReturn($newEntity);
		$this->entityRelationMapper->expects($this->once())->method('insert');

		$result = $this->handler->extractFromChunk($chunk, ['method' => 'regex']);
		$this->assertGreaterThan(0, $result['entities_found']);
	}

	public function testExtractIbanViaRegex(): void {
		$this->setupDbMock();
		$chunk = $this->createChunkMock(1, 'object', 1, 'Bank account: NL91ABNA0417164300');

		$this->entityMapper->method('findEntitiesPublic')->willReturn([]);

		$newEntity = $this->createGdprEntity(1);
		$this->entityMapper->method('insert')->willReturn($newEntity);
		$this->entityRelationMapper->method('insert')->willReturn(new EntityRelation());

		$result = $this->handler->extractFromChunk($chunk, ['method' => 'regex']);
		$this->assertGreaterThanOrEqual(1, $result['entities_found']);
	}
}
