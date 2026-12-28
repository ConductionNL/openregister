<?php

/**
 * The ZIP download of one object's files: which files, the temporary file removed, one audit entry.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Controller\Support\ObjectFilesArchiveDownload;
use OCA\OpenRegister\Kernel\Contracts\Files\ObjectFilesArchiveInterface;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * ObjectFilesArchiveDownload builds, answers and audits the ZIP.
 */
class ObjectFilesArchiveDownloadTest extends TestCase {

	private ObjectFilesArchiveInterface&MockObject $archive;

	private LoggerInterface&MockObject $logger;

	private string $zip;

	/**
	 * A temporary ZIP the archive mock hands out.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->archive = $this->createMock(ObjectFilesArchiveInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
		$this->zip     = (string) tempnam(directory: sys_get_temp_dir(), prefix: 'or_zip_');
		file_put_contents(filename: $this->zip, data: 'PK-content');
	}//end setUp()

	/**
	 * Remove the ZIP when a test left it.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		if (file_exists($this->zip) === true) {
			unlink($this->zip);
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * The download, with a session that has the given user.
	 *
	 * @param IUser|null $user The signed-in user, or null for an anonymous caller.
	 *
	 * @return ObjectFilesArchiveDownload
	 */
	private function download(?IUser $user): ObjectFilesArchiveDownload {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new ObjectFilesArchiveDownload($this->archive, $this->logger, $session);
	}//end download()

	/**
	 * The ZIP info the archive returns.
	 *
	 * @return array<string, string>
	 */
	private function zipInfo(): array {
		return ['path' => $this->zip, 'filename' => 'dossier.zip', 'mimeType' => 'application/zip'];
	}//end zipInfo()

	/**
	 * An anonymous caller gets the published files only, under the requested name.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerGetsPublishedFilesOnly(): void {
		$object = new ObjectEntity();
		$this->archive->expects($this->once())->method('createPublishedFilesZip')
			->with($object, 'dossier.zip')->willReturn($this->zipInfo());
		$this->archive->expects($this->never())->method('createAllFilesZip');

		$response = $this->download(user: null)->respond(object: $object, zipName: 'dossier.zip');

		$this->assertInstanceOf(expected: DataDownloadResponse::class, actual: $response);
		$this->assertSame(expected: 'PK-content', actual: $response->render());
		$this->assertStringContainsString(needle: 'dossier.zip', haystack: (string) $response->getHeaders()['Content-Disposition']);
	}//end testAnAnonymousCallerGetsPublishedFilesOnly()

	/**
	 * A signed-in reader gets every file, and the temporary ZIP is removed after it is read.
	 *
	 * @return void
	 */
	public function testASignedInReaderGetsAllFilesAndTheZipIsRemoved(): void {
		$this->archive->expects($this->never())->method('createPublishedFilesZip');
		$this->archive->expects($this->once())->method('createAllFilesZip')->willReturn($this->zipInfo());

		$response = $this->download(user: $this->createMock(IUser::class))->respond(object: new ObjectEntity(), zipName: null);

		$this->assertSame(expected: 'PK-content', actual: $response->render());
		$this->assertFileDoesNotExist(filename: $this->zip);
	}//end testASignedInReaderGetsAllFilesAndTheZipIsRemoved()

	/**
	 * One audit entry records the download, tied to the object, with the ZIP's info.
	 *
	 * @return void
	 */
	public function testOneAuditEntryRecordsTheDownload(): void {
		$object = new ObjectEntity();
		$this->archive->method('createAllFilesZip')->willReturn($this->zipInfo());
		$this->archive->expects($this->once())->method('recordDownload')->with($object, $this->zipInfo());
		$this->logger->expects($this->never())->method('warning');

		$this->download(user: $this->createMock(IUser::class))->respond(object: $object, zipName: null);
	}//end testOneAuditEntryRecordsTheDownload()

	/**
	 * An audit entry that cannot be written is logged and the download still answers.
	 *
	 * @return void
	 */
	public function testAFailingAuditIsLoggedAndTheDownloadStillAnswers(): void {
		$this->archive->method('createAllFilesZip')->willReturn($this->zipInfo());
		$this->archive->method('recordDownload')->willThrowException(new \Error('audit table gone'));
		$this->logger->expects($this->once())->method('warning')->with(
			'[ObjectFilesArchiveController] Bulk download audit entry not written',
			['zipName' => 'dossier.zip', 'exception' => 'audit table gone']
		);

		$response = $this->download(user: $this->createMock(IUser::class))->respond(object: new ObjectEntity(), zipName: null);

		$this->assertSame(expected: 'PK-content', actual: $response->render());
	}//end testAFailingAuditIsLoggedAndTheDownloadStillAnswers()

	/**
	 * A ZIP that cannot be read back throws, is still removed, and is not audited.
	 *
	 * @return void
	 */
	public function testAnUnreadableZipThrowsIsRemovedAndNotAudited(): void {
		$zip = $this->zip;
		FunctionShadow::override(
			name: 'file_get_contents',
			override: static function (array $args, callable $real) use ($zip): string|false {
				if ($args[0] === $zip) {
					return false;
				}

				return $real(...$args);
			}
		);
		$this->archive->method('createAllFilesZip')->willReturn($this->zipInfo());
		$this->archive->expects($this->never())->method('recordDownload');

		try {
			$this->download(user: $this->createMock(IUser::class))->respond(object: new ObjectEntity(), zipName: null);
			$this->fail('An unreadable ZIP must throw.');
		} catch (RuntimeException $exception) {
			$this->assertSame(expected: 'Failed to read ZIP file content', actual: $exception->getMessage());
		}

		$this->assertFileDoesNotExist(filename: $this->zip);
	}//end testAnUnreadableZipThrowsIsRemovedAndNotAudited()
}//end class
