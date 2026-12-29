<?php

/**
 * The chunk source_uuid migration keys existing object chunks by their object's uuid.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Integration;

use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Migration\Version1Date20261227100000;
use OCP\BackgroundJob\IJobList;
use OCP\DB\ISchemaWrapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Runs the migration's data step on chunk rows written the old way (no source_uuid) in a real database.
 *
 * Object A's chunks get A's uuid from its metadata chunk. Object B has no metadata chunk, so nothing names its
 * uuid: its chunks are dropped and B is queued for extraction again. A file chunk under A's id is not touched.
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
 */
class ObjectChunkUuidMigrationTest extends TestCase {

	private const TABLE = 'openregister_chunks';

	/**
	 * Object A's numeric id in this run.
	 *
	 * @var int
	 */
	private int $idA = 0;

	/**
	 * Object B's numeric id in this run.
	 *
	 * @var int
	 */
	private int $idB = 0;

	/**
	 * Object A's uuid in this run.
	 *
	 * @var string
	 */
	private string $uuidA = '';

	/**
	 * Write the old-style rows: A with a metadata chunk naming its uuid, B without one, and a file chunk under A's id.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		if (\OC::$server === null || class_exists(Version1Date20261227100000::class) === false) {
			$this->markTestSkipped('needs an installed Nextcloud with OpenRegister');
		}

		$this->idA = random_int(900000000, 949999999);
		$this->idB = $this->idA + 50000000;
		$this->uuidA = Uuid::v4()->toRfc4122();

		$this->insert(sourceType: 'object', sourceId: $this->idA, chunkIndex: -1, text: (string)json_encode(['file_metadata' => ['uuid' => $this->uuidA]]));
		$this->insert(sourceType: 'object', sourceId: $this->idA, chunkIndex: 0, text: 'words of object a');
		$this->insert(sourceType: 'object', sourceId: $this->idB, chunkIndex: 0, text: 'words of object b');
		$this->insert(sourceType: 'file', sourceId: $this->idA, chunkIndex: 0, text: 'a file under the same id');
	}//end setUp()

	/**
	 * Remove this run's rows and queued job.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ($this->idA !== 0) {
			$db = $this->db();
			$qb = $db->getQueryBuilder();
			$qb->delete(self::TABLE)
				->where($qb->expr()->in('source_id', $qb->createNamedParameter([$this->idA, $this->idB], IQueryBuilder::PARAM_INT_ARRAY)))
				->executeStatement();
			\OC::$server->get(IJobList::class)->remove(ProcessesJobHandlesInterface::OBJECT_TEXT_EXTRACTION, ['object_id' => $this->idB]);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * Existing chunks are keyed the new way, an unnamed object's are re-queued, and a file's stay as they were.
	 *
	 * @return void
	 */
	public function testExistingObjectChunksAreKeyedByUuidAndUnnamedOnesRequeued(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$migration = new Version1Date20261227100000(connection: $this->db(), jobList: \OC::$server->get(IJobList::class));

		$migration->postSchemaChange($this->createMock(IOutput::class), static fn (): ISchemaWrapper => $schema, []);

		$this->assertSame([$this->uuidA, $this->uuidA], $this->uuidsOf(sourceType: 'object', sourceId: $this->idA), 'both of A\'s chunks carry A\'s uuid');
		$this->assertSame([], $this->uuidsOf(sourceType: 'object', sourceId: $this->idB), 'B\'s unnamed chunks are dropped');
		$this->assertTrue(
			\OC::$server->get(IJobList::class)->has(ProcessesJobHandlesInterface::OBJECT_TEXT_EXTRACTION, ['object_id' => $this->idB]),
			'B is queued for extraction again'
		);
		$this->assertSame([null], $this->uuidsOf(sourceType: 'file', sourceId: $this->idA), 'the file chunk under A\'s id is untouched');
	}//end testExistingObjectChunksAreKeyedByUuidAndUnnamedOnesRequeued()

	/**
	 * Two objects that share a numeric id keep their own chunks: replacing A's by uuid leaves B's.
	 *
	 * @return void
	 */
	public function testReplacingOneObjectsChunksLeavesAnotherUnderTheSameId(): void {
		$this->stamp(sourceId: $this->idA, uuid: $this->uuidA);
		$uuidB = Uuid::v4()->toRfc4122();
		$this->insert(sourceType: 'object', sourceId: $this->idA, chunkIndex: 0, text: 'words of object b, another table', uuid: $uuidB);
		$chunks = \OC::$server->get(ChunkMapper::class)->objectChunks();

		$chunks->delete(objectUuid: $this->uuidA);

		$this->assertSame([], $chunks->find(objectUuid: $this->uuidA), 'A\'s chunks are gone');
		$this->assertSame(
			['words of object b, another table'],
			array_map(static fn (Chunk $chunk): string => (string)$chunk->getTextContent(), $chunks->find(objectUuid: $uuidB)),
			'B, under the same numeric id, keeps its chunk'
		);
	}//end testReplacingOneObjectsChunksLeavesAnotherUnderTheSameId()

	/**
	 * Stamp a source's object chunks with a uuid, as the migration does.
	 *
	 * @param int $sourceId The source id.
	 * @param string $uuid The uuid.
	 *
	 * @return void
	 */
	private function stamp(int $sourceId, string $uuid): void {
		$qb = $this->db()->getQueryBuilder();
		$qb->update(self::TABLE)
			->set('source_uuid', $qb->createNamedParameter($uuid))
			->where($qb->expr()->eq('source_type', $qb->createNamedParameter('object')))
			->andWhere($qb->expr()->eq('source_id', $qb->createNamedParameter($sourceId, IQueryBuilder::PARAM_INT)))
			->executeStatement();
	}//end stamp()

	/**
	 * The database connection.
	 *
	 * @return IDBConnection The connection.
	 */
	private function db(): IDBConnection {
		return \OC::$server->get(IDBConnection::class);
	}//end db()

	/**
	 * Write one chunk row; without a uuid, the way extraction did before the uuid key.
	 *
	 * @param string $sourceType The source type.
	 * @param int $sourceId The source id.
	 * @param int $chunkIndex The chunk index; -1 is the metadata chunk.
	 * @param string $text The chunk text.
	 * @param string|null $uuid The source_uuid, none for a row written before the uuid key.
	 *
	 * @return void
	 */
	private function insert(string $sourceType, int $sourceId, int $chunkIndex, string $text, ?string $uuid = null): void {
		$now = new \DateTime();
		$qb = $this->db()->getQueryBuilder();
		$qb->insert(self::TABLE)->values(
			[
				'uuid' => $qb->createNamedParameter(Uuid::v4()->toRfc4122()),
				'source_type' => $qb->createNamedParameter($sourceType),
				'source_id' => $qb->createNamedParameter($sourceId, IQueryBuilder::PARAM_INT),
				'text_content' => $qb->createNamedParameter($text),
				'chunk_index' => $qb->createNamedParameter($chunkIndex, IQueryBuilder::PARAM_INT),
				'source_uuid' => $qb->createNamedParameter($uuid),
				'created_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE),
				'updated_at' => $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE),
			]
		)->executeStatement();
	}//end insert()

	/**
	 * The source_uuid of each chunk of one source, in chunk order.
	 *
	 * @param string $sourceType The source type.
	 * @param int $sourceId The source id.
	 *
	 * @return list<string|null> The uuids.
	 */
	private function uuidsOf(string $sourceType, int $sourceId): array {
		$qb = $this->db()->getQueryBuilder();
		$qb->select('source_uuid')
			->from(self::TABLE)
			->where($qb->expr()->eq('source_type', $qb->createNamedParameter($sourceType)))
			->andWhere($qb->expr()->eq('source_id', $qb->createNamedParameter($sourceId, IQueryBuilder::PARAM_INT)))
			->orderBy('chunk_index', 'ASC');
		$result = $qb->executeQuery();
		$uuids = $result->fetchAll(\PDO::FETCH_COLUMN);
		$result->closeCursor();

		return array_map(static fn (mixed $uuid): ?string => $uuid === null ? null : (string)$uuid, $uuids);
	}//end uuidsOf()
}//end class
