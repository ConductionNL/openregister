<?php

/**
 * ManualEntityService edges: whose organisation a marked entity joins, a value longer than the chunk overlap,
 * a refusal raised inside the write, and an object-file owner lookup that fails.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Exception\ChunkMatcherException;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Service\File\ChunkTextMatcher;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue;
use OCA\OpenRegister\Files\Service\File\ManualEntityContext;
use OCA\OpenRegister\Files\Service\File\ManualEntityRecording;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCP\Files\File as NcFile;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * The ManualEntityService branches ManualEntityServiceTest leaves unrun.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\ManualEntityService::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ManualEntityException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ChunkTextMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityRecording::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityRequest::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\EntityMention::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ChunkMatchRun::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ChunkSearch::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\EntityPlacement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityResult::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\FileSourceOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\GdprEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ChunkMatcherException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityContext::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\File\ManualEntityService::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ManualEntityException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ChunkTextMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityRecording::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityRequest::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\EntityMention::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ChunkMatchRun::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ChunkSearch::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\EntityPlacement::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityResult::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityCategory::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\EntityRecognitionHandler::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\FileSourceOrder::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\EntityRelation::class)]
#[UsesClass(\OCA\OpenRegister\Db\GdprEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ChunkMatcherException::class)]
class ManualEntityServiceEdgesTest extends TestCase {

	/**
	 * The catalogue mapper double.
	 *
	 * @var GdprEntityMapper&MockObject
	 */
	private GdprEntityMapper $gdprMapper;

	/**
	 * The relation mapper double.
	 *
	 * @var EntityRelationMapper&MockObject
	 */
	private EntityRelationMapper $relationMapper;

	/**
	 * The chunk mapper double.
	 *
	 * @var ChunkMapper&MockObject
	 */
	private ChunkMapper $chunkMapper;

	/**
	 * The database connection double.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection $db;

	/**
	 * The actor's root folder double.
	 *
	 * @var IRootFolder&MockObject
	 */
	private IRootFolder $rootFolder;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->gdprMapper     = $this->createMock(GdprEntityMapper::class);
		$this->relationMapper = $this->createMock(EntityRelationMapper::class);
		$this->chunkMapper    = $this->createMock(ChunkMapper::class);
		$this->db             = $this->createMock(IDBConnection::class);
		$this->rootFolder     = $this->createMock(IRootFolder::class);
	}//end setUp()

	/**
	 * The service under test.
	 *
	 * @param EntityOrganisationResolverInterface|null $organisations The organisation resolver.
	 * @param ReviewPolicyFileOwners|null              $owners        The object-file owner lookup.
	 * @param LoggerInterface|null                     $logger        The log sink; a null logger when omitted.
	 *
	 * @return ManualEntityService
	 */
	private function service(?EntityOrganisationResolverInterface $organisations=null, ?ReviewPolicyFileOwners $owners=null, ?LoggerInterface $logger=null): ManualEntityService {
		$audit = $this->createMock(AuditTrailMapper::class);
		$audit->method('insert')->willReturnArgument(0);

		return new ManualEntityService(
			catalogue: new ManualEntityCatalogue(
				gdprEntityMapper: $this->gdprMapper,
				entityRelationMapper: $this->relationMapper,
				chunkMapper: $this->chunkMapper,
				matcher: new ChunkTextMatcher()
			),
			recording: new ManualEntityRecording(
				auditTrailMapper: $audit,
				rootFolder: $this->rootFolder,
				db: $this->db,
				fileOwners: $owners,
				objectFileAccess: $this->createMock(ObjectFileAccess::class)
			),
			context: new ManualEntityContext(logger: ($logger ?? new NullLogger()), entityOrganisation: $organisations)
		);
	}//end service()

	/**
	 * An actor who may write file 42.
	 *
	 * @param array<int, mixed> $nodes What the actor's folder holds under that id.
	 *
	 * @return IUser
	 */
	private function actor(array $nodes=[]): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('op1');

		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturn($nodes);
		$this->rootFolder->method('getUserFolder')->willReturn($folder);

		return $user;
	}//end actor()

	/**
	 * A writable file.
	 *
	 * @return NcFile
	 */
	private function writableFile(): NcFile {
		$file = $this->createMock(NcFile::class);
		$file->method('isUpdateable')->willReturn(true);

		return $file;
	}//end writableFile()

	/**
	 * One chunk of file 42.
	 *
	 * @param string      $text         The chunk text.
	 * @param string|null $organisation The chunk's organisation.
	 * @param int         $overlap      The overlap the extractor used.
	 *
	 * @return Chunk
	 */
	private function chunk(string $text, ?string $organisation=null, int $overlap=0): Chunk {
		$chunk = new Chunk();
		$chunk->setId(100);
		$chunk->setOrganisation($organisation);
		$chunk->setTextContent($text);
		$chunk->setStartOffset(0);
		$chunk->setChunkIndex(0);
		$chunk->setOverlapSize($overlap);

		return $chunk;
	}//end chunk()

	/**
	 * The marked entity joins the organisation the resolver names for the chunks' organisation.
	 *
	 * @return void
	 */
	public function testTheResolverDecidesTheEntitysOrganisation(): void {
		$actor = $this->actor(nodes: [$this->writableFile()]);
		$this->chunkMapper->method('findBySource')->willReturn([$this->chunk(text: 'Aanvraag van Jan Jansen.', organisation: 'org-source')]);

		$organisations = $this->createMock(EntityOrganisationResolverInterface::class);
		$organisations->expects($this->once())->method('forSource')->with('org-source')->willReturn('org-resolved');

		$this->gdprMapper->expects($this->once())->method('findOneInOrganisation')
			->with('Jan Jansen', 'PERSON', 'org-resolved')
			->willReturn(null);
		$this->gdprMapper->method('insert')->willReturnArgument(0);
		$this->relationMapper->method('existsForFileAtPosition')->willReturn(false);
		$this->relationMapper->method('insertBatch')->willReturn([new EntityRelation()]);

		$result = $this->service(organisations: $organisations)->addManualEntity(
			request: new ManualEntityRequest(fileId: 42, value: 'Jan Jansen', type: 'PERSON', actor: $actor)
		);

		$this->assertTrue($result->entityWasNew);
		$this->assertSame('org-resolved', $result->entity->getOrganisation());
	}//end testTheResolverDecidesTheEntitysOrganisation()

	/**
	 * A value longer than the chunks' overlap is refused before any write. The service reports the matcher's
	 * value_too_long as regex_compile_failure (the controller does not tell them apart); the wrapped matcher
	 * exception proves which path refused it.
	 *
	 * @return void
	 */
	public function testAValueLongerThanTheOverlapIsRefusedBeforeAnyWrite(): void {
		$actor = $this->actor(nodes: [$this->writableFile()]);
		$this->chunkMapper->method('findBySource')->willReturn([$this->chunk(text: 'Aanvraag van Jan Jansen.', overlap: 5)]);
		$this->db->expects($this->never())->method('beginTransaction');

		try {
			$this->service()->addManualEntity(request: new ManualEntityRequest(fileId: 42, value: 'Jan Jansen', type: 'PERSON', actor: $actor));
			$this->fail('A value longer than the overlap must be refused.');
		} catch (ManualEntityException $e) {
			$this->assertSame(ManualEntityException::REASON_REGEX_COMPILE_FAILURE, $e->getReason());
			$previous = $e->getPrevious();
			$this->assertInstanceOf(ChunkMatcherException::class, $previous);
			$this->assertSame(ChunkMatcherException::REASON_VALUE_TOO_LONG, $previous->getReason());
		}
	}//end testAValueLongerThanTheOverlapIsRefusedBeforeAnyWrite()

	/**
	 * A ManualEntityException raised inside the write rolls back and reaches the caller unwrapped.
	 *
	 * @return void
	 */
	public function testARefusalInsideTheWriteRollsBackAndKeepsItsReason(): void {
		$actor = $this->actor(nodes: [$this->writableFile()]);
		$this->chunkMapper->method('findBySource')->willReturn([$this->chunk(text: 'Aanvraag van Jan Jansen.')]);
		$refusal = new ManualEntityException(reason: ManualEntityException::REASON_UNSUPPORTED_ENTITY_TYPE, message: 'not a catalogue type');
		$this->gdprMapper->method('findOneInOrganisation')->willThrowException($refusal);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		try {
			$this->service()->addManualEntity(request: new ManualEntityRequest(fileId: 42, value: 'Jan Jansen', type: 'PERSON', actor: $actor));
			$this->fail('The refusal must reach the caller.');
		} catch (ManualEntityException $e) {
			$this->assertSame($refusal, $e);
		}
	}//end testARefusalInsideTheWriteRollsBackAndKeepsItsReason()

	/**
	 * A file outside the actor's tree whose owning object cannot be looked up is an internal error, not a 'not visible'.
	 *
	 * @return void
	 */
	public function testAnObjectOwnerLookupThatFailsIsAnInternalError(): void {
		$actor       = $this->actor(nodes: []);
		$serviceRoot = $this->createMock(IRootFolder::class);
		$serviceRoot->method('getUserFolder')->willThrowException(new RuntimeException('service account folder missing'));
		$owners = new ReviewPolicyFileOwners(rootFolder: $serviceRoot, owners: $this->createMock(ManagedFileOwnerLookup::class));
		$this->chunkMapper->expects($this->never())->method('findBySource');

		try {
			$this->service(owners: $owners)->addManualEntity(
				request: new ManualEntityRequest(fileId: 42, value: 'Jan Jansen', type: 'PERSON', actor: $actor)
			);
			$this->fail('A failing owner lookup must not pass.');
		} catch (ManualEntityException $e) {
			$this->assertSame(ManualEntityException::REASON_INTERNAL_ERROR, $e->getReason());
			$this->assertSame('File lookup failed: service account folder missing', $e->getMessage());
		}
	}//end testAnObjectOwnerLookupThatFailsIsAnInternalError()

	/**
	 * A failure inside the write rolls back, is wrapped as an internal error and logs only PII-safe fields.
	 *
	 * @return void
	 */
	public function testAFailedWriteLogsOnlyStructuralFieldsAndWrapsTheError(): void {
		$actor = $this->actor(nodes: [$this->writableFile()]);
		$this->chunkMapper->method('findBySource')->willReturn([$this->chunk(text: 'Aanvraag van Jan Jansen.')]);
		$failure = new RuntimeException('insert of Jan Jansen failed', 7);
		$this->gdprMapper->method('findOneInOrganisation')->willThrowException($failure);
		$this->db->expects($this->once())->method('rollBack');

		$context = null;
		$logger  = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->willReturnCallback(
			function (string $message, array $logged) use (&$context): void {
				$this->assertSame('[ManualEntityService] Transactional manual-entity write failed; rolled back', $message);
				$context = $logged;
			}
		);

		try {
			$this->service(logger: $logger)->addManualEntity(request: new ManualEntityRequest(fileId: 42, value: 'Jan Jansen', type: 'PERSON', actor: $actor));
			$this->fail('A failed write must not pass.');
		} catch (ManualEntityException $e) {
			$this->assertSame(ManualEntityException::REASON_INTERNAL_ERROR, $e->getReason());
			$this->assertSame('Transactional manual-entity write failed: insert of Jan Jansen failed', $e->getMessage());
			$this->assertSame($failure, $e->getPrevious());
		}

		$this->assertSame(['file', 'line', 'fileId', 'actor', 'errorClass', 'errorCode', 'errorLocation'], array_keys($context));
		$this->assertSame(42, $context['fileId']);
		$this->assertSame($actor->getUID(), $context['actor']);
		$this->assertSame(RuntimeException::class, $context['errorClass']);
		$this->assertSame(7, $context['errorCode']);
		$this->assertSame($failure->getFile() . ':' . $failure->getLine(), $context['errorLocation']);
		$this->assertStringNotContainsString('Jan Jansen', json_encode($context));
	}//end testAFailedWriteLogsOnlyStructuralFieldsAndWrapsTheError()
}//end class
