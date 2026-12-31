<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\FileAuditHandler;
use OCA\OpenRegister\Files\Service\File\BulkDownloadArchive;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FileAuditHandlerTest extends TestCase {

	private FileAuditHandler $handler;

	private AuditTrailMapper&MockObject $auditTrailMapper;

	private IUserSession&MockObject $userSession;

	private IRequest&MockObject $request;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		parent::setUp();

		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->request = $this->createMock(IRequest::class);
		$this->logger = $this->createMock(LoggerInterface::class);

		$this->handler = new FileAuditHandler(
			$this->auditTrailMapper,
			$this->userSession,
			$this->request,
			$this->logger
		);
	}//end setUp()

	/**
	 * Test bulk download logging persists a SINGLE audit row for the ZIP,
	 * not one row per file inside the archive.
	 */
	public function testLogBulkDownload(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$user->method('getDisplayName')->willReturn('Admin User');
		$this->userSession->method('getUser')->willReturn($user);

		$object = new ObjectEntity();
		$object->setId(123);
		$object->setUuid('abc-123');
		$object->setRegister('reg-1');
		$object->setSchema('sch-1');

		$captured = null;
		$this->auditTrailMapper->expects($this->once())
			->method('insert')
			->with($this->callback(
				function ($auditTrail) use (&$captured) {
					$captured = $auditTrail;
					return $auditTrail instanceof AuditTrail;
				}
			))
			->willReturnArgument(0);

		$result = $this->handler->logBulkDownload(
			object: $object,
			archive: new BulkDownloadArchive(
				fileIds: [42, 43, 44],
				fileNames: ['file1.pdf', 'file2.pdf', 'file3.pdf'],
				zipName: 'object_abc-123_files.zip',
				totalBytes: 512000
			)
		);

		$this->assertInstanceOf(AuditTrail::class, $result);
		$this->assertSame('file.bulk_downloaded', $captured->getAction());
		$changed = $captured->getChanged();
		$this->assertSame([42, 43, 44], $changed['fileIds']);
		$this->assertSame(['file1.pdf', 'file2.pdf', 'file3.pdf'], $changed['fileNames']);
		$this->assertSame(3, $changed['fileCount']);
		$this->assertSame('object_abc-123_files.zip', $changed['zipName']);
		$this->assertSame(512000, $changed['totalBytes']);
		$this->assertSame('admin', $captured->getUser());
	}//end testLogBulkDownload()

	/**
	 * Test bulk download by an anonymous caller still produces a single
	 * audit row, with the user attributed to the remote IP for traceability.
	 */
	public function testLogBulkDownloadAnonymous(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->request->method('getRemoteAddress')->willReturn('192.168.1.50');

		$object = new ObjectEntity();
		$object->setId(123);
		$object->setUuid('abc-123');
		$object->setRegister('reg-1');
		$object->setSchema('sch-1');

		$captured = null;
		$this->auditTrailMapper->expects($this->once())
			->method('insert')
			->with($this->callback(
				function ($auditTrail) use (&$captured) {
					$captured = $auditTrail;
					return true;
				}
			))
			->willReturnArgument(0);

		$this->handler->logBulkDownload(
			object: $object,
			archive: new BulkDownloadArchive(
				fileIds: [42],
				fileNames: ['only.pdf'],
				zipName: 'one.zip'
			)
		);

		$this->assertSame('anonymous', $captured->getUser());
		$this->assertSame('anonymous', $captured->getUserName());
		$this->assertSame('192.168.1.50', $captured->getChanged()['remoteAddress']);
	}//end testLogBulkDownloadAnonymous()

	/**
	 * Test that logFileAction persists an AuditTrail row tagged to the
	 * parent ObjectEntity with the namespaced file action.
	 */
	public function testLogFileActionPersistsAuditTrail(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar-1');
		$user->method('getDisplayName')->willReturn('Behandelaar 1');
		$this->userSession->method('getUser')->willReturn($user);

		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('obj-abc-123');
		$object->setRegister(3);
		$object->setSchema(11);

		$this->auditTrailMapper
			->expects($this->once())
			->method('insert')
			->with(
				$this->callback(
					function (AuditTrail $entry) {
						if ($entry->getAction() !== 'file.renamed') {
							return false;
						}

						if ($entry->getObject() !== 7) {
							return false;
						}

						if ($entry->getObjectUuid() !== 'obj-abc-123') {
							return false;
						}

						if ($entry->getRegister() !== 3 || $entry->getSchema() !== 11) {
							return false;
						}

						if ($entry->getUser() !== 'behandelaar-1') {
							return false;
						}

						$changed = $entry->getChanged();
						if (($changed['fileId'] ?? null) !== 42) {
							return false;
						}

						return ($changed['data']['newName'] ?? null) === 'new.pdf';
					}
				)
			)
			->willReturnArgument(0);

		$result = $this->handler->logFileAction(
			$object,
			42,
			'file.renamed',
			['oldName' => 'old.pdf', 'newName' => 'new.pdf']
		);

		$this->assertInstanceOf(AuditTrail::class, $result);
	}//end testLogFileActionPersistsAuditTrail()

	/**
	 * Test that logFileAction swallows insert failures and returns null
	 * (audit logging must never break the underlying file operation).
	 */
	public function testLogFileActionDoesNotThrowOnInsertFailure(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('obj-abc-123');

		$this->auditTrailMapper
			->method('insert')
			->willThrowException(new \Exception('DB unreachable'));

		$this->logger->expects($this->once())->method('warning');

		$result = $this->handler->logFileAction($object, 42, 'file.locked', []);

		$this->assertNull($result);
	}//end testLogFileActionDoesNotThrowOnInsertFailure()

	/**
	 * Test that logFileAction falls back to 'System' when no user is
	 * authenticated and there is no web caller (e.g. background job).
	 */
	public function testLogFileActionFallsBackToSystemUser(): void {
		$this->userSession->method('getUser')->willReturn(null);

		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('obj-abc-123');

		$this->auditTrailMapper
			->expects($this->once())
			->method('insert')
			->with(
				$this->callback(
					function (AuditTrail $entry) {
						return $entry->getUser() === 'System' && $entry->getUserName() === 'System';
					}
				)
			)
			->willReturnArgument(0);

		$this->handler->logFileAction($object, 42, 'file.unlocked', ['force' => false]);
	}//end testLogFileActionFallsBackToSystemUser()

	/**
	 * An anonymous web caller's download is recorded as `anonymous`, with the
	 * caller's address and user-agent in the row's data.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-download-with-access-logging
	 */
	public function testAnAnonymousDownloadNamesTheCallersAddressAndBrowser(): void {
		$this->userSession->method('getUser')->willReturn(null);
		$this->request->method('getRemoteAddress')->willReturn('203.0.113.7');
		$this->request->method('getHeader')->willReturnMap([['User-Agent', 'Mozilla/5.0 (X11; Linux x86_64)']]);

		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('abc-123');

		$captured = null;
		$this->auditTrailMapper->expects($this->once())
			->method('insert')
			->with($this->callback(
				function ($auditTrail) use (&$captured) {
					$captured = $auditTrail;
					return true;
				}
			))
			->willReturnArgument(0);

		$this->handler->logFileAction($object, 42, 'file.downloaded', ['fileId' => 42, 'fileName' => 'rapport.pdf']);

		$this->assertSame('anonymous', $captured->getUser());
		$this->assertSame('anonymous', $captured->getUserName());
		$this->assertSame('203.0.113.7', $captured->getIpAddress());
		$this->assertSame(
			[
				'fileId' => 42,
				'data' => [
					'fileId' => 42,
					'fileName' => 'rapport.pdf',
					'remoteAddress' => '203.0.113.7',
					'userAgent' => 'Mozilla/5.0 (X11; Linux x86_64)',
				],
			],
			$captured->getChanged()
		);
	}//end testAnAnonymousDownloadNamesTheCallersAddressAndBrowser()

	/**
	 * A signed-in user's row carries neither the address nor the user-agent in its data.
	 */
	public function testASignedInDownloadAddsNoCallerDetails(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('behandelaar-1');
		$user->method('getDisplayName')->willReturn('Behandelaar 1');
		$this->userSession->method('getUser')->willReturn($user);
		$this->request->method('getRemoteAddress')->willReturn('203.0.113.7');

		$object = new ObjectEntity();
		$object->setId(7);
		$object->setUuid('abc-123');

		$this->auditTrailMapper->method('insert')->willReturnArgument(0);

		$row = $this->handler->logFileAction($object, 42, 'file.downloaded', ['fileId' => 42]);

		$this->assertSame('behandelaar-1', $row->getUser());
		$this->assertSame(['fileId' => 42, 'data' => ['fileId' => 42]], $row->getChanged());
	}//end testASignedInDownloadAddsNoCallerDetails()
}//end class
