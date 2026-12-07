<?php

/**
 * An object's folder, subfolders included, through the object's own rule.
 *
 * Driven from the caller: the real controller, the real ObjectFolderBrowser and
 * a REAL PermissionHandler deciding read and update for the acting user. Only
 * storage is faked: ObjectService::find(_rbac: true) answers with the same
 * handler's read verdict, and the object folder is a small tree of mocked nodes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-folder-in-files-browser/specs/file-actions/spec.md#requirement-listing-an-objects-folder-and-its-subfolders-follows-the-objects-read-rule
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Controller;

use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectFolderControllerFactory;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileTarget;
use Exception;
use OCA\OpenRegister\Files\Controller\ObjectFolderController;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\File\FileLockHandler;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Files\Service\File\ObjectFolderBrowser;
use OCA\OpenRegister\Files\Service\File\ObjectFolderResponder;
use OCA\OpenRegister\Files\Service\File\ObjectFolderUploads;
use OCA\OpenRegister\Service\FileService;
use OCA\OpenRegister\Service\Object\FileWriteGuard;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyEntryMatcher;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use OCA\OpenRegister\Service\File\FileRename;

/**
 * List with read, change with update, never outside the object folder.
 *
 * @spec openspec/changes/object-folder-in-files-browser/specs/file-actions/spec.md#requirement-changing-an-objects-folder-and-its-subfolders-follows-the-objects-update-rule
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ObjectFolderControllerTest extends TestCase {

	private const OBJECT_UUID = 'b184fccf-0000-4000-8000-000000000002';

	private const ROOT_PATH = '/openregister/files/Open Registers/Zaken/' . self::OBJECT_UUID;

	private FileService&MockObject $fileService;

	private ObjectService&MockObject $objectService;

	private FileLockHandler&MockObject $locks;

	private IRequest&MockObject $request;

	/**
	 * The params the request carries besides the route.
	 *
	 * @var array<string, string>
	 */
	private array $params = [];

	private Schema $schema;

	private ObjectEntity $object;

	/** The object folder. */
	private Folder&MockObject $root;

	/** `Bijlagen`, a subfolder of the object folder. */
	private Folder&MockObject $sub;

	/** `besluit.pdf`, a file at the top of the object folder. */
	private File&MockObject $topFile;

	/** `brief.txt`, a file in `Bijlagen`. */
	private File&MockObject $subFile;

	protected function setUp(): void {
		parent::setUp();

		// Handlers read and update; readers only read; everyone else nothing.
		$this->schema = new Schema();
		$this->schema->setId(35);
		$this->schema->setTitle('Zaak');
		$this->schema->setAuthorization([
			'create' => ['behandelaars'],
			'read' => ['behandelaars', 'vergunningen'],
			'update' => ['behandelaars'],
		]);

		$this->object = new ObjectEntity();
		$this->object->setUuid(self::OBJECT_UUID);
		$this->object->setRegister('20');
		$this->object->setSchema('35');
		$this->object->setOwner('intake');

		$this->root = $this->folder(id: 100, path: self::ROOT_PATH, name: self::OBJECT_UUID);
		$this->sub = $this->folder(id: 200, path: self::ROOT_PATH . '/Bijlagen', name: 'Bijlagen');
		$this->topFile = $this->file(id: 101, path: self::ROOT_PATH . '/besluit.pdf', name: 'besluit.pdf');
		$this->subFile = $this->file(id: 201, path: self::ROOT_PATH . '/Bijlagen/brief.txt', name: 'brief.txt');

		$this->root->method('getDirectoryListing')->willReturn([$this->topFile, $this->sub]);
		$this->sub->method('getDirectoryListing')->willReturn([$this->subFile]);
		$this->sub->method('getParent')->willReturn($this->root);
		$this->topFile->method('getParent')->willReturn($this->root);
		$this->subFile->method('getParent')->willReturn($this->sub);
		$this->root->method('get')->willReturnCallback(
			function (string $path) {
				return match ($path) {
					'Bijlagen' => $this->sub,
					'besluit.pdf' => $this->topFile,
					default => throw new NotFoundException($path),
				};
			}
		);
		$this->root->method('nodeExists')->willReturnCallback(
			static fn (string $name): bool => in_array($name, ['Bijlagen', 'besluit.pdf'], true)
		);
		$this->sub->method('nodeExists')->willReturnCallback(static fn (string $name): bool => $name === 'brief.txt');
		$this->root->method('getFirstNodeById')->willReturnCallback(
			function (int $nodeId) {
				return match ($nodeId) {
					101 => $this->topFile,
					200 => $this->sub,
					201 => $this->subFile,
					default => null,
				};
			}
		);

		$this->locks = $this->createMock(FileLockHandler::class);

		$this->fileService = $this->createMock(FileService::class);
		$this->fileService->method('getObjectFolder')->willReturn($this->root);
		$this->fileService->method('getLockHandler')->willReturn($this->locks);

		$this->objectService = $this->createMock(ObjectService::class);

		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => $this->params[$key] ?? $default
		);
	}//end setUp()

	/**
	 * Make the request carry these params besides the route.
	 *
	 * @param array<string, string>  $params     The params.
	 * @param ObjectFolderController $controller The controller that reads them.
	 *
	 * @return ObjectFolderController The same controller.
	 */
	private function asking(array $params, ObjectFolderController $controller): ObjectFolderController {
		$this->params = $params;
		return $controller;
	}//end asking()

	/**
	 * A mocked folder.
	 *
	 * @param int    $id   Its id.
	 * @param string $path Its absolute path.
	 * @param string $name Its name.
	 *
	 * @return Folder&MockObject
	 */
	private function folder(int $id, string $path, string $name): Folder&MockObject {
		$folder = $this->createMock(Folder::class);
		$folder->method('getId')->willReturn($id);
		$folder->method('getPath')->willReturn($path);
		$folder->method('getName')->willReturn($name);
		$folder->method('getMimetype')->willReturn('httpd/unix-directory');
		$folder->method('getSize')->willReturn(12);
		$folder->method('getMTime')->willReturn(1760000000);

		return $folder;
	}//end folder()

	/**
	 * A mocked file.
	 *
	 * @param int    $id   Its id.
	 * @param string $path Its absolute path.
	 * @param string $name Its name.
	 *
	 * @return File&MockObject
	 */
	private function file(int $id, string $path, string $name): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getPath')->willReturn($path);
		$file->method('getName')->willReturn($name);
		$file->method('getMimetype')->willReturn('text/plain');
		$file->method('getSize')->willReturn(6);
		$file->method('getMTime')->willReturn(1760000001);

		return $file;
	}//end file()

	/**
	 * The controller, acting as a user in the given groups.
	 *
	 * @param string        $uid    The acting user.
	 * @param array<string> $groups Their groups.
	 *
	 * @return ObjectFolderController
	 */
	private function controllerAs(string $uid, array $groups): ObjectFolderController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);

		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$userManager = $this->createMock(IUserManager::class);
		$userManager->method('get')->willReturn($user);

		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroupIds')->willReturn($groups);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willReturn(false);
		$appConfig->method('getValueString')->willReturn(DenyEnforcementMode::MODE_ENFORCING);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn($this->schema);

		$logger = new NullLogger();
		$permissionHandler = \OCA\OpenRegister\Tests\Unit\Service\Object\Support\PermissionHandlerFactory::create(
			$userSession,
			$userManager,
			$groupManager,
			$schemaMapper,
			$this->createMock(MagicMapper::class),
			$this->createMock(ConditionMatcher::class),
			$appConfig,
			$logger,
			$this->createMock(ContainerInterface::class),
			null,
			null,
			null,
			new DenyResolver(new DenyEntryMatcher()),
			new DenyEnforcementMode($appConfig, $logger)
		);

		// An object read under RBAC answers with the handler's read verdict.
		$object = $this->object;
		$schema = $this->schema;
		$this->objectService->method('find')->willReturnCallback(
			static function () use ($permissionHandler, $schema, $object): ObjectEntity {
				$mayRead = $permissionHandler->hasPermission(
					ask: (new PermissionAsk(schema: $schema, action: 'read'))
						->askedBy(userId: null, objectOwner: $object->getOwner())
						->about(object: $object, register: null),
					_rbac: true
				);
				if ($mayRead === false) {
					throw new NotAuthorizedException('Not readable');
				}

				return $object;
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$browser = new ObjectFolderBrowser(fileService: $this->fileService, malwareCheck: new \OCA\OpenRegister\Tests\Unit\Service\File\PassingUploadMalwareCheck());

		return ObjectFolderControllerFactory::create(
			$this->request,
			new ObjectFileAccess(
				objectService: $this->objectService,
				permissionHandler: $permissionHandler,
				schemaMapper: $schemaMapper
			),
			$browser,
			new ObjectFolderUploads(browser: $browser),
			new ObjectFolderResponder(l10n: $l10n, logger: $logger),
			new FileWriteGuard()
		);
	}//end controllerAs()

	/**
	 * The entry names of a listing.
	 *
	 * @param array<string, mixed> $data The listing.
	 *
	 * @return list<string>
	 */
	private function names(array $data): array {
		return array_map(static fn (array $entry): string => $entry['name'], $data['entries']);
	}//end names()

	public function testAReaderListsTheObjectFolderWithItsSubfolder(): void {
		$response = $this->controllerAs('bea', ['vergunningen'])
			->index(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(['besluit.pdf', 'Bijlagen'], $this->names($data));
		$this->assertSame('folder', $data['entries'][1]['type']);
		$this->assertSame('file', $data['entries'][0]['type']);
		$this->assertSame('', $data['path']);
		$this->assertSame(100, $data['folderId']);
		$this->assertFalse($data['canChange'], 'a reader without update may not change the folder');
	}//end testAReaderListsTheObjectFolderWithItsSubfolder()

	public function testAReaderListsASubfolder(): void {
		$response = $this->asking(['path' => 'Bijlagen'], $this->controllerAs('bea', ['vergunningen']))
			->index(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(200, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(['brief.txt'], $this->names($data));
		$this->assertSame('Bijlagen/brief.txt', $data['entries'][0]['path']);
		$this->assertSame(201, $data['entries'][0]['id']);
		$this->assertSame('Bijlagen', $data['path']);
	}//end testAReaderListsASubfolder()

	public function testAHandlerMayChangeTheFolder(): void {
		$response = $this->controllerAs('henk', ['behandelaars'])
			->index(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(200, $response->getStatus());
		$this->assertTrue($response->getData()['canChange']);
	}//end testAHandlerMayChangeTheFolder()

	public function testAPersonWhoMayNotReadGets404AndNoListing(): void {
		$this->fileService->expects($this->never())->method('getObjectFolder');

		$response = $this->asking(['path' => 'Bijlagen'], $this->controllerAs('gewoon', []))
			->index(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(404, $response->getStatus());
		$this->assertArrayNotHasKey('entries', $response->getData());
	}//end testAPersonWhoMayNotReadGets404AndNoListing()

	/**
	 * @return array<string, array{string}>
	 */
	public static function escapingPaths(): array {
		return [
			'parent' => ['..'],
			'parent of another object' => ['../c184fccf-0000-4000-8000-000000000003'],
			'back up from a subfolder' => ['Bijlagen/../..'],
			'dot' => ['./Bijlagen'],
			'double slash' => ['Bijlagen//x'],
			'backslash' => ['Bijlagen\\..'],
		];
	}//end escapingPaths()

	#[DataProvider('escapingPaths')]
	public function testAPathThatCouldLeaveTheFolderIs400BeforeAnyLookup(string $path): void {
		$this->root->expects($this->never())->method('get');

		$response = $this->asking(['path' => $path], $this->controllerAs('bea', ['vergunningen']))
			->index(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(400, $response->getStatus());
	}//end testAPathThatCouldLeaveTheFolderIs400BeforeAnyLookup()

	public function testAPathToAFileOrNothingIs404(): void {
		$controller = $this->controllerAs('bea', ['vergunningen']);

		$this->assertSame(404, $this->asking(['path' => 'besluit.pdf'], $controller)->index(register: '20', schema: '35', id: self::OBJECT_UUID)->getStatus());
		$this->assertSame(404, $this->asking(['path' => 'Nergens'], $controller)->index(register: '20', schema: '35', id: self::OBJECT_UUID)->getStatus());
	}//end testAPathToAFileOrNothingIs404()

	public function testAHandlerCreatesASubfolder(): void {
		$created = $this->folder(id: 300, path: self::ROOT_PATH . '/Bijlagen/Stukken', name: 'Stukken');
		$this->sub->expects($this->once())->method('newFolder')->with('Stukken')->willReturn($created);

		$response = $this->asking(['name' => ' Stukken ', 'path' => 'Bijlagen'], $this->controllerAs('henk', ['behandelaars']))
			->create(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('Bijlagen/Stukken', $response->getData()['path']);
		$this->assertSame('folder', $response->getData()['type']);
	}//end testAHandlerCreatesASubfolder()

	public function testAReaderMayNotCreateAFolder(): void {
		$this->root->expects($this->never())->method('newFolder');

		$response = $this->asking(['name' => 'Stukken'], $this->controllerAs('bea', ['vergunningen']))
			->create(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(403, $response->getStatus());
	}//end testAReaderMayNotCreateAFolder()

	public function testAPersonWhoMayNotReadGets404OnCreate(): void {
		$this->root->expects($this->never())->method('newFolder');

		$response = $this->asking(['name' => 'Stukken'], $this->controllerAs('gewoon', []))
			->create(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(404, $response->getStatus());
	}//end testAPersonWhoMayNotReadGets404OnCreate()

	public function testATakenNameIs409(): void {
		$this->root->expects($this->never())->method('newFolder');

		$response = $this->asking(['name' => 'Bijlagen'], $this->controllerAs('henk', ['behandelaars']))
			->create(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(409, $response->getStatus());
	}//end testATakenNameIs409()

	/**
	 * @return array<string, array{string}>
	 */
	public static function badNames(): array {
		return [
			'empty' => [''],
			'dot dot' => ['..'],
			'slash' => ['a/b'],
			'colon' => ['a:b'],
		];
	}//end badNames()

	#[DataProvider('badNames')]
	public function testANameThatIsNotOneSegmentIs400(string $name): void {
		$this->root->expects($this->never())->method('newFolder');

		$response = $this->asking(['name' => $name], $this->controllerAs('henk', ['behandelaars']))
			->create(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(400, $response->getStatus());
	}//end testANameThatIsNotOneSegmentIs400()

	/**
	 * @return array<string, array{string, string, mixed}>
	 */
	public static function nonStringParams(): array {
		return [
			'index, int path' => ['index', 'path', 5],
			'index, bool path' => ['index', 'path', true],
			'index, array path' => ['index', 'path', ['Bijlagen']],
			'create, int name' => ['create', 'name', 7],
			'create, array name' => ['create', 'name', ['Stukken']],
			'create, bool path' => ['create', 'path', false],
			'upload, array path' => ['upload', 'path', ['Bijlagen']],
			'rename, int name' => ['rename', 'name', 42],
			'rename, array name' => ['rename', 'name', ['x']],
		];
	}//end nonStringParams()

	/**
	 * A non-string name or path is refused with 400 before the access check, so even someone
	 * who may not read the object gets 400, and nothing is written.
	 */
	#[DataProvider('nonStringParams')]
	public function testANonStringNameOrPathIs400BeforeTheAccessCheck(string $action, string $param, mixed $value): void {
		$this->fileService->expects($this->never())->method('getObjectFolder');
		$this->root->expects($this->never())->method('newFolder');

		$params = ['name' => 'Stukken', 'path' => ''];
		$params[$param] = $value;
		$controller = $this->asking($params, $this->controllerAs('gewoon', []));

		$response = match ($action) {
			'index' => $controller->index(register: '20', schema: '35', id: self::OBJECT_UUID),
			'create' => $controller->create(register: '20', schema: '35', id: self::OBJECT_UUID),
			'upload' => $controller->upload(register: '20', schema: '35', id: self::OBJECT_UUID),
			'rename' => $controller->rename(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 200),
		};

		$this->assertSame(400, $response->getStatus());
	}//end testANonStringNameOrPathIs400BeforeTheAccessCheck()

	public function testANullPathListsTheObjectFolderRoot(): void {
		$response = $this->asking(['path' => null], $this->controllerAs('bea', ['vergunningen']))
			->index(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(200, $response->getStatus());
	}//end testANullPathListsTheObjectFolderRoot()

	public function testAHandlerRenamesASubfolderInPlace(): void {
		$moved = $this->folder(id: 200, path: self::ROOT_PATH . '/Stukken', name: 'Stukken');
		$this->sub->expects($this->once())->method('move')->with(self::ROOT_PATH . '/Stukken')->willReturn($moved);

		$response = $this->asking(['name' => 'Stukken'], $this->controllerAs('henk', ['behandelaars']))
			->rename(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 200);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('Stukken', $response->getData()['path']);
	}//end testAHandlerRenamesASubfolderInPlace()

	public function testAFileInASubfolderIsRenamedThroughTheFilePipeline(): void {
		$renamed = $this->file(id: 201, path: self::ROOT_PATH . '/Bijlagen/antwoord.txt', name: 'antwoord.txt');
		$this->fileService->expects($this->once())->method('renameAttachedFile')
			->with(new FileRename($this->object, 201, 'antwoord.txt'))
			->willReturn($renamed);

		$response = $this->asking(['name' => 'antwoord.txt'], $this->controllerAs('henk', ['behandelaars']))
			->rename(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 201);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('Bijlagen/antwoord.txt', $response->getData()['path']);
	}//end testAFileInASubfolderIsRenamedThroughTheFilePipeline()

	public function testRenamingToATakenNameIs409(): void {
		$this->fileService->expects($this->never())->method('renameAttachedFile');

		$response = $this->asking(['name' => 'Bijlagen'], $this->controllerAs('henk', ['behandelaars']))
			->rename(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 101);

		$this->assertSame(409, $response->getStatus());
	}//end testRenamingToATakenNameIs409()

	public function testANodeOfAnotherObjectIs404(): void {
		$this->fileService->expects($this->never())->method('renameAttachedFile');
		$this->fileService->expects($this->never())->method('deleteFile');
		$controller = $this->controllerAs('henk', ['behandelaars']);

		$this->assertSame(404, $this->asking(['name' => 'x'], $controller)->rename(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 999)->getStatus());
		$this->assertSame(404, $controller->destroy(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 999)->getStatus());
	}//end testANodeOfAnotherObjectIs404()

	public function testTheObjectFolderItselfIsNotANodeOfThisApi(): void {
		$this->root->expects($this->never())->method('delete');
		$this->root->expects($this->never())->method('move');
		$controller = $this->controllerAs('henk', ['behandelaars']);

		$this->assertSame(404, $this->asking(['name' => 'x'], $controller)->rename(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 100)->getStatus());
		$this->assertSame(404, $controller->destroy(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 100)->getStatus());
	}//end testTheObjectFolderItselfIsNotANodeOfThisApi()

	public function testAReaderMayNotRenameOrDelete(): void {
		$this->sub->expects($this->never())->method('move');
		$this->sub->expects($this->never())->method('delete');
		$controller = $this->controllerAs('bea', ['vergunningen']);

		$this->assertSame(403, $this->asking(['name' => 'x'], $controller)->rename(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 200)->getStatus());
		$this->assertSame(403, $controller->destroy(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 200)->getStatus());
	}//end testAReaderMayNotRenameOrDelete()

	public function testAHandlerDeletesASubfolder(): void {
		$this->sub->expects($this->once())->method('delete');

		$response = $this->controllerAs('henk', ['behandelaars'])
			->destroy(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 200);

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['deleted' => true], $response->getData());
	}//end testAHandlerDeletesASubfolder()

	public function testAFolderHoldingAFileLockedBySomeoneElseIsNotDeleted(): void {
		$this->locks->method('assertCanModify')->willThrowException(new Exception('File is locked by anna'));
		$this->sub->expects($this->never())->method('delete');

		$response = $this->controllerAs('henk', ['behandelaars'])
			->destroy(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 200);

		$this->assertSame(409, $response->getStatus());
	}//end testAFolderHoldingAFileLockedBySomeoneElseIsNotDeleted()

	public function testAFileIsDeletedThroughTheFilePipeline(): void {
		$this->fileService->expects($this->once())->method('deleteFile')
			->with($this->subFile, $this->object)
			->willReturn(true);

		$response = $this->controllerAs('henk', ['behandelaars'])
			->destroy(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 201);

		$this->assertSame(200, $response->getStatus());
	}//end testAFileIsDeletedThroughTheFilePipeline()

	/**
	 * Make the request carry one uploaded file under `files[]`.
	 *
	 * @param string $name    The file name.
	 * @param string $content Its bytes.
	 *
	 * @return void
	 */
	private function uploading(string $name, string $content): void {
		$tmp = tempnam(sys_get_temp_dir(), 'orfolder');
		file_put_contents($tmp, $content);
		$this->request->method('getUploadedFile')->willReturnCallback(
			static fn (string $field): ?array => $field === 'files'
				? ['name' => [$name], 'tmp_name' => [$tmp], 'error' => [UPLOAD_ERR_OK]]
				: null
		);
	}//end uploading()

	public function testAHandlerUploadsIntoASubfolderThroughTheUploadPipeline(): void {
		$this->uploading(name: 'nota.txt', content: 'aGFsbG8=');
		$stored = $this->file(id: 202, path: self::ROOT_PATH . '/Bijlagen/nota.txt', name: 'nota.txt');
		$this->fileService->expects($this->once())->method('addFile')
			->with(
				$this->callback(fn (FileTarget $target): bool => $target->object === $this->object),
				$this->callback(fn (FileUpload $upload): bool => $upload->fileName === 'Bijlagen/nota.txt' && $this->callback(static fn ($content): bool => is_resource($content) === true && stream_get_contents($content) === 'aGFsbG8=')->evaluate($upload->content, '', true))
			)
			->willReturn($stored);

		$response = $this->asking(['path' => 'Bijlagen'], $this->controllerAs('henk', ['behandelaars']))
			->upload(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('Bijlagen/nota.txt', $response->getData()['stored'][0]['path']);
	}//end testAHandlerUploadsIntoASubfolderThroughTheUploadPipeline()

	public function testAnUploadOverATakenNameIs409(): void {
		$this->uploading(name: 'brief.txt', content: 'x');
		$this->fileService->expects($this->never())->method('addFile');

		$response = $this->asking(['path' => 'Bijlagen'], $this->controllerAs('henk', ['behandelaars']))
			->upload(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('brief.txt', $response->getData()['rejected'][0]['name']);
	}//end testAnUploadOverATakenNameIs409()

	public function testAReaderMayNotUpload(): void {
		$this->uploading(name: 'nota.txt', content: 'x');
		$this->fileService->expects($this->never())->method('addFile');

		$response = $this->asking(['path' => 'Bijlagen'], $this->controllerAs('bea', ['vergunningen']))
			->upload(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(403, $response->getStatus());
	}//end testAReaderMayNotUpload()

	public function testAnUploadWithNoFileIs400(): void {
		$this->fileService->expects($this->never())->method('addFile');

		$response = $this->controllerAs('henk', ['behandelaars'])
			->upload(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(400, $response->getStatus());
	}//end testAnUploadWithNoFileIs400()

	/**
	 * Every change to the folder of a frozen or archived object is a 409 naming the state, and nothing is touched.
	 *
	 * @param string               $state  `frozen` or `archived`.
	 * @param array<string, mixed> $marker The marker the object carries.
	 *
	 * @return void
	 */
	#[DataProvider('markedObjects')]
	public function testEveryChangeOnAFrozenOrArchivedObjectIs409(string $state, array $marker): void {
		if ($state === 'frozen') {
			$this->object->setFrozen($marker);
		} else {
			$this->object->setArchived($marker);
		}

		$this->fileService->expects($this->never())->method('getObjectFolder');
		$this->fileService->expects($this->never())->method('addFile');
		$this->uploading(name: 'nota.txt', content: 'x');

		$controller = $this->controllerAs('henk', ['behandelaars']);
		$responses = [
			$this->asking(['name' => 'Stukken'], $controller)->create(register: '20', schema: '35', id: self::OBJECT_UUID),
			$this->asking(['path' => 'Bijlagen'], $controller)->upload(register: '20', schema: '35', id: self::OBJECT_UUID),
			$this->asking(['name' => 'nieuw.txt'], $controller)->rename(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 201),
			$controller->destroy(register: '20', schema: '35', id: self::OBJECT_UUID, nodeId: 201),
		];

		foreach ($responses as $response) {
			$this->assertSame(409, $response->getStatus());
			$this->assertSame($state, $response->getData()['state']);
			$this->assertSame('alice', $response->getData()['by']);
			$this->assertSame('2026-10-01T09:00:00+00:00', $response->getData()['at']);
			$this->assertSame('case closed', $response->getData()['reason']);
		}
	}//end testEveryChangeOnAFrozenOrArchivedObjectIs409()

	/**
	 * The markers a frozen and an archived object carry.
	 *
	 * @return array<string, array{string, array<string, mixed>}>
	 */
	public static function markedObjects(): array {
		$marker = ['by' => 'alice', 'at' => '2026-10-01T09:00:00+00:00', 'reason' => 'case closed'];

		return [
			'frozen' => ['frozen', $marker],
			'archived' => ['archived', $marker],
		];
	}//end markedObjects()

	/**
	 * Reading the folder of a frozen object is not a write and still works.
	 *
	 * @return void
	 */
	public function testAFrozenObjectsFolderCanStillBeListed(): void {
		$this->object->setFrozen(['by' => 'alice', 'at' => '2026-10-01T09:00:00+00:00']);

		$response = $this->controllerAs('henk', ['behandelaars'])
			->index(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(200, $response->getStatus());
	}//end testAFrozenObjectsFolderCanStillBeListed()

	/**
	 * A caller without update learns nothing of the state: 403, not 409.
	 *
	 * @return void
	 */
	public function testAReaderOfAFrozenObjectStillGets403(): void {
		$this->object->setFrozen(['by' => 'alice']);

		$response = $this->asking(['name' => 'Stukken'], $this->controllerAs('bea', ['vergunningen']))
			->create(register: '20', schema: '35', id: self::OBJECT_UUID);

		$this->assertSame(403, $response->getStatus());
	}//end testAReaderOfAFrozenObjectStillGets403()
}//end class
