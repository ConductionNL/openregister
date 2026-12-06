<?php

/**
 * Unit tests for `ManualEntityService`.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests\Unit\Service\File
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Db\DetectionMethod;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Service\File\ChunkTextMatcher;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue;
use OCA\OpenRegister\Files\Service\File\ManualEntityRecording;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Service\Anonymisation\PersonCapacity;
use OCP\Files\File as NcFile;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Covers the orchestration paths of the manual-entity write flow.
 *
 * The matcher itself is the real `ChunkTextMatcher` (the algorithm is
 * exercised in its own test); everything DB-bound and FS-bound is mocked.
 */
class ManualEntityServiceTest extends TestCase {

	/**
	 * Catalogue (value, type) lookup-or-insert mapper mock.
	 *
	 * @var GdprEntityMapper&MockObject
	 */
	private GdprEntityMapper&MockObject $gdprMapper;

	/**
	 * EntityRelation persistence mock.
	 *
	 * @var EntityRelationMapper&MockObject
	 */
	private EntityRelationMapper&MockObject $relationMapper;

	/**
	 * Chunk reader mock for the target file.
	 *
	 * @var ChunkMapper&MockObject
	 */
	private ChunkMapper&MockObject $chunkMapper;

	/**
	 * Audit-trail mapper mock (entity_create / entity_relations_batch_create rows).
	 *
	 * @var AuditTrailMapper&MockObject
	 */
	private AuditTrailMapper&MockObject $auditMapper;

	/**
	 * NC root folder mock used by the write-access check.
	 *
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder&MockObject $rootFolder;

	/**
	 * DB connection mock used for explicit transaction control.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * Structured log sink mock.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * SUT under test.
	 *
	 * @var ManualEntityService
	 */
	private ManualEntityService $service;

	/**
	 * Boot the dependency mocks and the SUT for each test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->gdprMapper = $this->createMock(originalClassName: GdprEntityMapper::class);
		$this->relationMapper = $this->createMock(originalClassName: EntityRelationMapper::class);
		$this->chunkMapper = $this->createMock(originalClassName: ChunkMapper::class);
		$this->auditMapper = $this->createMock(originalClassName: AuditTrailMapper::class);
		$this->rootFolder = $this->createMock(originalClassName: IRootFolder::class);
		$this->db = $this->createMock(originalClassName: IDBConnection::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->service = new ManualEntityService(
			catalogue: new ManualEntityCatalogue(
				gdprEntityMapper: $this->gdprMapper,
				entityRelationMapper: $this->relationMapper,
				chunkMapper: $this->chunkMapper,
				matcher: new ChunkTextMatcher()
			),
			recording: new ManualEntityRecording(
				auditTrailMapper: $this->auditMapper,
				rootFolder: $this->rootFolder,
				db: $this->db
			),
			logger: $this->logger
		);

	}//end setUp()

	/**
	 * Wire the user-folder / file lookup mocks so the actor is treated
	 * as having write access to the file.
	 *
	 * @param int $fileId File id to expose to the actor.
	 * @param bool $isUpdateable Whether the resolved node is writable.
	 *
	 * @return IUser&MockObject
	 */
	private function setupWritableFile(int $fileId, bool $isUpdateable = true): IUser&MockObject {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn(value: 'op1');

		$file = $this->createMock(originalClassName: NcFile::class);
		$file->method('isUpdateable')->willReturn(value: $isUpdateable);

		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getById')->with($fileId)->willReturn(value: [$file]);

		$this->rootFolder->method('getUserFolder')
			->with('op1')
			->willReturn(value: $folder);

		return $user;
	}//end setupWritableFile()

	/**
	 * Build a minimal `Chunk` entity with the fields the matcher reads.
	 *
	 * @param int $id Chunk row id.
	 * @param string $text Chunk text.
	 * @param int $start Absolute start offset.
	 * @param int $index Chunk index (for dedup tiebreak).
	 *
	 * @return Chunk
	 */
	private function makeChunk(int $id, string $text, int $start = 0, int $index = 0, ?string $organisation = null): Chunk {
		$c = new Chunk();
		$c->setId($id);
		$c->setOrganisation($organisation);
		$c->setTextContent($text);
		$c->setStartOffset($start);
		$c->setChunkIndex($index);
		return $c;
	}//end makeChunk()

	/**
	 * Happy path: previously-unseen value, single match.
	 *
	 * Asserts:
	 *   - catalogue lookup returns null,
	 *   - new GdprEntity is inserted,
	 *   - one EntityRelation row is batch-inserted with detectionMethod=manual,
	 *   - two audit trails are written (entity_create + relations_batch),
	 *   - transaction is committed.
	 *
	 * @return void
	 */
	public function testHappyPathNewEntity(): void {
		$fileId = 42;
		$actor = $this->setupWritableFile(fileId: $fileId);

		$this->chunkMapper->method('findBySource')
			->with('file', $fileId)
			->willReturn(value: [$this->makeChunk(id: 100, text: 'Aanvraag van Jan Jansen.')]);

		// No existing catalogue row → insert.
		$this->gdprMapper->expects($this->once())
			->method('findOneInOrganisation')
			->with('Jan Jansen', 'PERSON', null)
			->willReturn(value: null);

		$insertedEntity = new GdprEntity();
		$insertedEntity->setId(7);
		$this->gdprMapper->expects($this->once())
			->method('insert')
			->willReturn(value: $insertedEntity);

		// No existing relation at the matched position.
		$this->relationMapper->expects($this->once())
			->method('existsForFileAtPosition')
			->willReturn(value: false);

		$insertedRelation = new EntityRelation();
		$insertedRelation->setId(200);
		$this->relationMapper->expects($this->once())
			->method('insertBatch')
			->willReturnCallback(
				callback: function (array $rows) use ($insertedRelation): array {
					$this->assertCount(expectedCount: 1, haystack: $rows);
					$this->assertSame(expected: DetectionMethod::MANUAL, actual: $rows[0]['detectionMethod']);
					$this->assertSame(expected: 1.0, actual: $rows[0]['confidence']);
					$this->assertFalse(condition: $rows[0]['anonymized']);
					$this->assertSame(expected: 'anonymisable', actual: $rows[0]['role']);
					return [$insertedRelation];
				}
			);

		// Two audit trails written.
		$this->auditMapper->expects($this->exactly(count: 2))
			->method('insert')
			->willReturnArgument(argumentIndex: 0);

		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$result = $this->service->addManualEntity(
			request: (new ManualEntityRequest(fileId: $fileId, value: 'Jan Jansen', type: 'PERSON', actor: $actor))
				->withMatching(wholeWord: true, caseSensitive: true)
		);

		$this->assertTrue(condition: $result->entityWasNew);
		$this->assertCount(expectedCount: 1, haystack: $result->relations);
		$this->assertSame(expected: 1, actual: $result->matchCount);
		$this->assertSame(expected: 0, actual: $result->matchesSkipped);

	}//end testHappyPathNewEntity()

	/**
	 * A person a reviewer marks by hand gets the capacity suggestion detection gives (REQ-DKP-001):
	 * "wethouder" in the same sentence suggests public office from the role words; another type gets none.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-detection-knows-the-person/tasks.md#task-2.3
	 */
	public function testAMarkedPersonGetsACapacitySuggestion(): void {
		$rows = $this->markWithCapacity(type: 'PERSON', value: 'Pieter de Vries', text: 'Getekend, Pieter de Vries, wethouder van Zuiddrecht.');
		$this->assertSame(expected: 'public-office', actual: $rows[0]['capacity']);
		$this->assertSame(expected: 'role-words', actual: $rows[0]['capacitySource']);

		$this->setUp();
		$rows = $this->markWithCapacity(type: 'EMAIL', value: 'p@example.nl', text: 'Mail de wethouder op p@example.nl.');
		$this->assertArrayNotHasKey(key: 'capacity', array: $rows[0]);
	}//end testAMarkedPersonGetsACapacitySuggestion()

	/**
	 * Mark one value with a service that suggests capacities, and return the relation rows it inserted.
	 *
	 * @param string $type  The entity type.
	 * @param string $value The marked value.
	 * @param string $text  The file text.
	 *
	 * @return array<int, array<string, mixed>> The inserted rows.
	 */
	private function markWithCapacity(string $type, string $value, string $text): array {
		$actor = $this->setupWritableFile(fileId: 42);
		$this->chunkMapper->method('findBySource')->willReturn(value: [$this->makeChunk(id: 100, text: $text)]);
		$this->gdprMapper->method('findOneInOrganisation')->willReturn(value: null);
		$this->gdprMapper->method('insert')->willReturnArgument(argumentIndex: 0);
		$this->relationMapper->method('existsForFileAtPosition')->willReturn(value: false);
		$this->auditMapper->method('insert')->willReturnArgument(argumentIndex: 0);

		$seen = [];
		$this->relationMapper->method('insertBatch')->willReturnCallback(
			callback: function (array $rows) use (&$seen): array {
				$seen = $rows;
				return [new EntityRelation()];
			}
		);

		$service = new ManualEntityService(
			catalogue: new ManualEntityCatalogue(
				gdprEntityMapper: $this->gdprMapper,
				entityRelationMapper: $this->relationMapper,
				chunkMapper: $this->chunkMapper,
				matcher: new ChunkTextMatcher()
			),
			recording: new ManualEntityRecording(auditTrailMapper: $this->auditMapper, rootFolder: $this->rootFolder, db: $this->db),
			logger: $this->logger,
			personCapacity: new PersonCapacity()
		);
		$service->addManualEntity(request: new ManualEntityRequest(fileId: 42, value: $value, type: $type, actor: $actor));

		$this->assertCount(expectedCount: 1, haystack: $seen);
		return $seen;
	}//end markWithCapacity()

	/**
	 * A manual entity belongs to the organisation of the file's chunks: it is looked
	 * up there and stamped with it, so another organisation's row is never reused.
	 *
	 * @return void
	 */
	public function testNewEntityCarriesTheOrganisationOfTheFilesChunks(): void {
		$fileId = 42;
		$actor = $this->setupWritableFile(fileId: $fileId);

		$this->chunkMapper->method('findBySource')->willReturn(
			value: [$this->makeChunk(id: 100, text: 'Aanvraag van Jan Jansen.', organisation: 'org-zuiddrecht')]
		);
		$this->gdprMapper->expects($this->once())
			->method('findOneInOrganisation')
			->with('Jan Jansen', 'PERSON', 'org-zuiddrecht')
			->willReturn(value: null);
		$inserted = null;
		$this->gdprMapper->expects($this->once())->method('insert')->willReturnCallback(
			callback: static function (GdprEntity $entity) use (&$inserted): GdprEntity {
				$entity->setId(7);
				$inserted = $entity;
				return $entity;
			}
		);
		$this->relationMapper->method('existsForFileAtPosition')->willReturn(value: false);
		$this->relationMapper->method('insertBatch')->willReturn(value: [new EntityRelation()]);

		$this->service->addManualEntity(
			request: new ManualEntityRequest(fileId: $fileId, value: 'Jan Jansen', type: 'PERSON', actor: $actor)
		);

		$this->assertSame(expected: 'org-zuiddrecht', actual: $inserted?->getOrganisation());
	}//end testNewEntityCarriesTheOrganisationOfTheFilesChunks()

	/**
	 * Reuse path: catalogue entry already exists for (value, type).
	 *
	 * Asserts:
	 *   - no new GdprEntity insert,
	 *   - one EntityRelation insert,
	 *   - only ONE audit trail (the batch row — no entity_create row).
	 *
	 * @return void
	 */
	public function testReuseExistingEntity(): void {
		$fileId = 42;
		$actor = $this->setupWritableFile(fileId: $fileId);

		$this->chunkMapper->method('findBySource')->willReturn(
			value: [$this->makeChunk(id: 100, text: 'Aanvraag van Jan Jansen.')]
		);

		$existing = new GdprEntity();
		$existing->setId(7);
		$this->gdprMapper->expects($this->once())
			->method('findOneInOrganisation')
			->willReturn(value: $existing);

		// Insert must NOT be called when reusing.
		$this->gdprMapper->expects($this->never())->method('insert');

		$this->relationMapper->method('existsForFileAtPosition')->willReturn(value: false);
		$this->relationMapper->method('insertBatch')->willReturn(value: [new EntityRelation()]);

		// Exactly one audit trail row.
		$this->auditMapper->expects($this->once())
			->method('insert')
			->willReturnArgument(argumentIndex: 0);

		$this->db->expects($this->once())->method('commit');

		$result = $this->service->addManualEntity(
			request: (new ManualEntityRequest(fileId: $fileId, value: 'Jan Jansen', type: 'PERSON', actor: $actor))
				->withMatching(wholeWord: true, caseSensitive: true)
		);

		$this->assertFalse(condition: $result->entityWasNew);

	}//end testReuseExistingEntity()

	/**
	 * Idempotent retry: every match position already has a relation
	 * row. matchesSkipped equals matchCount; insertBatch receives zero
	 * rows but still returns an empty list.
	 *
	 * @return void
	 */
	public function testIdempotentRetrySkipsAll(): void {
		$fileId = 42;
		$actor = $this->setupWritableFile(fileId: $fileId);

		$this->chunkMapper->method('findBySource')->willReturn(
			value: [
				$this->makeChunk(id: 100, text: 'Jan, Jan, Jan.'),
			]
		);

		$existing = new GdprEntity();
		$existing->setId(7);
		$this->gdprMapper->method('findOneInOrganisation')->willReturn(value: $existing);

		// All probes return true → every match is a skip.
		$this->relationMapper->expects($this->exactly(count: 3))
			->method('existsForFileAtPosition')
			->willReturn(value: true);

		// InsertBatch still called once with an empty rows array.
		$this->relationMapper->expects($this->once())
			->method('insertBatch')
			->willReturnCallback(
				callback: function (array $rows): array {
					$this->assertSame(expected: [], actual: $rows);
					return [];
				}
			);

		$this->auditMapper->method('insert')->willReturnArgument(argumentIndex: 0);
		$this->db->expects($this->once())->method('commit');

		$result = $this->service->addManualEntity(
			request: (new ManualEntityRequest(fileId: $fileId, value: 'Jan', type: 'PERSON', actor: $actor))
				->withMatching(wholeWord: true, caseSensitive: true)
		);

		$this->assertSame(expected: 3, actual: $result->matchCount);
		$this->assertSame(expected: 3, actual: $result->matchesSkipped);
		$this->assertSame(expected: [], actual: $result->relations);

	}//end testIdempotentRetrySkipsAll()

	/**
	 * Zero-match: the value is not present in any chunk. The contract
	 * still requires the catalogue write + audit row.
	 *
	 * @return void
	 */
	public function testZeroMatchStillRecords(): void {
		$fileId = 42;
		$actor = $this->setupWritableFile(fileId: $fileId);

		$this->chunkMapper->method('findBySource')->willReturn(
			value: [$this->makeChunk(id: 100, text: 'nothing relevant here')]
		);

		$this->gdprMapper->method('findOneInOrganisation')->willReturn(value: null);
		$inserted = new GdprEntity();
		$inserted->setId(9);
		$this->gdprMapper->expects($this->once())
			->method('insert')
			->willReturn(value: $inserted);

		$this->relationMapper->expects($this->never())->method('existsForFileAtPosition');
		$this->relationMapper->expects($this->once())
			->method('insertBatch')
			->willReturnCallback(
				callback: function (array $rows): array {
					$this->assertSame(expected: [], actual: $rows);
					return [];
				}
			);

		$this->auditMapper->expects($this->exactly(count: 2))->method('insert');
		$this->db->expects($this->once())->method('commit');

		$result = $this->service->addManualEntity(
			request: (new ManualEntityRequest(fileId: $fileId, value: 'Jan Jansen', type: 'PERSON', actor: $actor))
				->withMatching(wholeWord: true, caseSensitive: true)
		);

		$this->assertSame(expected: 0, actual: $result->matchCount);

	}//end testZeroMatchStillRecords()

	/**
	 * File has no extracted chunks → 422 / REASON_FILE_NOT_EXTRACTED.
	 * No transaction is opened.
	 *
	 * @return void
	 */
	public function testFileNotExtractedThrows(): void {
		$fileId = 42;
		$actor = $this->setupWritableFile(fileId: $fileId);

		$this->chunkMapper->method('findBySource')->willReturn(value: []);

		$this->db->expects($this->never())->method('beginTransaction');
		$this->gdprMapper->expects($this->never())->method('findOneInOrganisation');

		try {
			$this->service->addManualEntity(
				request: (new ManualEntityRequest(fileId: $fileId, value: 'X', type: 'PERSON', actor: $actor))
					->withMatching(wholeWord: true, caseSensitive: true)
			);
			$this->fail(message: 'Expected ManualEntityException');
		} catch (ManualEntityException $e) {
			$this->assertSame(
				expected: ManualEntityException::REASON_FILE_NOT_EXTRACTED,
				actual: $e->getReason()
			);
		}

	}//end testFileNotExtractedThrows()

	/**
	 * File is read-only for the actor → REASON_FORBIDDEN (controller
	 * maps to HTTP 403). No transaction.
	 *
	 * @return void
	 */
	public function testReadOnlyFileForbidden(): void {
		$fileId = 42;
		$actor = $this->setupWritableFile(fileId: $fileId, isUpdateable: false);

		$this->db->expects($this->never())->method('beginTransaction');

		try {
			$this->service->addManualEntity(
				request: (new ManualEntityRequest(fileId: $fileId, value: 'X', type: 'PERSON', actor: $actor))
					->withMatching(wholeWord: true, caseSensitive: true)
			);
			$this->fail(message: 'Expected ManualEntityException');
		} catch (ManualEntityException $e) {
			$this->assertSame(
				expected: ManualEntityException::REASON_FORBIDDEN,
				actual: $e->getReason()
			);
		}

	}//end testReadOnlyFileForbidden()

	/**
	 * File not visible at all in the actor's user-folder →
	 * REASON_FILE_NOT_EXTRACTED (per the spec, no oracle between
	 * "missing" and "no-access").
	 *
	 * @return void
	 */
	public function testFileMissingForActor(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn(value: 'op1');

		$folder = $this->createMock(originalClassName: Folder::class);
		$folder->method('getById')->willReturn(value: []);

		$this->rootFolder->method('getUserFolder')->willReturn(value: $folder);

		try {
			$this->service->addManualEntity(
				request: (new ManualEntityRequest(fileId: 42, value: 'X', type: 'PERSON', actor: $user))
					->withMatching(wholeWord: true, caseSensitive: true)
			);
			$this->fail(message: 'Expected ManualEntityException');
		} catch (ManualEntityException $e) {
			$this->assertSame(
				expected: ManualEntityException::REASON_FILE_NOT_EXTRACTED,
				actual: $e->getReason()
			);
		}

	}//end testFileMissingForActor()

	/**
	 * Audit-write failure inside the transaction → rollBack + the
	 * underlying error is wrapped as REASON_INTERNAL_ERROR. The
	 * relation insert must already have happened (called once).
	 *
	 * @return void
	 */
	public function testAuditFailureRollsBack(): void {
		$fileId = 42;
		$actor = $this->setupWritableFile(fileId: $fileId);

		$this->chunkMapper->method('findBySource')->willReturn(
			value: [$this->makeChunk(id: 100, text: 'Aanvraag van Jan Jansen.')]
		);

		$existing = new GdprEntity();
		$existing->setId(7);
		$this->gdprMapper->method('findOneInOrganisation')->willReturn(value: $existing);

		$this->relationMapper->method('existsForFileAtPosition')->willReturn(value: false);
		$this->relationMapper->method('insertBatch')->willReturn(value: [new EntityRelation()]);

		$this->auditMapper->method('insert')
			->willThrowException(exception: new RuntimeException(message: 'audit insert failed'));

		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		try {
			$this->service->addManualEntity(
				request: (new ManualEntityRequest(fileId: $fileId, value: 'Jan Jansen', type: 'PERSON', actor: $actor))
					->withMatching(wholeWord: true, caseSensitive: true)
			);
			$this->fail(message: 'Expected ManualEntityException');
		} catch (ManualEntityException $e) {
			$this->assertSame(
				expected: ManualEntityException::REASON_INTERNAL_ERROR,
				actual: $e->getReason()
			);
		}

	}//end testAuditFailureRollsBack()

	/**
	 * Both audit rows carry the exact payloads, the acting UID and one shared timestamp.
	 *
	 * @return void
	 */
	public function testAuditPayloadsArePinned(): void {
		$fileId = 42;
		$actor = $this->setupWritableFile(fileId: $fileId);

		$this->chunkMapper->method('findBySource')->willReturn(
			value: [$this->makeChunk(id: 100, text: 'Jan Jansen en Jan Jansen.')]
		);
		$this->gdprMapper->method('findOneInOrganisation')->willReturn(value: null);
		$inserted = new GdprEntity();
		$inserted->setId(7);
		$inserted->setCategory('personal_data');
		$this->gdprMapper->method('insert')->willReturn(value: $inserted);

		$this->relationMapper->method('existsForFileAtPosition')->willReturnOnConsecutiveCalls(true, false);
		$relation = new EntityRelation();
		$relation->setId(201);
		$this->relationMapper->method('insertBatch')->willReturn(value: [$relation]);

		$rows = [];
		$this->auditMapper->expects($this->exactly(count: 2))
			->method('insert')
			->willReturnCallback(
				callback: function ($row) use (&$rows) {
					$rows[] = $row;
					return $row;
				}
			);

		$result = $this->service->addManualEntity(
			request: (new ManualEntityRequest(fileId: $fileId, value: 'Jan Jansen', type: 'PERSON', actor: $actor))
				->withMatching(wholeWord: true, caseSensitive: true)
		);

		$this->assertSame(expected: 2, actual: $result->matchCount);
		$this->assertSame(expected: 1, actual: $result->matchesSkipped);
		$this->assertSame(expected: 'entity_create', actual: $rows[0]->getAction());
		$this->assertSame(expected: 'entity_relations_batch_create', actual: $rows[1]->getAction());
		foreach ($rows as $row) {
			$this->assertSame(expected: 'op1', actual: $row->getUser());
			$this->assertNull(actual: $row->getUserName());
			$this->assertMatchesRegularExpression(pattern: '/^[0-9a-f-]{36}$/', string: $row->getUuid());
		}

		$this->assertSame(expected: $rows[0]->getCreated(), actual: $rows[1]->getCreated());
		$this->assertNotSame(expected: $rows[0]->getUuid(), actual: $rows[1]->getUuid());
		$this->assertSame(
			expected: [
				'subjectType' => 'openregister_entities',
				'subjectId'   => 7,
				'fields'      => ['value' => 'Jan Jansen', 'type' => 'PERSON', 'category' => 'personal_data'],
			],
			actual: $rows[0]->getChanged()
		);
		$this->assertSame(
			expected: [
				'subjectType' => 'openregister_files',
				'subjectId'   => 42,
				'fields'      => [
					'value'           => 'Jan Jansen',
					'type'            => 'PERSON',
					'fileId'          => 42,
					'detectionMethod' => DetectionMethod::MANUAL,
					'matchCount'      => 2,
					'matchesSkipped'  => 1,
					'relationIds'     => [201],
				],
			],
			actual: $rows[1]->getChanged()
		);

	}//end testAuditPayloadsArePinned()
}//end class
