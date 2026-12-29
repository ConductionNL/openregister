<?php

declare(strict_types=1);

/**
 * FolderManagementHandler Unit Tests
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 * @author   OpenRegister Team
 * @license  EUPL-1.2
 * @link     https://github.com/OpenRegister/OpenRegister
 */

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use Exception;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderTree;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Tests\Unit\Support\FolderDenialAuditDispatcher;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for FolderManagementHandler
 *
 * Tests folder creation, retrieval, naming, and user resolution for
 * register and object entity folders.
 */
class FolderManagementHandlerTest extends TestCase {
	/** @var FolderManagementHandler */
	/**
	 * @var IUserMountCache&MockObject
	 */
	private IUserMountCache $mountCache;

	/**
	 * @var RegisterFolderRecordsInterface&MockObject
	 */
	private RegisterFolderRecordsInterface $folderRecorder;

	private FolderManagementHandler $handler;

	/** @var IRootFolder&MockObject */
	private IRootFolder $rootFolder;

	/** @var MagicMapper&MockObject */
	private MagicMapper $objectEntityMapper;

	/** @var RegisterMapper&MockObject */
	private RegisterMapper $registerMapper;

	/** @var IUserSession&MockObject */
	private IUserSession $userSession;

	/** @var IGroupManager&MockObject */
	private IGroupManager $groupManager;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	/** @var AuditTrailMapper&MockObject */
	private AuditTrailMapper $auditTrailMapper;

	/** @var IUser&MockObject */
	private IUser $mockUser;

	/** @var Folder&MockObject */
	private Folder $mockUserFolder;

	protected function setUp(): void {
		parent::setUp();

		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->objectEntityMapper = $this->createMock(MagicMapper::class);
		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->userSession = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->auditTrailMapper = $this->createMock(AuditTrailMapper::class);
		$this->mountCache = $this->createMock(IUserMountCache::class);
		$this->folderRecorder = $this->createMock(RegisterFolderRecordsInterface::class);

		// Common mock: user session returns a user
		$this->mockUser = $this->createMock(IUser::class);
		$this->mockUser->method('getUID')->willReturn('openregister');
		$this->userSession->method('getUser')->willReturn($this->mockUser);

		// Common mock: root folder returns a user folder
		$this->mockUserFolder = $this->createMock(Folder::class);
		$this->rootFolder->method('getUserFolder')
			->with('openregister')
			->willReturn($this->mockUserFolder);

		$this->handler = new FolderManagementHandler(
			new FolderManagementHandlerServices(
				new FolderTree($this->rootFolder, $this->mountCache),
				new FolderRecordMappers(
					$this->objectEntityMapper,
					$this->registerMapper,
					$this->folderRecorder
				),
				new FolderCaller($this->userSession, $this->groupManager),
				new FolderSignals(
					$this->logger,
					new FolderDenialAuditDispatcher($this->auditTrailMapper, $this->logger)
				)
			)
		);

		// The openregister account holds every managed folder. It comes from
		// the FileService facade, as in production.
		$systemAccount = $this->createMock(FileService::class);
		$systemAccount->method('getUser')->willReturn($this->mockUser);
		$this->handler->setFileService($systemAccount);
	}

	#[Test]
	public function testASignedInUsersFolderIsMadeInTheOpenRegisterAccountsHome(): void {
		// A signed-in person, not the openregister account.
		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($alice);

		$homes = [];
		$systemHome = $this->createMock(Folder::class);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturnCallback(
			function (string $uid) use (&$homes, $systemHome): Folder {
				$homes[] = $uid;
				return $systemHome;
			}
		);

		$made = $this->createMock(Folder::class);
		$made->method('getId')->willReturn(500);
		$systemHome->method('get')->willThrowException(new NotFoundException());
		$systemHome->method('newFolder')->willReturn($made);

		$handler = new FolderManagementHandler(
			new FolderManagementHandlerServices(
				new FolderTree($root, $this->mountCache),
				new FolderRecordMappers(
					$this->objectEntityMapper,
					$this->registerMapper,
					$this->folderRecorder
				),
				new FolderCaller($session, $this->groupManager),
				new FolderSignals(
					$this->logger,
					new FolderDenialAuditDispatcher($this->auditTrailMapper, $this->logger)
				)
			)
		);
		$fileService = $this->createMock(FileService::class);
		$fileService->method('getUser')->willReturn($this->mockUser);
		// Nothing is handed over or shared back: the folder already has the right owner.
		$fileService->expects($this->never())->method('transferFolderOwnershipIfNeeded');
		$handler->setFileService($fileService);
		$this->groupManager->method('groupExists')->willReturn(true);
		$this->folderRecorder->method('record')->willReturn(true);

		$handler->createRegisterFolderById($this->createRegister(3, 'Intake'), $alice);

		$this->assertNotSame([], $homes);
		$this->assertSame(['openregister'], array_values(array_unique($homes)));
	}

	/**
	 * Helper to create a Register entity with basic properties.
	 */
	private function createRegister(int $id, string $title, ?string $folder = null): Register {
		$register = new Register();
		$reflection = new \ReflectionProperty($register, 'id');
		$reflection->setAccessible(true);
		$reflection->setValue($register, $id);
		$register->setTitle($title);
		$register->setSlug('test-register');
		if ($folder !== null) {
			$register->setFolder($folder);
		}
		return $register;
	}

	/**
	 * Helper to create an ObjectEntity with basic properties.
	 */
	private function createObjectEntity(int $id, string $uuid, ?string $folder = null, ?int $registerId = null): ObjectEntity {
		$object = new ObjectEntity();
		$reflection = new \ReflectionProperty($object, 'id');
		$reflection->setAccessible(true);
		$reflection->setValue($object, $id);
		$object->setUuid($uuid);
		if ($folder !== null) {
			$object->setFolder($folder);
		}
		if ($registerId !== null) {
			$object->setRegister($registerId);
		}
		return $object;
	}

	// =========================================================================
	// getRegisterFolderName tests
	// =========================================================================

	#[Test]
	public function testGetRegisterFolderNameAppendsSuffix(): void {
		$register = $this->createRegister(1, 'Persons');
		$result = $this->handler->getRegisterFolderName($register);
		$this->assertEquals('Persons Register', $result);
	}

	#[Test]
	public function testGetRegisterFolderNameDoesNotDuplicateSuffix(): void {
		$register = $this->createRegister(1, 'Persons Register');
		$result = $this->handler->getRegisterFolderName($register);
		$this->assertEquals('Persons Register', $result);
	}

	#[Test]
	public function testGetRegisterFolderNameHandlesCaseInsensitive(): void {
		$register = $this->createRegister(1, 'My register');
		$result = $this->handler->getRegisterFolderName($register);
		$this->assertEquals('My register', $result);
	}

	#[Test]
	public function testGetRegisterFolderNameWithNullTitle(): void {
		$register = new Register();
		$result = $this->handler->getRegisterFolderName($register);
		$this->assertEquals(' Register', $result);
	}

	// =========================================================================
	// getObjectFolderName tests
	// =========================================================================

	#[Test]
	public function testGetObjectFolderNameReturnsUuid(): void {
		$object = $this->createObjectEntity(1, 'abc-123');
		$result = $this->handler->getObjectFolderName($object);
		$this->assertEquals('abc-123', $result);
	}

	#[Test]
	public function testGetObjectFolderNameReturnsIdWhenNoUuid(): void {
		$object = new ObjectEntity();
		$reflection = new \ReflectionProperty($object, 'id');
		$reflection->setAccessible(true);
		$reflection->setValue($object, 42);

		$result = $this->handler->getObjectFolderName($object);
		$this->assertEquals('42', $result);
	}

	#[Test]
	public function testGetObjectFolderNameReturnsStringWhenStringInput(): void {
		$result = $this->handler->getObjectFolderName('my-uuid-string');
		$this->assertEquals('my-uuid-string', $result);
	}

	// =========================================================================
	// getOpenRegisterUserFolder tests
	// =========================================================================

	#[Test]
	public function testGetOpenRegisterUserFolderReturnsFolder(): void {
		$result = $this->handler->getOpenRegisterUserFolder();
		$this->assertSame($this->mockUserFolder, $result);
	}

	#[Test]
	public function testGetOpenRegisterUserFolderThrowsWhenNoUser(): void {
		// Override: no user in session
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn(null);

		$handler = new FolderManagementHandler(
			new FolderManagementHandlerServices(
				new FolderTree($this->rootFolder, $this->mountCache),
				new FolderRecordMappers(
					$this->objectEntityMapper,
					$this->registerMapper,
					$this->folderRecorder
				),
				new FolderCaller($userSession, $this->groupManager),
				new FolderSignals(
					$this->logger,
					new FolderDenialAuditDispatcher($this->auditTrailMapper, $this->logger)
				)
			)
		);

		$this->expectException(Exception::class);
		$handler->getOpenRegisterUserFolder();
	}

	// =========================================================================
	// getNodeById tests
	// =========================================================================

	#[Test]
	public function testGetNodeByIdReturnsNodeFromUserFolder(): void {
		$mockNode = $this->createMock(Node::class);
		$this->mockUserFolder->method('getById')
			->with(42)
			->willReturn([$mockNode]);

		$result = $this->handler->getNodeById(42);
		$this->assertSame($mockNode, $result);
	}

	#[Test]
	public function testGetNodeByIdFallsBackToRootFolder(): void {
		$this->mockUserFolder->method('getById')
			->with(42)
			->willReturn([]);

		$mockNode = $this->createMock(Node::class);
		$this->rootFolder->method('getById')
			->with(42)
			->willReturn([$mockNode]);

		$result = $this->handler->getNodeById(42);
		$this->assertSame($mockNode, $result);
	}

	#[Test]
	public function testGetNodeByIdReturnsNullWhenNotFound(): void {
		$this->mockUserFolder->method('getById')
			->willReturn([]);

		$this->rootFolder->method('getById')
			->willReturn([]);

		$result = $this->handler->getNodeById(999);
		$this->assertNull($result);
	}

	#[Test]
	public function testGetNodeByIdReturnsNullOnExceptions(): void {
		$this->mockUserFolder->method('getById')
			->willThrowException(new Exception('User folder error'));

		$this->rootFolder->method('getById')
			->willThrowException(new Exception('Root folder error'));

		$result = $this->handler->getNodeById(999);
		$this->assertNull($result);
	}

	// =========================================================================
	// createEntityFolder tests
	// =========================================================================

	#[Test]
	public function testCreateEntityFolderWithRegisterDelegatesToCreateRegisterFolder(): void {
		$register = $this->createRegister(1, 'Test Reg');

		$mockFolder = $this->createMock(Folder::class);
		$mockFolder->method('getId')->willReturn(100);

		// The register has no existing folder, so it will create one
		$this->mockUserFolder->method('get')
			->willThrowException(new NotFoundException());
		$this->mockUserFolder->method('newFolder')
			->willReturn($mockFolder);

		$this->groupManager->method('groupExists')->willReturn(true);
		// The folder id is recorded as bookkeeping, never through RegisterMapper::update().
		$this->folderRecorder->expects($this->once())
			->method('record')
			->willReturn(true);
		$this->registerMapper->expects($this->never())
			->method('update');

		$result = $this->handler->createEntityFolder($register);
		$this->assertNotNull($result);
	}

	#[Test]
	public function testCreateEntityFolderReturnsNullOnException(): void {
		$register = $this->createRegister(1, 'Bad Reg');

		// Force an exception during folder creation
		$this->mockUserFolder->method('get')
			->willThrowException(new Exception('Disk full'));
		$this->mockUserFolder->method('newFolder')
			->willThrowException(new Exception('Disk full'));

		$result = $this->handler->createEntityFolder($register);
		$this->assertNull($result);
	}

	// =========================================================================
	// getRegisterFolderById tests
	// =========================================================================

	#[Test]
	public function testGetRegisterFolderByIdReturnsExistingFolder(): void {
		$register = $this->createRegister(1, 'My Reg', '100');

		$mockFolder = $this->createMock(Folder::class);
		$this->mockUserFolder->method('getById')
			->with(100)
			->willReturn([$mockFolder]);

		$result = $this->handler->getRegisterFolderById($register);
		$this->assertSame($mockFolder, $result);
	}

	#[Test]
	public function testGetRegisterFolderByIdCreatesNewWhenEmpty(): void {
		$register = $this->createRegister(1, 'My Reg', '');

		$mockFolder = $this->createMock(Folder::class);
		$mockFolder->method('getId')->willReturn(200);

		// Will try to create folder
		$this->mockUserFolder->method('get')
			->willReturnCallback(function ($path) use ($mockFolder) {
				if ($path === 'Open Registers') {
					return $mockFolder;
				}
				throw new NotFoundException();
			});
		$this->mockUserFolder->method('newFolder')
			->willReturn($mockFolder);

		// The folder id is recorded as bookkeeping, never through RegisterMapper::update().
		$this->folderRecorder->expects($this->once())
			->method('record')
			->willReturn(true);
		$this->registerMapper->expects($this->never())
			->method('update');

		$result = $this->handler->getRegisterFolderById($register);
		$this->assertNotNull($result);
	}

	#[Test]
	public function testGetRegisterFolderByIdCreatesNewWhenNonNumeric(): void {
		$register = $this->createRegister(1, 'My Reg', '/legacy/path/folder');

		$mockFolder = $this->createMock(Folder::class);
		$mockFolder->method('getId')->willReturn(300);

		$this->mockUserFolder->method('get')
			->willReturnCallback(function ($path) use ($mockFolder) {
				if ($path === 'Open Registers') {
					return $mockFolder;
				}
				throw new NotFoundException();
			});
		$this->mockUserFolder->method('newFolder')
			->willReturn($mockFolder);

		// The folder id is recorded as bookkeeping, never through RegisterMapper::update().
		$this->folderRecorder->expects($this->once())
			->method('record')
			->willReturn(true);
		$this->registerMapper->expects($this->never())
			->method('update');

		$result = $this->handler->getRegisterFolderById($register);
		$this->assertNotNull($result);
	}

	// =========================================================================
	// createFolder / createFolderPath tests
	// =========================================================================

	#[Test]
	public function testCreateFolderReturnsExistingFolder(): void {
		$mockFolder = $this->createMock(Folder::class);

		// Root folder exists
		$this->mockUserFolder->method('get')
			->willReturn($mockFolder);

		$result = $this->handler->createFolder('some/path');
		$this->assertSame($mockFolder, $result);
	}

	// =========================================================================
	// setFileService tests
	// =========================================================================

	#[Test]
	public function testSetFileServiceDoesNotThrow(): void {
		$fileService = $this->createMock(FileService::class);
		$this->handler->setFileService($fileService);

		$this->assertSame($fileService, (new \ReflectionProperty($this->handler, 'fileService'))->getValue($this->handler));
	}

	// =========================================================================
	// DataProvider: folder name variations
	// =========================================================================

	/**
	 * @return array<string, array{string, string}>
	 */
	public static function registerFolderNameProvider(): array {
		return [
			'plain name' => ['Animals', 'Animals Register'],
			'already has register' => ['Animals Register', 'Animals Register'],
			'lowercase register' => ['animals register', 'animals register'],
			'has Register mid-word' => ['Registers Of Things', 'Registers Of Things Register'],
		];
	}

	#[Test]
	#[DataProvider('registerFolderNameProvider')]
	public function testGetRegisterFolderNameVariations(string $title, string $expected): void {
		$register = $this->createRegister(1, $title);
		$result = $this->handler->getRegisterFolderName($register);
		$this->assertEquals($expected, $result);
	}
}
