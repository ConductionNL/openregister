<?php

/**
 * The FileService facade: what it decides itself, and that each delegation reaches its handler.
 *
 * FileService is mostly a front for its handlers. The handler behaviour is tested on the
 * handlers; this test pins the facade's own rules (argument shapes of the published contract,
 * the share-link refusals, the file-by-id lookup order, the shared-files filter, the folder
 * re-validation cache, the tag filter, the download headers, the anonymisation options) and
 * that every one-line delegation passes its arguments through unchanged.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Exception\FolderAccessDeniedException;
use OCA\OpenRegister\Files\Service\File\FileAuditHandlerInterface;
use OCA\OpenRegister\Files\Service\File\FileOwnershipHandlerInterface;
use OCA\OpenRegister\Files\Service\File\FileSharingHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\ShareLinkUrlInterface;
use OCA\OpenRegister\Kernel\Contracts\DocumentProcessingHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\StructurePreservation;
use OCA\OpenRegister\Kernel\Contracts\TaggingHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFolderOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\WordReplacementRequest;
use OCA\OpenRegister\Service\Anonymisation\RedactionReviewGate;
use OCA\OpenRegister\Service\File\CreateFileHandler;
use OCA\OpenRegister\Service\File\DeleteFileHandler;
use OCA\OpenRegister\Service\File\DocumentAnonymization;
use OCA\OpenRegister\Service\File\FileBatchHandler;
use OCA\OpenRegister\Service\File\FileFormattingHandler;
use OCA\OpenRegister\Service\File\FileListOptions;
use OCA\OpenRegister\Service\File\FileLockHandler;
use OCA\OpenRegister\Service\File\FileMetadataChange;
use OCA\OpenRegister\Service\File\FileOverwrite;
use OCA\OpenRegister\Service\File\FilePublishingHandler;
use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\File\FileValidationHandler;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterFolderRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FolderAccessCheck;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\FolderManagementHandlerServices;
use OCA\OpenRegister\Service\File\FolderSignals;
use OCA\OpenRegister\Service\File\FolderCaller;
use OCA\OpenRegister\Service\File\FolderRecordMappers;
use OCA\OpenRegister\Service\File\FolderTree;
use OCA\OpenRegister\Service\File\ReadFileHandler;
use OCA\OpenRegister\Service\File\ShareLinkRequest;
use OCA\OpenRegister\Service\File\UpdateFileHandler;
use OCA\OpenRegister\Service\FileService;
use OCP\Files\File;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Files\Config\ICachedMountFileInfo;
use OCP\Files\Config\IUserMountCache;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionProperty;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\FileService::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\File::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\StructurePreservation::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\DocumentAnonymisationRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\DocumentAnonymization::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileListOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileMetadataChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileUpload::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFolderOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\ShareLinkRequest::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ContentDisposition::class)]
#[UsesClass(\OCA\OpenRegister\Exception\FolderAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\WordReplacementRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FileOverwrite::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\FolderAccessCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderManagementHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\StatisticsScope::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderManagementHandlerServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderCaller::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderRecordMappers::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\FolderTree::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\EntityFolderRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\FolderBindActor::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\FolderBindGuard::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\FolderPathCreator::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ManagedFolderCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\ManagedFolderPaths::class)]
final class FileServiceFacadeTest extends TestCase {

	/**
	 * The service under test, built without its constructor.
	 *
	 * @var FileService
	 */
	private FileService $service;

	/**
	 * The doubles placed on the service, by property name.
	 *
	 * @var array<string, MockObject>
	 */
	private array $doubles = [];

	/**
	 * Build a FileService whose every collaborator is a double.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->service = (new ReflectionClass(FileService::class))->newInstanceWithoutConstructor();

		$types = [
			'logger' => LoggerInterface::class,
			'rootFolder' => IRootFolder::class,
			'shareUrls' => ShareLinkUrlInterface::class,
			'userSession' => IUserSession::class,
			'fileValidationHandler' => FileValidationHandler::class,
			'folderManagementHandler' => FolderManagementHandler::class,
			'fileOwnershipHandler' => FileOwnershipHandlerInterface::class,
			'fileSharingHandler' => FileSharingHandlerInterface::class,
			'createFileHandler' => CreateFileHandler::class,
			'readFileHandler' => ReadFileHandler::class,
			'updateFileHandler' => UpdateFileHandler::class,
			'deleteFileHandler' => DeleteFileHandler::class,
			'taggingHandler' => TaggingHandlerInterface::class,
			'fileFormattingHandler' => FileFormattingHandler::class,
			'documentProcessingHandler' => DocumentProcessingHandlerInterface::class,
			'filePublishingHandler' => FilePublishingHandler::class,
			'fileLockHandler' => FileLockHandler::class,
			'fileBatchHandler' => FileBatchHandler::class,
			'fileAuditHandler' => FileAuditHandlerInterface::class,
		];

		foreach ($types as $name => $type) {
			$this->doubles[$name] = $this->createMock($type);
			$this->setProperty(name: $name, value: $this->doubles[$name]);
		}

		$this->setProperty(name: 'reviewGate', value: null);
	}//end setUp()

	/**
	 * Set a private property of the service.
	 *
	 * @param string $name The property.
	 * @param mixed $value The value.
	 *
	 * @return void
	 */
	private function setProperty(string $name, mixed $value): void {
		(new ReflectionProperty(FileService::class, $name))->setValue($this->service, $value);
	}//end setProperty()

	/**
	 * Read a private property of the service.
	 *
	 * @param string $name The property.
	 *
	 * @return mixed The value.
	 */
	private function getProperty(string $name): mixed {
		return (new ReflectionProperty(FileService::class, $name))->getValue($this->service);
	}//end getProperty()

	/**
	 * A double of one collaborator.
	 *
	 * @param string $name The property it sits on.
	 *
	 * @return MockObject The double.
	 */
	private function double(string $name): MockObject {
		return $this->doubles[$name];
	}//end double()

	/**
	 * An object with a uuid and an id.
	 *
	 * @param string|null $uuid The uuid.
	 * @param int|null $id The id.
	 *
	 * @return ObjectEntity The object.
	 */
	private function object(?string $uuid = 'obj-uuid', ?int $id = 5): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		if ($id !== null) {
			$object->setId($id);
		}

		return $object;
	}//end object()

	// ---------------------------------------------------------------- paths

	/**
	 * A path is trimmed, url-decoded and reduced to its last segment for the name.
	 *
	 * @return void
	 */
	public function testExtractFileNameFromPathStripsFolderPrefixAndDecodes(): void {
		$this->assertSame(
			['cleanPath' => '8010/my file.pdf', 'fileName' => 'my file.pdf'],
			$this->service->extractFileNameFromPath('/8010/my%20file.pdf/')
		);
		$this->assertSame(
			['cleanPath' => 'plain.txt', 'fileName' => 'plain.txt'],
			$this->service->extractFileNameFromPath('plain.txt')
		);
	}//end testExtractFileNameFromPathStripsFolderPrefixAndDecodes()

	// -------------------------------------------------------------- folders

	/**
	 * A register gets its register folder, shared with the current user.
	 *
	 * @return void
	 */
	public function testCreateEntityFolderForARegister(): void {
		$user = $this->createMock(IUser::class);
		$folder = $this->createMock(Folder::class);
		$register = new Register();

		$this->double('fileOwnershipHandler')->method('getCurrentUser')->willReturn($user);
		$this->double('folderManagementHandler')->expects($this->once())
			->method('createRegisterFolderById')->with($register, $user)->willReturn($folder);

		$this->assertSame($folder, $this->service->createEntityFolder($register));
	}//end testCreateEntityFolderForARegister()

	/**
	 * An object gets its object folder, with the current user in the options.
	 *
	 * @return void
	 */
	public function testCreateEntityFolderForAnObject(): void {
		$user = $this->createMock(IUser::class);
		$folder = $this->createMock(Folder::class);
		$object = $this->object();

		$this->double('fileOwnershipHandler')->method('getCurrentUser')->willReturn($user);
		$this->double('folderManagementHandler')->expects($this->once())
			->method('createObjectFolderById')
			->with(
				$object,
				$this->callback(static fn (ObjectFolderOptions $options): bool => $options->currentUser === $user)
			)
			->willReturn($folder);

		$this->assertSame($folder, $this->service->createEntityFolder($object));
	}//end testCreateEntityFolderForAnObject()

	/**
	 * An access denial is not swallowed: the controller answers it with a 403.
	 *
	 * @return void
	 */
	public function testCreateEntityFolderRethrowsAnAccessDenial(): void {
		$this->double('folderManagementHandler')->method('createObjectFolderById')
			->willThrowException(new FolderAccessDeniedException('42'));

		$this->expectException(FolderAccessDeniedException::class);
		$this->service->createEntityFolder($this->object());
	}//end testCreateEntityFolderRethrowsAnAccessDenial()

	/**
	 * Any other failure degrades to null and is logged as an error.
	 *
	 * @return void
	 */
	public function testCreateEntityFolderDegradesOtherFailuresToNull(): void {
		$this->double('folderManagementHandler')->method('createRegisterFolderById')
			->willThrowException(new Exception('disk full'));
		$this->double('logger')->expects($this->once())->method('error')
			->with($this->stringContains('Failed to create folder'), $this->callback(static fn (array $c): bool => $c['message'] === 'disk full'));

		$this->assertNull($this->service->createEntityFolder(new Register()));
	}//end testCreateEntityFolderDegradesOtherFailuresToNull()

	/**
	 * A register whose folder cannot be reached is an error, not an empty list.
	 *
	 * @return void
	 */
	public function testGetFilesForARegisterWithoutFolderThrows(): void {
		$register = new Register();
		$register->setId(9);
		$this->double('folderManagementHandler')->method('getRegisterFolderById')->willReturn(null);

		$this->expectExceptionMessage('Cannot access folder for entity 9');
		$this->service->getFilesForEntity($register, false);
	}//end testGetFilesForARegisterWithoutFolderThrows()

	/**
	 * A register's folder listing is returned as a list.
	 *
	 * @return void
	 */
	public function testGetFilesForARegisterListsItsFolder(): void {
		$a = $this->createMock(File::class);
		$b = $this->createMock(File::class);
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn([3 => $a, 7 => $b]);
		$this->double('folderManagementHandler')->method('getRegisterFolderById')->willReturn($folder);

		$this->assertSame([$a, $b], $this->service->getFilesForEntity(new Register(), null));
	}//end testGetFilesForARegisterListsItsFolder()

	/**
	 * Shared-only keeps the files that carry a share, after the readability check.
	 *
	 * @return void
	 */
	public function testGetFilesForAnObjectSharedOnlyKeepsSharedFiles(): void {
		$shared = $this->createMock(File::class);
		$private = $this->createMock(File::class);
		$folder = $this->createMock(Folder::class);
		$folder->method('getDirectoryListing')->willReturn([$private, $shared]);
		$this->double('folderManagementHandler')->method('getObjectFolder')->willReturn($folder);
		$this->double('fileValidationHandler')->expects($this->exactly(2))->method('checkOwnership');
		$this->double('fileSharingHandler')->method('findShares')->willReturnCallback(
			fn (Node $file, int $type): array => ($file === $shared && $type === 3) ? [$this->createMock(IShare::class)] : []
		);

		$this->assertSame([$shared], $this->service->getFilesForEntity($this->object(), true));
	}//end testGetFilesForAnObjectSharedOnlyKeepsSharedFiles()

	/**
	 * An object whose folder cannot be resolved has no files to list, and that is logged as info.
	 *
	 * @return void
	 */
	public function testGetFilesForAnObjectWithoutReachableFolderIsEmpty(): void {
		$this->double('folderManagementHandler')->method('getObjectFolder')
			->willThrowException(new NotFoundException('gone'));
		$this->double('logger')->expects($this->once())->method('info')
			->with($this->stringContains('No accessible files folder for object 5'));

		$this->assertSame([], $this->service->getFilesForEntity($this->object(), false));
	}//end testGetFilesForAnObjectWithoutReachableFolderIsEmpty()

	/**
	 * An object without a folder node lists nothing.
	 *
	 * @return void
	 */
	public function testGetFilesForAnObjectWithNullFolderIsEmpty(): void {
		$this->double('folderManagementHandler')->method('getObjectFolder')->willReturn(null);

		$this->assertSame([], $this->service->getFilesForEntity($this->object(), false));
	}//end testGetFilesForAnObjectWithNullFolderIsEmpty()

	/**
	 * An object without a numeric folder binding is not re-validated.
	 *
	 * @return void
	 */
	public function testAssertObjectFolderAccessibleSkipsUnboundAndLegacyFolders(): void {
		$this->double('userSession')->expects($this->never())->method('getUser');

		foreach ([null, '', 'Open Registers/legacy/path'] as $folder) {
			$object = $this->object();
			$object->setFolder($folder);
			$this->service->assertObjectFolderAccessible($object);
		}

		$this->assertSame([], $this->getProperty('folderAccessRevalidationCache'));
	}//end testAssertObjectFolderAccessibleSkipsUnboundAndLegacyFolders()

	/**
	 * A folder already re-validated for the same user in this request is not checked again,
	 * and the reset empties that memo.
	 *
	 * @return void
	 */
	public function testAssertObjectFolderAccessibleUsesTheRequestCacheUntilReset(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anja');
		$this->double('userSession')->method('getUser')->willReturn($user);
		$this->setProperty(name: 'folderAccessRevalidationCache', value: ['anja:12' => true]);

		$object = $this->object();
		$object->setFolder('12');
		$this->double('folderManagementHandler')->expects($this->never())->method('getOpenRegisterUserFolder');

		$this->service->assertObjectFolderAccessible($object);
		$this->assertSame(['anja:12' => true], $this->getProperty('folderAccessRevalidationCache'));

		$this->service->resetFolderAccessRevalidationCache();
		$this->assertSame([], $this->getProperty('folderAccessRevalidationCache'));
	}//end testAssertObjectFolderAccessibleUsesTheRequestCacheUntilReset()

	/**
	 * Without any acting user the cache key falls back to the no-user marker.
	 *
	 * @return void
	 */
	public function testAssertObjectFolderAccessibleCacheKeyWithoutUser(): void {
		$this->double('userSession')->method('getUser')->willReturn(null);
		$this->setProperty(name: 'folderAccessRevalidationCache', value: ['__no_user__:12' => true]);

		$object = $this->object();
		$object->setFolder('12');

		$this->service->assertObjectFolderAccessible($object);
		$this->assertSame(['__no_user__:12' => true], $this->getProperty('folderAccessRevalidationCache'));
	}//end testAssertObjectFolderAccessibleCacheKeyWithoutUser()

	/**
	 * A real folder handler whose mount cache reports one path per folder id.
	 *
	 * `assertManagedFolderIsAccessible()` is final, so it cannot be doubled.
	 *
	 * @param IUserMountCache&MockObject $mountCache The mount cache.
	 *
	 * @return void
	 */
	private function useRealFolderHandler(IUserMountCache $mountCache): void {
		$this->setProperty(
			name: 'folderManagementHandler',
			value: new FolderManagementHandler(
				services: new FolderManagementHandlerServices(
					tree: new FolderTree($this->createMock(IRootFolder::class), $mountCache),
					records: new FolderRecordMappers(
						$this->createMock(MagicMapperInterface::class),
						$this->createMock(RegisterMapperInterface::class),
						$this->createMock(RegisterFolderRecordsInterface::class)
					),
					caller: new FolderCaller(
						$this->createMock(IUserSession::class),
						$this->createMock(IGroupManager::class)
					),
					signals: new FolderSignals(
						$this->createMock(LoggerInterface::class),
						$this->createMock(IEventDispatcher::class)
					)
				)
			)
		);
	}//end useRealFolderHandler()

	/**
	 * A folder not yet re-validated is checked as a managed folder, and the success is remembered.
	 *
	 * @return void
	 */
	public function testAssertObjectFolderAccessibleChecksAndCachesAManagedFolder(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anja');
		$mount = $this->createMock(ICachedMountFileInfo::class);
		$mount->method('getPath')->willReturn('/piet/files/Open Registers/Zaken/obj-uuid');
		$mountCache = $this->createMock(IUserMountCache::class);
		$mountCache->expects($this->once())->method('getMountsForFileId')->with(12)->willReturn([$mount]);
		$this->useRealFolderHandler($mountCache);
		$object = $this->object();
		$object->setFolder('12');

		$this->service->assertObjectFolderAccessible($object, $user);
		$this->service->assertObjectFolderAccessible($object, $user);

		$this->assertSame(['anja:12' => true], $this->getProperty('folderAccessRevalidationCache'));
	}//end testAssertObjectFolderAccessibleChecksAndCachesAManagedFolder()

	// ---------------------------------------------------------- share links

	/**
	 * A share link is the URL built from the share's token.
	 *
	 * @return void
	 */
	public function testGetShareLinkBuildsFromTheToken(): void {
		$share = $this->createMock(IShare::class);
		$share->method('getToken')->willReturn('tok123');
		$this->double('shareUrls')->method('shareLink')->with('tok123')->willReturn('https://host/s/tok123');

		$this->assertSame('https://host/s/tok123', $this->service->getShareLink($share));
	}//end testGetShareLinkBuildsFromTheToken()

	/**
	 * Neither a path nor a request is refused.
	 *
	 * @return void
	 */
	public function testCreateShareLinkWithoutPathIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service->createShareLink();
	}//end testCreateShareLinkWithoutPathIsRefused()

	/**
	 * Without the OpenRegister user folder the caller gets the reason as text.
	 *
	 * @return void
	 */
	public function testCreateShareLinkWithoutUserFolder(): void {
		$this->double('folderManagementHandler')->method('getOpenRegisterUserFolder')
			->willThrowException(new Exception('no folder'));
		$this->double('logger')->expects($this->once())->method('error');

		$this->assertSame("OpenRegister user folder couldn't be found.", $this->service->createShareLink('a/b.txt'));
	}//end testCreateShareLinkWithoutUserFolder()

	/**
	 * A missing file is answered with the trimmed path it looked for.
	 *
	 * @return void
	 */
	public function testCreateShareLinkForAMissingFile(): void {
		$this->double('rootFolder')->method('get')->with('a/b.txt')->willThrowException(new NotFoundException());

		$this->assertSame('File not found at a/b.txt', $this->service->createShareLink(path: '/a/b.txt/'));
	}//end testCreateShareLinkForAMissingFile()

	/**
	 * A found file is shared with the request's type and permissions, and the link returned.
	 *
	 * @return void
	 */
	public function testCreateShareLinkSharesTheFile(): void {
		$file = $this->createMock(File::class);
		$share = $this->createMock(IShare::class);
		$share->method('getToken')->willReturn('t');
		$this->double('rootFolder')->method('get')->willReturn($file);
		$this->double('fileValidationHandler')->expects($this->once())->method('checkOwnership')->with($file);
		$this->double('fileSharingHandler')->expects($this->once())->method('createShare')
			->with(['path' => 'docs/x.pdf', 'file' => $file, 'shareType' => 0, 'permissions' => 17])
			->willReturn($share);
		$this->double('shareUrls')->method('shareLink')->willReturn('link');

		$this->assertSame('link', $this->service->createShareLink(new ShareLinkRequest(path: 'docs/x.pdf', shareType: 0, permissions: 17)));
	}//end testCreateShareLinkSharesTheFile()

	/**
	 * A failing share is logged with its reason and answered with a generic exception.
	 *
	 * @return void
	 */
	public function testCreateShareLinkWhenSharingFails(): void {
		$this->double('rootFolder')->method('get')->willReturn($this->createMock(File::class));
		$this->double('fileSharingHandler')->method('createShare')->willThrowException(new Exception('quota'));
		$this->double('logger')->expects($this->once())->method('error')->with($this->stringContains('quota'));

		$this->expectExceptionMessage("Can't create share link.");
		$this->service->createShareLink('x.pdf');
	}//end testCreateShareLinkWhenSharingFails()

	// ---------------------------------------------------- argument shapes

	/**
	 * The published positional form of addFile becomes a FileTarget and a FileUpload.
	 *
	 * @return void
	 */
	public function testAddFileFromThePublishedArguments(): void {
		$file = $this->createMock(File::class);
		$object = $this->object();
		$this->double('createFileHandler')->expects($this->once())->method('addFile')
			->with(
				$this->callback(static fn (FileTarget $t): bool => $t->object === $object && $t->registerId === 4),
				$this->callback(static fn (FileUpload $u): bool => $u->fileName === 'a.txt' && $u->content === 'body' && $u->share === true && $u->tags === ['x'])
			)
			->willReturn($file);

		$this->assertSame($file, $this->service->addFile($object, 'a.txt', 'body', true, ['x'], registerId: 4));
	}//end testAddFileFromThePublishedArguments()

	/**
	 * Value objects pass through as given.
	 *
	 * @return void
	 */
	public function testAddFileWithValueObjects(): void {
		$target = new FileTarget(object: 'uuid-1');
		$upload = new FileUpload(fileName: 'b.txt', content: '', share: false);
		$file = $this->createMock(File::class);
		$this->double('createFileHandler')->method('addFile')->with($target, $upload)->willReturn($file);

		$this->assertSame($file, $this->service->addFile($target, $upload));
	}//end testAddFileWithValueObjects()

	/**
	 * Without an object or without a name addFile refuses.
	 *
	 * @return void
	 */
	public function testAddFileWithoutObjectOrNameIsRefused(): void {
		foreach ([[null, 'a.txt'], [$this->object(), null]] as [$target, $upload]) {
			try {
				$this->service->addFile($target, $upload);
				$this->fail('Expected a refusal');
			} catch (InvalidArgumentException $e) {
				$this->assertStringContainsString('addFile() needs', $e->getMessage());
			}
		}
	}//end testAddFileWithoutObjectOrNameIsRefused()

	/**
	 * saveFile takes the published name argument, and refuses without any name.
	 *
	 * @return void
	 */
	public function testSaveFileArgumentShapes(): void {
		$object = $this->object();
		$file = $this->createMock(File::class);
		$this->double('createFileHandler')->expects($this->once())->method('saveFile')
			->with($object, $this->callback(static fn (FileUpload $u): bool => $u->fileName === 'c.txt' && $u->content === 'c' && $u->tags === ['t']))
			->willReturn($file);

		$this->assertSame($file, $this->service->saveFile($object, 'c.txt', 'c', false, ['t']));

		$this->expectException(InvalidArgumentException::class);
		$this->service->saveFile($object);
	}//end testSaveFileArgumentShapes()

	/**
	 * A name passed by name wins over the positional object and file name; a FileUpload wins over a name.
	 *
	 * @return void
	 */
	public function testNamedArgumentsWinOverPositionalOnes(): void {
		$file = $this->createMock(File::class);
		$named = $this->object();
		$upload = new FileUpload(fileName: 'given.txt', content: 'g', share: true);
		$calls = [];
		$this->double('createFileHandler')->method('addFile')
			->willReturnCallback(static function (FileTarget $t, FileUpload $u) use (&$calls, $file): File {
				$calls[] = [$t, $u];
				return $file;
			});
		$this->double('createFileHandler')->method('saveFile')
			->willReturnCallback(static function ($o, FileUpload $u) use (&$calls, $file): File {
				$calls[] = [$o, $u];
				return $file;
			});

		$this->service->addFile('positional-id', 'positional.txt', 'body', objectEntity: $named, fileName: 'named.txt');
		$this->service->addFile('uuid-2', $upload, fileName: 'ignored.txt');
		$this->service->saveFile($named, 'positional.txt', fileName: 'named.txt');
		$this->service->saveFile($named, $upload, fileName: 'ignored.txt');

		$this->assertSame($named, $calls[0][0]->object);
		$this->assertNull($calls[0][0]->registerId);
		$this->assertSame(['named.txt', 'body', false, []], [$calls[0][1]->fileName, $calls[0][1]->content, $calls[0][1]->share, $calls[0][1]->tags]);
		$this->assertSame('uuid-2', $calls[1][0]->object);
		$this->assertSame($upload, $calls[1][1]);
		$this->assertSame('named.txt', $calls[2][1]->fileName);
		$this->assertSame($upload, $calls[3][1]);
	}//end testNamedArgumentsWinOverPositionalOnes()

	/**
	 * A numeric file is checked against its lock before overwriting; a path is not.
	 *
	 * @return void
	 */
	public function testOverwriteFileChecksTheLockOnlyForAnId(): void {
		$file = $this->createMock(File::class);
		$byId = new FileOverwrite(filePath: 12, content: 'x');
		$byPath = new FileOverwrite(filePath: 'a/b.txt', content: 'x');
		$this->double('fileLockHandler')->expects($this->once())->method('assertCanModify')->with(12);
		$this->double('updateFileHandler')->expects($this->exactly(2))->method('updateFile')->willReturn($file);

		$this->assertSame($file, $this->service->overwriteFile($byId));
		$this->assertSame($file, $this->service->overwriteFile($byPath));
	}//end testOverwriteFileChecksTheLockOnlyForAnId()

	// ----------------------------------------------------------- file by id

	/**
	 * A managed file is found in OpenRegister's own tree first.
	 *
	 * @return void
	 */
	public function testGetFileByIdPrefersTheManagedTree(): void {
		$file = $this->createMock(File::class);
		$this->double('folderManagementHandler')->method('getManagedNodeById')->with(3)->willReturn($file);
		$this->double('rootFolder')->expects($this->never())->method('getById');

		$this->assertSame($file, $this->service->getFileById(3));
	}//end testGetFileByIdPrefersTheManagedTree()

	/**
	 * Otherwise the root folder is searched; nothing found is null, a folder is null.
	 *
	 * @return void
	 */
	public function testGetFileByIdFallsBackToTheRootFolder(): void {
		$this->double('folderManagementHandler')->method('getManagedNodeById')->willReturn(null);
		$file = $this->createMock(File::class);
		$this->double('rootFolder')->method('getById')->willReturnMap(
			[
				[1, []],
				[2, [$this->createMock(Folder::class)]],
				[3, [$file]],
			]
		);
		$this->double('fileValidationHandler')->expects($this->once())->method('checkOwnership')->with($file);

		$this->assertNull($this->service->getFileById(1));
		$this->assertNull($this->service->getFileById(2));
		$this->assertSame($file, $this->service->getFileById(3));
	}//end testGetFileByIdFallsBackToTheRootFolder()

	/**
	 * A lookup error is logged and answered with null.
	 *
	 * @return void
	 */
	public function testGetFileByIdDegradesErrorsToNull(): void {
		$this->double('folderManagementHandler')->method('getManagedNodeById')
			->willThrowException(new Exception('db down'));
		$this->double('logger')->expects($this->once())->method('error')->with($this->stringContains('db down'));

		$this->assertNull($this->service->getFileById(8));
	}//end testGetFileByIdDegradesErrorsToNull()

	// ----------------------------------------------------------------- tags

	/**
	 * Object tags are left out of the tag list and the rest is sorted.
	 *
	 * @return void
	 */
	public function testGetAllTagsDropsObjectTagsAndSorts(): void {
		$this->double('taggingHandler')->method('getAllTags')->willReturn(['zeta', 'object:abc', 'alpha']);

		$this->assertSame(['alpha', 'zeta'], $this->service->getAllTags());
	}//end testGetAllTagsDropsObjectTagsAndSorts()

	/**
	 * The object tag is made from the uuid, else the id, else the given identifier.
	 *
	 * @return void
	 */
	public function testGenerateObjectTagIdentifier(): void {
		$this->double('taggingHandler')->method('generateObjectTag')
			->willReturnCallback(static fn (string $id): string => 'object:' . $id);

		$this->assertSame('object:obj-uuid', $this->service->generateObjectTag($this->object()));
		$this->assertSame('object:5', $this->service->generateObjectTag($this->object(uuid: null)));
		$this->assertSame('object:plain', $this->service->generateObjectTag('plain'));
	}//end testGenerateObjectTagIdentifier()

	// ------------------------------------------------------------- download

	/**
	 * A download carries the file's type, an encoded attachment name and its size.
	 *
	 * @return void
	 */
	public function testStreamFileSetsTheDownloadHeaders(): void {
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn(fopen('php://memory', 'r'));
		$file->method('getMimeType')->willReturn('application/pdf');
		$file->method('getName')->willReturn('report.pdf');
		$file->method('getSize')->willReturn(1234);

		$headers = $this->service->streamFile($file)->getHeaders();

		$this->assertSame('application/pdf', $headers['Content-Type']);
		$this->assertStringStartsWith('attachment;', $headers['Content-Disposition']);
		$this->assertStringContainsString('report.pdf', $headers['Content-Disposition']);
		$this->assertSame('1234', $headers['Content-Length']);
	}//end testStreamFileSetsTheDownloadHeaders()

	// --------------------------------------------------------- anonymising

	/**
	 * Neither entities nor a DocumentAnonymization is refused.
	 *
	 * @return void
	 */
	public function testAnonymizeDocumentWithoutEntitiesIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service->anonymizeDocument($this->createMock(File::class));
	}//end testAnonymizeDocumentWithoutEntitiesIsRefused()

	/**
	 * The published entity-list form builds the options from scope, key and structure.
	 *
	 * @return void
	 */
	public function testAnonymizeDocumentFromThePublishedArguments(): void {
		$node = $this->createMock(File::class);
		$out = $this->createMock(File::class);
		$entities = [['text' => 'Jan', 'key' => 'PERSOON']];
		$this->double('documentProcessingHandler')->expects($this->once())->method('anonymize')
			->with(
				$this->callback(
					static fn (DocumentAnonymisationRequest $r): bool => $r->node === $node
						&& $r->entities === $entities
						&& $r->options->scope === 'dossier'
						&& $r->options->fileKey === 'k1'
						&& $r->options->preserveStructure === true
						&& $r->options->profile === null
						&& $r->options->maskForms === null
				)
			)
			->willReturn($out);

		$this->assertSame($out, $this->service->anonymizeDocument($node, $entities, 'dossier', 'k1', true));
	}//end testAnonymizeDocumentFromThePublishedArguments()

	/**
	 * Entity entries that carry a `bases` field are handed on untouched, so the replacement is the same.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md#scenario-existing-anonymise-call-ignores-extra-fields-on-payload-entries
	 *
	 * @return void
	 */
	public function testAnonymizeDocumentIgnoresTheBasesFieldOfPayloadEntries(): void {
		$node = $this->createMock(File::class);
		$out = $this->createMock(File::class);
		$withBases = [['text' => 'Jan', 'key' => 'PERSOON', 'bases' => ['art-6-1-e']]];
		$seen = null;
		$this->double('documentProcessingHandler')->expects($this->once())->method('anonymize')
			->willReturnCallback(
				function (DocumentAnonymisationRequest $r) use (&$seen, $out): File {
					$seen = $r->entities;
					return $out;
				}
			);

		$this->assertSame($out, $this->service->anonymizeDocument($node, $withBases));
		$this->assertSame($withBases, $seen);
	}//end testAnonymizeDocumentIgnoresTheBasesFieldOfPayloadEntries()

	/**
	 * A mask profile hands its mask forms on; another profile leaves the instance's own.
	 *
	 * @return void
	 */
	public function testAnonymizeDocumentPassesMaskFormsOfAMaskProfileOnly(): void {
		$node = $this->createMock(File::class);
		$seen = [];
		$this->double('documentProcessingHandler')->method('anonymize')->willReturnCallback(
			function (DocumentAnonymisationRequest $r) use (&$seen): File {
				$seen[] = $r->options->maskForms;
				return $this->createMock(File::class);
			}
		);

		$entities = [['text' => 'NL91', 'key' => 'IBAN']];
		$this->service->anonymizeDocument($node, new DocumentAnonymization(entities: $entities, profile: ['method' => 'mask', 'maskForms' => ['IBAN' => 'last4']]));
		$this->service->anonymizeDocument($node, new DocumentAnonymization(entities: $entities, profile: ['method' => 'placeholder', 'maskForms' => ['IBAN' => 'last4']]));
		$this->service->anonymizeDocument($node, new DocumentAnonymization(entities: $entities, profile: ['method' => 'mask', 'maskForms' => 'last4']));

		$this->assertSame([['IBAN' => 'last4'], null, null], $seen);
	}//end testAnonymizeDocumentPassesMaskFormsOfAMaskProfileOnly()

	/**
	 * When a review gate is wired it is asked first, and a refusal writes nothing.
	 *
	 * @return void
	 */
	public function testAnonymizeDocumentAsksTheReviewGateFirst(): void {
		$gate = $this->createMock(RedactionReviewGate::class);
		$gate->expects($this->once())->method('assertMayAnonymise')->with(77, true)
			->willThrowException(new RuntimeException('not reviewed'));
		$this->setProperty(name: 'reviewGate', value: $gate);
		$node = $this->createMock(File::class);
		$node->method('getId')->willReturn(77);
		$this->double('documentProcessingHandler')->expects($this->never())->method('anonymize');

		$this->expectExceptionMessage('not reviewed');
		$this->service->anonymizeDocument($node, new DocumentAnonymization(entities: [], fourEyes: true));
	}//end testAnonymizeDocumentAsksTheReviewGateFirst()

	/**
	 * Word replacement is one request to the processing handler.
	 *
	 * @return void
	 */
	public function testReplaceWordsBuildsTheRequest(): void {
		$node = $this->createMock(File::class);
		$out = $this->createMock(File::class);
		$this->double('documentProcessingHandler')->method('replaceWords')
			->with($this->callback(static fn (WordReplacementRequest $r): bool => $r->node === $node && $r->replacements === ['a' => 'b'] && $r->outputName === 'out.docx'))
			->willReturn($out);

		$this->assertSame($out, $this->service->replaceWords($node, ['a' => 'b'], 'out.docx'));
	}//end testReplaceWordsBuildsTheRequest()

	/**
	 * The results of the last anonymisation are read from the processing handler.
	 *
	 * @return void
	 */
	public function testLastAnonymisationResultsAreDelegated(): void {
		$structure = new StructurePreservation(requested: true, preserved: true, tagCountBefore: 4, tagCountAfter: 4);
		$handler = $this->double('documentProcessingHandler');
		$handler->method('getLastResidualEntities')->willReturn([['text' => 'x', 'type' => 'P', 'id' => '1']]);
		$handler->method('getLastStructurePreservation')->willReturn($structure);
		$handler->method('getLastVerification')->willReturn(['verdict' => 'clean']);
		$handler->method('getLastPlaceholderMap')->willReturn(['7' => '[PERSOON: 1]']);

		$this->assertSame([['text' => 'x', 'type' => 'P', 'id' => '1']], $this->service->getLastResidualEntities());
		$this->assertSame($structure, $this->service->getLastStructurePreservation());
		$this->assertSame(['verdict' => 'clean'], $this->service->getLastVerification());
		$this->assertSame(['7' => '[PERSOON: 1]'], $this->service->getLastPlaceholderMap());
	}//end testLastAnonymisationResultsAreDelegated()

	// ---------------------------------------------------------- delegation

	/**
	 * The audit and lock getters hand out the wired handlers.
	 *
	 * @return void
	 */
	public function testHandlerGetters(): void {
		$this->assertSame($this->double('fileLockHandler'), $this->service->getLockHandler());
		$this->assertSame($this->double('fileAuditHandler'), $this->service->getAuditHandler());
	}//end testHandlerGetters()

	/**
	 * Folder and ownership calls reach their handlers with the arguments unchanged.
	 *
	 * @return void
	 */
	public function testFolderAndOwnershipDelegations(): void {
		$register = new Register();
		$object = $this->object();
		$folder = $this->createMock(Folder::class);
		$file = $this->createMock(File::class);
		$user = $this->createMock(IUser::class);

		$folders = $this->double('folderManagementHandler');
		$folders->expects($this->once())->method('deleteRegisterFolder')->with($register)->willReturn(true);
		$folders->expects($this->once())->method('getObjectFolder')->with($object, 4)->willReturn($folder);
		$folders->expects($this->once())->method('createFolder')->with('a/b')->willReturn($folder);
		$folders->expects($this->once())->method('isManagedNode')->with($file)->willReturn(true);
		$folders->expects($this->once())->method('getObjectForFile')->with($file)->willReturn($object);
		$folders->expects($this->once())->method('createObjectFolderWithoutUpdate')->with($object, $user)->willReturn(31);

		$ownership = $this->double('fileOwnershipHandler');
		$ownership->expects($this->once())->method('getUser')->willReturn($user);
		$ownership->expects($this->once())->method('transferFolderOwnershipIfNeeded')
			->with($folder, $this->double('fileSharingHandler'));
		$ownership->expects($this->once())->method('transferFileOwnershipIfNeeded')
			->with($file, $this->double('fileSharingHandler'));

		$this->assertTrue($this->service->deleteRegisterFolder($register));
		$this->assertSame($folder, $this->service->getObjectFolder($object, 4));
		$this->assertSame($folder, $this->service->createFolder('a/b'));
		$this->assertTrue($this->service->isManagedFile($file));
		$this->assertSame($object, $this->service->findObjectForFile($file));
		$this->assertSame(31, $this->service->createObjectFolderWithoutUpdate($object, $user));
		$this->assertSame($user, $this->service->getUser());
		$this->service->transferFolderOwnershipIfNeeded($folder);
		$this->service->transferFileOwnershipIfNeeded($file);
	}//end testFolderAndOwnershipDelegations()

	/**
	 * File read, write, tag, format and publish calls reach their handlers unchanged.
	 *
	 * @return void
	 */
	public function testFileDelegations(): void {
		$object = $this->object();
		$file = $this->createMock(File::class);
		$metadata = new \OCA\OpenRegister\Files\Db\File();
		$change = new FileMetadataChange(fileId: 3, description: 'd');

		$this->double('fileFormattingHandler')->expects($this->once())->method('formatFile')->with($file)->willReturn(['id' => 3]);
		$this->double('fileFormattingHandler')->expects($this->once())->method('formatFiles')
			->with([$file], ['limit' => 2])->willReturn(['results' => []]);
		$this->double('taggingHandler')->expects($this->once())->method('getFileTags')->with('3')->willReturn(['a']);
		$this->double('taggingHandler')->expects($this->once())->method('attachTagsToFile')->with('3', ['b']);
		$this->double('updateFileHandler')->expects($this->once())->method('updateFileMetadata')->with($change)->willReturn($metadata);
		$this->double('deleteFileHandler')->expects($this->once())->method('deleteFile')->with(3, $object)->willReturn(true);
		$this->double('readFileHandler')->expects($this->once())->method('getFiles')
			->with($object, $this->callback(static fn (FileListOptions $o): bool => $o->sharedFilesOnly === true))
			->willReturn([$file]);
		$this->double('readFileHandler')->expects($this->once())->method('getFile')->with($object, 'x.txt')->willReturn($file);
		$this->double('filePublishingHandler')->expects($this->once())->method('publishFile')->with($object, 3)->willReturn($file);
		$this->double('filePublishingHandler')->expects($this->once())->method('unpublishFile')->with($object, 'x.txt')->willReturn($file);
		$this->double('filePublishingHandler')->expects($this->once())->method('createObjectAllFilesZip')
			->with($object, 'all.zip')->willReturn(['path' => '/tmp/z', 'filename' => 'all.zip', 'size' => 1, 'mimeType' => 'application/zip']);

		$this->assertSame(['id' => 3], $this->service->formatFile($file));
		$this->assertSame(['results' => []], $this->service->formatFiles([$file], ['limit' => 2]));
		$this->assertSame(['a'], $this->service->getFileTags('3'));
		$this->service->attachTagsToFile('3', ['b']);
		$this->assertSame($metadata, $this->service->changeFileMetadata($change));
		$this->assertTrue($this->service->deleteFile(3, $object));
		$this->assertSame([$file], $this->service->getFiles($object, true));
		$this->assertSame($file, $this->service->getFile($object, 'x.txt'));
		$this->assertSame($file, $this->service->publishFile($object, 3));
		$this->assertSame($file, $this->service->unpublishFile($object, 'x.txt'));
		$this->assertSame('all.zip', $this->service->createObjectAllFilesZip($object, 'all.zip')['filename']);
	}//end testFileDelegations()
	// ------------------------------------------------------------ copy name

	/**
	 * Call the private copy-name resolver.
	 *
	 * @param Folder $folder The target folder.
	 * @param string $name The wanted name.
	 *
	 * @return string The name it settles on.
	 */
	private function copyName(Folder $folder, string $name): string {
		return (new \ReflectionMethod(FileService::class, 'resolveCopyTargetName'))->invoke($this->service, $folder, $name);
	}//end copyName()

	/**
	 * A free name is kept; a taken one gets the first free number before its extension.
	 *
	 * @return void
	 */
	public function testCopyNameKeepsAFreeNameAndNumbersATakenOne(): void {
		$folder = $this->createMock(Folder::class);
		$taken = ['report.pdf', 'report (1).pdf', '.env', 'notes'];
		$folder->method('nodeExists')->willReturnCallback(static fn (string $n): bool => in_array($n, $taken, true));

		$this->assertSame('free.pdf', $this->copyName($folder, 'free.pdf'));
		$this->assertSame('report (2).pdf', $this->copyName($folder, 'report.pdf'));
		$this->assertSame('.env (1)', $this->copyName($folder, '.env'));
		$this->assertSame('notes (1)', $this->copyName($folder, 'notes'));
	}//end testCopyNameKeepsAFreeNameAndNumbersATakenOne()

	/**
	 * After 999 taken numbers the copy is refused.
	 *
	 * @return void
	 */
	public function testCopyNameGivesUpAfter999Attempts(): void {
		$folder = $this->createMock(Folder::class);
		$folder->expects($this->exactly(1000))->method('nodeExists')->willReturn(true);

		$this->expectExceptionMessage("Could not resolve a non-conflicting copy name for 'a.txt' after 999 attempts");
		$this->copyName($folder, 'a.txt');
	}//end testCopyNameGivesUpAfter999Attempts()
}//end class
