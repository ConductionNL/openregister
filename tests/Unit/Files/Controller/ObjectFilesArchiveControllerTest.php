<?php

/**
 * GET /api/objects/{register}/{schema}/{id}/files/download, served by the Files ObjectFilesArchiveController.
 *
 * The bulk download moved from ObjectsController::downloadFiles() to file storage's own controller.
 * These are the tests that pinned it on ObjectsController, retargeted unchanged: the object lookup
 * answers 404 / 409 / 500 first, file storage builds the archive, the temporary ZIP is removed, and
 * one audit entry is written without ever breaking the download.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller;

use Exception;
use OCA\OpenRegister\Files\Controller\ObjectFilesArchiveController;
use OCA\OpenRegister\Files\Controller\Support\ObjectFilesArchiveDownload;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesArchiveInterface;
use OCA\OpenRegister\Service\LinkSessionRuntime;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The bulk download route on ObjectFilesArchiveController.
 */
class ObjectFilesArchiveControllerTest extends TestCase {

	private IRequest&MockObject $request;

	private ObjectService&MockObject $objectService;

	private ?ObjectFilesArchiveInterface $archive = null;

	private ?IUser $user = null;

	private ?\OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface $purposeGuard = null;

	/**
	 * The mocks the route reads.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);
	}//end setUp()

	/**
	 * The controller, built when the test asks for it so a test can set the archive first.
	 *
	 * @return ObjectFilesArchiveController
	 */
	private function controller(): ObjectFilesArchiveController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->user);

		return new ObjectFilesArchiveController(
			$this->request,
			new ObjectFilesArchiveDownload(
				($this->archive ?? $this->createMock(ObjectFilesArchiveInterface::class)),
				new LinkSessionRuntime($session, $this->createMock(LoggerInterface::class))
			),
			$this->purposeGuard
		);
	}//end controller()

	/**
	 * A slug two objects of the register and schema hold is the 409 the object routes answer
	 * (#4037), as it was on ObjectsController (moved from ObjectsControllerAmbiguousSlugTest).
	 *
	 * @return void
	 */
	public function testAnAmbiguousSlugIs409(): void {
		$this->objectService->method('find')->willThrowException(
			new MultipleObjectsReturnedException('Identifier "hello-world" matches more than one object in this register and schema')
		);
		$archive = $this->createMock(ObjectFilesArchiveInterface::class);
		$archive->expects($this->never())->method('createPublishedFilesZip');
		$archive->expects($this->never())->method('createAllFilesZip');
		$this->archive = $archive;

		$response = $this->controller()->downloadFiles('hello-world', 'zaken', 'persoon', $this->objectService);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(
			[
				'message' => 'Identifier "hello-world" matches more than one object in this register and schema',
				'error' => 'ambiguous-identifier',
			],
			$response->getData()
		);
	}//end testAnAmbiguousSlugIs409()

	/**
	 * The object is looked up in the route's register and schema before the archive is built.
	 *
	 * @return void
	 */
	public function testTheObjectIsLookedUpInTheRouteScopeBeforeTheArchive(): void {
		$calls = [];
		$object = new \OCA\OpenRegister\Db\ObjectEntity();
		$this->objectService->method('setRegister')->willReturnCallback(function (...$args) use (&$calls) {
			$calls[] = ['setRegister', $args];
			return $this->objectService;
		});
		$this->objectService->method('setSchema')->willReturnCallback(function (...$args) use (&$calls) {
			$calls[] = ['setSchema', $args];
			return $this->objectService;
		});
		$this->objectService->method('find')->willReturnCallback(function (...$args) use (&$calls, $object) {
			$calls[] = ['find', $args];
			return $object;
		});
		$archive = $this->createMock(ObjectFilesArchiveInterface::class);
		$stop = function () use (&$calls): array {
			$calls[] = ['createZip', []];
			throw new Exception('stop here');
		};
		$archive->method('createPublishedFilesZip')->willReturnCallback($stop);
		$archive->method('createAllFilesZip')->willReturnCallback($stop);
		$this->archive = $archive;

		$response = $this->controller()->downloadFiles('obj-1', 'zaken', 'persoon', $this->objectService);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['setRegister', 'setSchema', 'find', 'createZip'], array_column($calls, 0));
		$this->assertSame(['zaken'], $calls[0][1]);
		$this->assertSame(['persoon'], $calls[1][1]);
	}//end testTheObjectIsLookedUpInTheRouteScopeBeforeTheArchive()

	public function testDownloadFilesReturns404WhenObjectNotFound(): void {
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Not found'));

		$result = $this->controller()->downloadFiles('uuid-123', '1', '2', $this->objectService);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(404, $result->getStatus());
	}

	public function testDownloadFilesReturns500OnGenericException(): void {
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('find')
			->willThrowException(new Exception('Zip failed'));

		$result = $this->controller()->downloadFiles('uuid-123', '1', '2', $this->objectService);

		$this->assertInstanceOf(JSONResponse::class, $result);
		$this->assertSame(500, $result->getStatus());
	}

	public function testDownloadFilesReturnsZipOnSuccess(): void {
		$objectEntity = new \OCA\OpenRegister\Db\ObjectEntity();
		$objectEntity->setUuid('uuid-123');
		$objectEntity->setRegister('1');
		$objectEntity->setSchema('2');
		$objectEntity->setObject(['title' => 'Test']);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('find')->willReturn($objectEntity);

		// Create a real temp file for the zip
		$tempZip = tempnam(sys_get_temp_dir(), 'test_zip_');
		file_put_contents($tempZip, 'fake-zip-content');

		$fileService = $this->createMock(\OCA\OpenRegister\Service\FileService::class);
		$fileService->method('createObjectFilesZip')->willReturn([
			'path' => $tempZip,
			'filename' => 'test-files.zip',
			'mimeType' => 'application/zip',
		]);

		$this->archive = (new \OCA\OpenRegister\Service\File\ObjectFilesArchive($fileService));
		$this->request->method('getParam')->willReturn(null);

		$result = $this->controller()->downloadFiles('uuid-123', '1', '2', $this->objectService);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
		$this->assertMatchesRegularExpression('/filename=test-files\.zip$/', $result->getHeaders()['Content-Disposition']);
		$this->assertSame('application/zip', $result->getHeaders()['Content-Type']);

		// Clean up if file still exists
		if (file_exists($tempZip)) {
			unlink($tempZip);
		}
	}

	/**
	 * A bulk download is audited as one entry naming every file, and the temporary ZIP goes.
	 *
	 * @return void
	 */
	public function testDownloadFilesAuditsOneEntryAndRemovesTheZip(): void {
		$objectEntity = new \OCA\OpenRegister\Db\ObjectEntity();
		$objectEntity->setUuid('uuid-123');
		$this->objectService->method('find')->willReturn($objectEntity);

		$tempZip = tempnam(sys_get_temp_dir(), 'test_zip_');
		file_put_contents($tempZip, 'fake-zip-content');

		$first = $this->createMock(\OCP\Files\File::class);
		$first->method('getId')->willReturn(11);
		$first->method('getName')->willReturn('a.txt');
		$second = $this->createMock(\OCP\Files\File::class);
		$second->method('getId')->willReturn(12);
		$second->method('getName')->willReturn('b.txt');

		$audit = $this->createMock(\OCA\OpenRegister\Files\Service\File\FileAuditHandler::class);
		$audit->expects($this->once())->method('logBulkDownload')->with(
			$objectEntity,
			new \OCA\OpenRegister\Files\Service\File\BulkDownloadArchive(
				fileIds: [11, 12],
				fileNames: ['a.txt', 'b.txt'],
				zipName: 'test-files.zip',
				totalBytes: 16
			)
		);
		$fileService = $this->createMock(\OCA\OpenRegister\Service\FileService::class);
		$fileService->method('createObjectFilesZip')->willReturn(
			['path' => $tempZip, 'filename' => 'test-files.zip', 'mimeType' => 'application/zip', 'size' => 16]
		);
		$fileService->method('getFiles')->willReturn([$first, $second]);
		$fileService->method('getAuditHandler')->willReturn($audit);
		$this->archive = (new \OCA\OpenRegister\Service\File\ObjectFilesArchive($fileService));

		$result = $this->controller()->downloadFiles('uuid-123', '1', '2', $this->objectService);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
		$this->assertSame('fake-zip-content', $result->render());
		$this->assertFileDoesNotExist($tempZip);
	}

	/**
	 * A failing audit trail does not break the download.
	 *
	 * @return void
	 */
	public function testDownloadFilesSurvivesAFailingAudit(): void {
		$objectEntity = new \OCA\OpenRegister\Db\ObjectEntity();
		$objectEntity->setUuid('uuid-123');
		$this->objectService->method('find')->willReturn($objectEntity);

		$tempZip = tempnam(sys_get_temp_dir(), 'test_zip_');
		file_put_contents($tempZip, 'zip');

		$fileService = $this->createMock(\OCA\OpenRegister\Service\FileService::class);
		$fileService->method('createObjectFilesZip')->willReturn(
			['path' => $tempZip, 'filename' => 'test-files.zip', 'mimeType' => 'application/zip']
		);
		$fileService->method('getFiles')->willThrowException(new \RuntimeException('no trail'));
		$this->archive = (new \OCA\OpenRegister\Service\File\ObjectFilesArchive($fileService));

		$result = $this->controller()->downloadFiles('uuid-123', '1', '2', $this->objectService);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
		$this->assertMatchesRegularExpression('/filename=test-files\.zip$/', $result->getHeaders()['Content-Disposition']);
		$this->assertSame('application/zip', $result->getHeaders()['Content-Type']);
	}

	public function testDownloadFilesReturns404WhenObjectDoesNotExistViaException(): void {
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('find')
			->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('Not found'));

		$result = $this->controller()->downloadFiles('nonexistent', '1', '2', $this->objectService);

		$this->assertInstanceOf(\OCP\AppFramework\Http\JSONResponse::class, $result);
		$this->assertSame(404, $result->getStatus());
	}

	public function testDownloadFilesUsesCustomFilename(): void {
		$objectEntity = new \OCA\OpenRegister\Db\ObjectEntity();
		$objectEntity->setUuid('uuid-123');
		$objectEntity->setRegister('1');
		$objectEntity->setSchema('2');
		$objectEntity->setObject(['title' => 'Test']);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('find')->willReturn($objectEntity);

		$tempZip = tempnam(sys_get_temp_dir(), 'test_zip_');
		file_put_contents($tempZip, 'fake-zip-content');

		$fileService = $this->createMock(\OCA\OpenRegister\Service\FileService::class);
		$fileService->method('createObjectFilesZip')->willReturn([
			'path' => $tempZip,
			'filename' => 'custom-name.zip',
			'mimeType' => 'application/zip',
		]);

		$this->archive = (new \OCA\OpenRegister\Service\File\ObjectFilesArchive($fileService));
		$this->request->method('getParam')->willReturn('custom-name');

		$result = $this->controller()->downloadFiles('uuid-123', '1', '2', $this->objectService);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $result);
		$this->assertMatchesRegularExpression('/filename=custom-name\.zip$/', $result->getHeaders()['Content-Disposition']);
		$this->assertSame('application/zip', $result->getHeaders()['Content-Type']);

		if (file_exists($tempZip)) {
			unlink($tempZip);
		}
	}

	public function testDownloadFilesReturns500WhenZipCreationFails(): void {
		$objectEntity = new \OCA\OpenRegister\Db\ObjectEntity();
		$objectEntity->setUuid('uuid-123');
		$objectEntity->setRegister('1');
		$objectEntity->setSchema('2');
		$objectEntity->setObject(['title' => 'Test']);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('find')->willReturn($objectEntity);

		$fileService = $this->createMock(\OCA\OpenRegister\Service\FileService::class);
		$fileService->method('createObjectFilesZip')
			->willThrowException(new \Exception('Disk full'));

		$this->archive = (new \OCA\OpenRegister\Service\File\ObjectFilesArchive($fileService));
		$this->request->method('getParam')->willReturn(null);

		$result = $this->controller()->downloadFiles('uuid-123', '1', '2', $this->objectService);

		$this->assertInstanceOf(\OCP\AppFramework\Http\JSONResponse::class, $result);
		$this->assertSame(500, $result->getStatus());
		$data = $result->getData();
		// SEC-CTRL-7: internal exception detail must not leak; generic envelope only.
		$this->assertSame('Internal server error', $data['error']);
	}

	/**
	 * Whether downloadFiles() asked the archive for the published-files-only ZIP.
	 *
	 * @param IUser|null $user The signed-in user, or null.
	 *
	 * @return bool|null True for the published-only ZIP, false for the full one, null when no archive was built.
	 */
	private function zipPublishedOnlyFor(?IUser $user): ?bool {
		$objectEntity = new \OCA\OpenRegister\Db\ObjectEntity();
		$objectEntity->setUuid('uuid-123');
		$objectEntity->setOwner('author');
		$this->objectService->method('find')->willReturn($objectEntity);
		$this->request->method('getParam')->willReturn(null);

		$captured = null;
		$archive = $this->createMock(ObjectFilesArchiveInterface::class);
		$archive->method('createPublishedFilesZip')->willReturnCallback(
			static function () use (&$captured): array {
				$captured = true;
				throw new Exception('stop after the choice');
			}
		);
		$archive->method('createAllFilesZip')->willReturnCallback(
			static function () use (&$captured): array {
				$captured = false;
				throw new Exception('stop after the choice');
			}
		);
		$this->archive = $archive;
		$this->user = $user;

		$this->controller()->downloadFiles('uuid-123', '1', '2', $this->objectService);

		return $captured;
	}//end zipPublishedOnlyFor()

	/**
	 * A signed-in reader who is not the owner gets the files the listing shows them.
	 *
	 * @return void
	 */
	public function testASignedInReaderGetsEveryFileTheListingShows(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('colleague');

		$this->assertFalse($this->zipPublishedOnlyFor(user: $user));
	}//end testASignedInReaderGetsEveryFileTheListingShows()

	/**
	 * Without a user the ZIP holds published files only.
	 *
	 * @return void
	 */
	public function testACallerWithoutAUserGetsPublishedFilesOnly(): void {
		$this->assertTrue($this->zipPublishedOnlyFor(user: null));
	}//end testACallerWithoutAUserGetsPublishedFilesOnly()

	/**
	 * #3976: a purpose-bound schema without a usable purpose refuses the archive before any file is read.
	 *
	 * @return void
	 */
	public function testAPurposeBoundSchemaRefusesTheDownloadWithoutAPurpose(): void {
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->expects($this->never())->method('find');
		$guard = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface::class);
		$guard->method('enforce')->willThrowException(
			new \OCA\OpenRegister\Service\Audit\PurposeRefusedException(rule: 'doelbinding', reason: 'No processing purpose was declared for this read.', purpose: null)
		);
		$this->purposeGuard = $guard;
		$archive = $this->createMock(ObjectFilesArchiveInterface::class);
		$archive->expects($this->never())->method('createPublishedFilesZip');
		$archive->expects($this->never())->method('createAllFilesZip');
		$this->archive = $archive;

		$response = $this->controller()->downloadFiles('obj-1', 'zaken', 'persoon', $this->objectService);

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(403, $response->getStatus());
	}//end testAPurposeBoundSchemaRefusesTheDownloadWithoutAPurpose()

	/**
	 * #3976: a read whose purpose the guard accepts gets its archive; the guard is asked about the route's register and schema.
	 *
	 * @return void
	 */
	public function testAPurposeTheGuardAcceptsGetsTheArchive(): void {
		$register = new \OCA\OpenRegister\Db\Register();
		$schema   = new \OCA\OpenRegister\Db\Schema();
		$object   = new \OCA\OpenRegister\Db\ObjectEntity();
		$object->setUuid('obj-1');
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('getCurrentRegisterEntity')->willReturn($register);
		$this->objectService->method('getCurrentSchemaEntity')->willReturn($schema);
		$this->objectService->method('find')->willReturn($object);
		$guard = $this->createMock(\OCA\OpenRegister\Kernel\Contracts\ReadPurposeCheckInterface::class);
		$guard->expects($this->once())->method('enforce')->with($register, $schema);
		$this->purposeGuard = $guard;

		$zip = (string) tempnam(sys_get_temp_dir(), 'purpose_zip_');
		file_put_contents($zip, 'zip-bytes');
		$archive = $this->createMock(ObjectFilesArchiveInterface::class);
		$archive->expects($this->once())->method('createPublishedFilesZip')
			->willReturn(['path' => $zip, 'filename' => 'obj-1.zip', 'mimeType' => 'application/zip', 'size' => 9]);
		$this->archive = $archive;

		$response = $this->controller()->downloadFiles('obj-1', 'zaken', 'persoon', $this->objectService);

		$this->assertInstanceOf(\OCP\AppFramework\Http\DataDownloadResponse::class, $response);
		$this->assertSame('zip-bytes', $response->render());
		$this->assertFileDoesNotExist($zip, 'the temporary ZIP is removed');
	}//end testAPurposeTheGuardAcceptsGetsTheArchive()

	/**
	 * A built ZIP that cannot be read back answers 500, is still removed, and is not audited.
	 *
	 * @return void
	 */
	public function testAZipThatCannotBeReadBackAnswers500AndIsRemoved(): void {
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('find')->willReturn(new \OCA\OpenRegister\Db\ObjectEntity());
		$tempZip = (string) tempnam(directory: sys_get_temp_dir(), prefix: 'test_zip_');
		file_put_contents(filename: $tempZip, data: 'zip');
		\OCA\OpenRegister\Tests\Support\FunctionShadow::override(
			name: 'file_get_contents',
			override: static function (array $args, callable $real) use ($tempZip): string|false {
				if ($args[0] === $tempZip) {
					return false;
				}

				return $real(...$args);
			}
		);
		$archive = $this->createMock(originalClassName: ObjectFilesArchiveInterface::class);
		$archive->method('createPublishedFilesZip')->willReturn(['path' => $tempZip, 'filename' => 'files.zip', 'mimeType' => 'application/zip']);
		$archive->method('createAllFilesZip')->willReturn(['path' => $tempZip, 'filename' => 'files.zip', 'mimeType' => 'application/zip']);
		$archive->expects($this->never())->method('recordDownload');
		$this->archive = $archive;

		try {
			$response = $this->controller()->downloadFiles(id: 'obj-1', register: 'zaken', schema: 'persoon', objectService: $this->objectService);
		} finally {
			\OCA\OpenRegister\Tests\Support\FunctionShadow::reset();
		}

		$this->assertInstanceOf(expected: JSONResponse::class, actual: $response);
		$this->assertSame(expected: 500, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'Internal server error'], actual: $response->getData());
		$this->assertFileDoesNotExist(filename: $tempZip);
	}//end testAZipThatCannotBeReadBackAnswers500AndIsRemoved()
}//end class
