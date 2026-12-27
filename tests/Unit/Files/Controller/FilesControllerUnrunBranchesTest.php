<?php

/**
 * FilesController branches no other unit test executes: Office without the
 * Office service, a missing file for Office and for the digest check, a URL
 * file without a URL source, provenance next to existing metadata, the
 * unmanaged-file refusals, the document-store move answer, a listing row that
 * is not a file and plain translation without IL10N.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Controller\FilesController;
use OCA\OpenRegister\Files\Controller\Support\FileObjectRoute;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Files\Service\File\OfficeFileAddress;
use OCA\OpenRegister\Files\Service\File\OfficeSessionService;
use OCA\OpenRegister\Service\File\DocumentStoreMoving;
use OCA\OpenRegister\Service\File\FetchedFile;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\FilesControllerFactory;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\File;
use OCP\Files\IRootFolder;
use OCP\Files\NotFoundException;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use RuntimeException;

class FilesControllerUnrunBranchesTest extends TestCase {

	private FileService&MockObject $fileService;

	private IRootFolder&MockObject $rootFolder;

	protected function setUp(): void {
		parent::setUp();
		$this->fileService = $this->createMock(FileService::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
	}//end setUp()

	/**
	 * A controller on mocks; extra named arguments go to the factory.
	 */
	private function controller(mixed ...$extra): FilesController {
		$args = [
			'request' => $this->createMock(IRequest::class),
			'fileService' => $this->fileService,
			'objectService' => $this->createMock(ObjectService::class),
			'rootFolder' => $this->rootFolder,
			'userManager' => $this->createMock(IUserManager::class),
			'eventDispatcher' => $this->createMock(IEventDispatcher::class),
		];

		return FilesControllerFactory::create(...array_merge($args, $extra));
	}//end controller()

	/**
	 * Call one private method of the controller.
	 */
	private function call(FilesController $controller, string $name, array $args): mixed {
		return (new ReflectionMethod(FilesController::class, $name))->invokeArgs($controller, $args);
	}//end call()

	/**
	 * A session signed in as ann.
	 */
	private function signedIn(): IUserSession {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('ann');
		$user->method('getDisplayName')->willReturn('Ann');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return $session;
	}//end signedIn()

	/**
	 * Object file access that lets the caller read the object.
	 */
	private function readableObject(): ObjectFileAccess {
		$access = $this->createMock(ObjectFileAccess::class);
		$access->method('readable')->willReturn(new ObjectEntity());

		return $access;
	}//end readableObject()

	public function testOfficeWithoutTheOfficeServiceAnswersUnavailable(): void {
		$this->fileService->method('getFile')->willReturn($this->createMock(File::class));
		$controller = $this->controller(userSession: $this->signedIn(), objectFileAccess: $this->readableObject());

		$answer = $controller->office('reg', 'schema', 'obj-1', 5);

		$this->assertSame(409, $answer->getStatus());
		$this->assertSame(['error' => 'Nextcloud Office is not available on this instance.'], $answer->getData());
	}//end testOfficeWithoutTheOfficeServiceAnswersUnavailable()

	public function testTheOfficePageWithoutTheOfficeServiceAnswersUnavailable(): void {
		$this->fileService->method('getFile')->willReturn($this->createMock(File::class));
		$controller = $this->controller(userSession: $this->signedIn(), objectFileAccess: $this->readableObject());

		$answer = $controller->officePage('reg', 'schema', 'obj-1', 5);

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(409, $answer->getStatus());
		$this->assertSame(['error' => 'Nextcloud Office is not available on this instance.'], $answer->getData());
	}//end testTheOfficePageWithoutTheOfficeServiceAnswersUnavailable()

	public function testOfficeForAFileTheObjectDoesNotHaveAnswersNotFound(): void {
		$this->fileService->expects($this->once())->method('getFile')->with($this->isInstanceOf(ObjectEntity::class), 5)->willReturn(null);
		$controller = $this->controller(
			userSession: $this->signedIn(),
			objectFileAccess: $this->readableObject(),
			officeSessionService: $this->createMock(OfficeSessionService::class)
		);

		$answer = $controller->office('reg', 'schema', 'obj-1', 5);

		$this->assertSame(404, $answer->getStatus());
		$this->assertSame(['error' => 'Object not found'], $answer->getData());
	}//end testOfficeForAFileTheObjectDoesNotHaveAnswersNotFound()

	public function testTheDigestOfAFileThatDoesNotExistAnswersNotFound(): void {
		$this->fileService->expects($this->once())->method('getFileById')->with(77)->willReturn(null);

		$answer = $this->controller()->verifyDigest(77);

		$this->assertSame(404, $answer->getStatus());
		$this->assertSame(['error' => 'File not found'], $answer->getData());
	}//end testTheDigestOfAFileThatDoesNotExistAnswersNotFound()

	public function testADigestLookupThatFailsAnswersWithoutItsDetail(): void {
		$this->fileService->method('getFileById')->willThrowException(new RuntimeException('SQLSTATE secret detail'));

		$answer = $this->controller()->verifyDigest(77);

		$this->assertSame(500, $answer->getStatus());
		$this->assertStringNotContainsString('secret', (string)json_encode($answer->getData()));
	}//end testADigestLookupThatFailsAnswersWithoutItsDetail()

	public function testAFileFromAUrlWithoutAUrlSourceIsRefusedWith400(): void {
		try {
			$request = $this->createMock(IRequest::class);
			$request->method('getParams')->willReturn(['name' => 'a.pdf', 'source' => ['url' => 'https://example.test/a.pdf']]);
			$posted = new FileUpload(fileName: 'a.pdf', content: '', share: false, tags: []);
			$this->call($this->controller(request: $request), 'addFetchedFile', [new ObjectEntity(), $posted]);
			$this->fail('A URL file without a URL source must be refused.');
		} catch (\Exception $e) {
			$this->assertSame('Creating a file from a URL is not available', $e->getMessage());
			$this->assertSame(400, $e->getCode());
		}
	}//end testAFileFromAUrlWithoutAUrlSourceIsRefusedWith400()

	public function testProvenanceIsAddedNextToTheFilesOwnMetadata(): void {
		$fetched = new FetchedFile(bytes: 'x', sourceUrl: 'https://example.test/a', fetchedAt: '2026-12-07T09:00:00Z', sha256: 'abc');

		$file = $this->call($this->controller(), 'withProvenance', [['id' => 1, 'metadata' => ['title' => 'A']], $fetched]);

		$this->assertSame(
			['title' => 'A', 'sourceUrl' => 'https://example.test/a', 'fetchedAt' => '2026-12-07T09:00:00Z', 'sha256' => 'abc'],
			$file['metadata']
		);
	}//end testProvenanceIsAddedNextToTheFilesOwnMetadata()

	public function testAnUnmanagedFileWithoutAKnownCallerIsRefused(): void {
		$this->rootFolder->expects($this->never())->method('getUserFolder');

		$this->assertTrue($this->call($this->controller(), 'refusesUnmanagedFile', [$this->createMock(File::class), null]));
	}//end testAnUnmanagedFileWithoutAKnownCallerIsRefused()

	public function testAnUnmanagedFileIsRefusedWhenTheCallersFilesCannotBeRead(): void {
		$this->rootFolder->expects($this->once())->method('getUserFolder')->with('ann')->willThrowException(new RuntimeException('no folder'));

		$this->assertTrue(
			$this->call($this->controller(userSession: $this->signedIn()), 'refusesUnmanagedFile', [$this->createMock(File::class), null])
		);
	}//end testAnUnmanagedFileIsRefusedWhenTheCallersFilesCannotBeRead()

	public function testAFileWhoseParentCannotBeReadDoesNotBelongToTheObject(): void {
		$file = $this->createMock(File::class);
		$file->method('getParent')->willThrowException(new NotFoundException('gone'));

		$this->assertFalse($this->call($this->controller(), 'fileBelongsToObject', [$file, new ObjectEntity()]));
	}//end testAFileWhoseParentCannotBeReadDoesNotBelongToTheObject()

	public function testAMovingDocumentStoreAnswers503WithItsError(): void {
		$answer = $this->call($this->controller(), 'refusalAnswer', [new DocumentStoreMoving(registerId: 3)]);

		$this->assertSame(DocumentStoreMoving::STATUS, $answer->getStatus());
		$this->assertSame(['error' => DocumentStoreMoving::ERROR], $answer->getData());
	}//end testAMovingDocumentStoreAnswers503WithItsError()

	public function testAListingRowThatIsNotAFileGetsNoOfficeUrl(): void {
		$office = $this->createMock(OfficeSessionService::class);
		$office->expects($this->once())
			->method('officePageUrl')
			->with(new OfficeFileAddress(register: 'reg', schema: 'schema', objectId: 'obj-1', fileId: 5), 'text/plain')
			->willReturn('/office/5');

		$page = $this->call(
			$this->controller(officeSessionService: $office),
			'withOfficeUrls',
			[new FileObjectRoute(register: 'reg', schema: 'schema', id: 'obj-1'), ['results' => ['junk', ['id' => 5, 'type' => 'text/plain']]]]
		);

		$this->assertSame(['junk', ['id' => 5, 'type' => 'text/plain', 'officeUrl' => '/office/5']], $page['results']);
	}//end testAListingRowThatIsNotAFileGetsNoOfficeUrl()

	public function testWithoutIl10nTheParametersAreFilledIn(): void {
		$this->assertSame('Hello Ann', $this->call($this->controller(), 'translate', ['Hello {name}', ['{name}' => 'Ann']]));
	}//end testWithoutIl10nTheParametersAreFilledIn()
}//end class
