<?php

/**
 * The verify response and the published block opencatalogi and portaliq read (published-file-digest 3.1).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Contract
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Contract;

use DateTime;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\FileDigest;
use OCA\OpenRegister\Db\FileDigestMapper;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Service\File\FileFormattingHandler;
use OCA\OpenRegister\Service\File\FileSession;
use OCA\OpenRegister\Service\File\PublishedDigestReader;
use OCA\OpenRegister\Service\File\PublishedDownloadGuard;
use OCA\OpenRegister\Service\File\PublishedDigestService;
use OCA\OpenRegister\Service\File\PublishedDigestTrail;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditSeal;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FilesControllerFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\Lock\ILockManager;
use OCP\Files\Node;
use OCP\FilesMetadata\IFilesMetadataManager;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The key names and value types a consumer may rely on; renaming one breaks an app this repo cannot see.
 */
#[CoversClass(\OCA\OpenRegister\Service\File\PublishedDigestReader::class)]
#[CoversClass(\OCA\OpenRegister\Files\Controller\FilesController::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\FileFormattingHandler::class)]
#[CoversClass(\OCA\OpenRegister\Service\File\PublishedDownloadGuard::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileSession::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ObjectAuditSeal::class)]
#[UsesClass(\OCA\OpenRegister\Db\FileDigest::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileEditing::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileGuards::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileAccessGuards::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileTransferGuards::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FilePlatform::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FileStore::class)]
#[UsesClass(\OCA\OpenRegister\Files\Controller\Support\FilesControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileLockEnvelope::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PublishedDigestService::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\PublishedDigestTrail::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\FileLockFields::class)]
class PublishedDigestContractTest extends TestCase {

	private const BYTES = 'besluit op Woo-verzoek';

	/**
	 * An anonymous verify of a published file answers exactly these keys.
	 *
	 * @return void
	 */
	public function testTheVerifyResponseKeys(): void {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn(42);
		$file->method('getEtag')->willReturn('etag-1');
		$file->method('getSize')->willReturn(strlen(self::BYTES));

		$fileService = $this->createMock(FileService::class);
		$fileService->method('getFileById')->willReturn($file);
		$fileService->method('isManagedFile')->willReturn(false);

		$fileMapper = $this->createMock(FileMapper::class);
		$fileMapper->method('isFilePublished')->willReturn(true);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$controller = FilesControllerFactory::create(
			request: $this->createMock(IRequest::class),
			fileService: $fileService,
			objectService: $this->createMock(ObjectService::class),
			rootFolder: $this->createMock(IRootFolder::class),
			userManager: $this->createMock(IUserManager::class),
			eventDispatcher: $this->createMock(IEventDispatcher::class),
			fileMapper: $fileMapper,
			userSession: $session,
			publishedDigests: $this->reader()
		);

		$body = $controller->verifyDigest(42)->getData();

		self::assertSame(['recorded', 'current', 'verdict', 'auditRow'], array_keys($body));
		self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $body['recorded']);
		self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $body['current']);
		self::assertContains($body['verdict'], ['identical', 'changed']);
		self::assertSame(['uuid', 'hash', 'previousHash'], array_keys($body['auditRow']));
		self::assertSame(['audit-1', 'h-1', 'h-0'], array_values($body['auditRow']));
	}//end testTheVerifyResponseKeys()

	/**
	 * The published block carries `sha256` and `sealedBy.uuid|hash`.
	 *
	 * @return void
	 */
	public function testThePublishedBlockKeys(): void {
		$block = $this->reader()->publishedOf(fileId: 42);

		self::assertSame(['sha256', 'size', 'publishedAt', 'sealedBy'], array_keys($block));
		self::assertSame(hash('sha256', self::BYTES), $block['sha256']);
		self::assertSame(['uuid', 'hash'], array_keys($block['sealedBy']));
		self::assertSame('2025-11-24T10:00:00+00:00', $block['publishedAt']);
	}//end testThePublishedBlockKeys()

	/**
	 * A file listing carries the block under `publishedDigest`, and `published` stays the date (decided 25 Nov 2026).
	 *
	 * @return void
	 */
	public function testTheListingKeyIsPublishedDigest(): void {
		$lockManager = $this->createMock(ILockManager::class);
		$lockManager->method('isLockProviderAvailable')->willReturn(false);
		$formatter = new FileFormattingHandler(
			$lockManager,
			new FileSession($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(LoggerInterface::class)),
			null,
			$this->reader()
		);
		$formatter->setFileService($this->createMock(FileService::class));
		$node = $this->createMock(Node::class);
		$node->method('getId')->willReturn(42);
		$node->method('getName')->willReturn('besluit.pdf');
		$node->method('getPath')->willReturn('/openregister/files/besluit.pdf');

		$entry = $formatter->formatFile($node);

		self::assertSame(['sha256', 'size', 'publishedAt', 'sealedBy'], array_keys($entry['publishedDigest']));
		self::assertSame(hash('sha256', self::BYTES), $entry['publishedDigest']['sha256']);
		self::assertArrayHasKey('published', $entry);
	}//end testTheListingKeyIsPublishedDigest()

	/**
	 * A public download names the digest as RFC 9530 `sha-256=:<base64>:`.
	 *
	 * @return void
	 */
	public function testTheReprDigestFormat(): void {
		self::assertSame(
			'sha-256=:' . base64_encode(hash('sha256', self::BYTES, true)) . ':',
			PublishedDownloadGuard::reprDigest(sha256: hash('sha256', self::BYTES))
		);
	}//end testTheReprDigestFormat()

	/**
	 * A real reader over one sealed record.
	 *
	 * @return PublishedDigestReader The reader.
	 */
	private function reader(): PublishedDigestReader {
		$record = new FileDigest();
		$record->setFileId(42);
		$record->setSha256(hash('sha256', self::BYTES));
		$record->setSize(strlen(self::BYTES));
		$record->setEtag('etag-1');
		$record->setPublishedAt(new DateTime('2025-11-24T10:00:00+00:00'));
		$record->setAuditTrailUuid('audit-1');

		$digests = $this->createMock(FileDigestMapper::class);
		$digests->method('findOpenForFile')->willReturn($record);

		$row = new AuditTrail();
		$row->setUuid('audit-1');
		$row->setHash('h-1');
		$row->setPreviousHash('h-0');
		$auditTrails = $this->createMock(AuditTrailMapperInterface::class);
		$auditTrails->method('findTrail')->willReturn([$row]);

		$service = new PublishedDigestService(
			$digests,
			new PublishedDigestTrail(new ObjectAuditSeal($auditTrails), $this->createMock(IFilesMetadataManager::class)),
			$this->createMock(IDBConnection::class),
			$this->createMock(LoggerInterface::class)
		);

		return new PublishedDigestReader(digests: $digests, service: $service);
	}//end reader()
}//end class
