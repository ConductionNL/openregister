<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\FileTextControllerFactory;
use OCA\OpenRegister\Files\Controller\FileTextController;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use OCP\AppFramework\Http;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Files\Db\EntityRelationRedactionReadsInterface;

/**
 * Coverage tests for FileTextController — targets remaining uncovered branches.
 */
class FileTextControllerCoverageTest extends TestCase {

	private FileTextController $controller;

	private IRequest&MockObject $request;

	private TextExtractionService&MockObject $textExtractor;

	private FileService&MockObject $fileService;

	private MockObject $entityRelationMapper;

	private LoggerInterface&MockObject $logger;

	private ManualEntityService&MockObject $manualEntityService;

	private IUserSession&MockObject $userSession;

	private IRootFolder&MockObject $rootFolder;

	private IGroupManager&MockObject $groupManager;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->textExtractor = $this->createMock(TextExtractionService::class);
		$this->fileService = $this->createMock(FileService::class);
		$this->entityRelationMapper = $this->createMockForIntersectionOfInterfaces([EntityRelationMapperInterface::class, EntityRelationRedactionReadsInterface::class]);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->manualEntityService = $this->createMock(ManualEntityService::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->groupManager = $this->createMock(IGroupManager::class);

		$admin = $this->createMock(IUser::class);
		$admin->method('getUID')->willReturn('admin');
		$this->userSession->method('getUser')->willReturn($admin);

		$userFolder = $this->createMock(Folder::class);
		$userFolder->method('getById')->willReturn([$this->createMock(Node::class)]);
		$this->rootFolder->method('getUserFolder')->willReturn($userFolder);
		$this->groupManager->method('isAdmin')->willReturn(true);

		$this->controller = FileTextControllerFactory::create(
			'openregister',
			$this->request,
			$this->textExtractor,
			$this->fileService,
			$this->entityRelationMapper,
			$this->logger,
			$this->manualEntityService,
			$this->userSession,
			$this->rootFolder,
			$this->groupManager
		);
	}//end setUp()

	// =========================================================================
	// bulkExtract — with limit at boundary
	// =========================================================================
	public function testBulkExtractWithExactMaxLimit(): void {
		$this->request->method('getParam')
			->willReturnMap(
				[
					['limit', 100, 500],
				]
			);
		$this->textExtractor->expects($this->once())
			->method('extractPendingFiles')
			->with(500)
			->willReturn(['processed' => 500, 'failed' => 0, 'total' => 500]);

		$result = $this->controller->bulkExtract();

		$this->assertEquals(200, $result->getStatus());
		$data = $result->getData();
		$this->assertTrue($data['success']);
		$this->assertEquals(500, $data['processed']);
	}//end testBulkExtractWithExactMaxLimit()

	public function testBulkExtractWithOverMaxLimit(): void {
		$this->request->method('getParam')
			->willReturnMap(
				[
					['limit', 100, 1000],
				]
			);
		// Should be capped to 500
		$this->textExtractor->expects($this->once())
			->method('extractPendingFiles')
			->with(500)
			->willReturn(['processed' => 200, 'failed' => 0, 'total' => 200]);

		$result = $this->controller->bulkExtract();

		$this->assertEquals(200, $result->getStatus());
	}//end testBulkExtractWithOverMaxLimit()

	// =========================================================================
	// anonymizeFile — file not found
	// =========================================================================
	public function testAnonymizeFileNotFoundReturns404(): void {
		$this->fileService->method('getFileById')
			->with(999)
			->willReturn(null);

		$result = $this->controller->anonymizeFile(999);

		$this->assertEquals(Http::STATUS_NOT_FOUND, $result->getStatus());
		$data = $result->getData();
		$this->assertFalse($data['success']);
		$this->assertEquals('File not found', $data['message']);
	}//end testAnonymizeFileNotFoundReturns404()
}//end class
