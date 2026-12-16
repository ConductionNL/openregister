<?php

/**
 * ObjectFileWriteRulesTest
 *
 * An object's file sits in the openregister account's home, never in the
 * caller's tree. Adding a manual entity to it asks the object's read and
 * update rules; anonymising it (which writes a copy beside it) asks the
 * object's addFiles rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Db\GdprEntityMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Service\File\CallerFileAccess;
use OCA\OpenRegister\Files\Service\File\ChunkTextMatcher;
use OCA\OpenRegister\Files\Service\File\FileChangeScope;
use OCA\OpenRegister\Files\Service\File\ManualEntityCatalogue;
use OCA\OpenRegister\Files\Service\File\ManualEntityContext;
use OCA\OpenRegister\Files\Service\File\ManualEntityRecording;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ManualEntityService;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCP\Files\File as NcFile;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

final class ObjectFileWriteRulesTest extends TestCase {

	private const FILE_ID = 42;

	/**
	 * Whether the write check let the call through to the chunk lookup.
	 *
	 * @var boolean
	 */
	private bool $reachedChunks = false;

	/**
	 * A root folder where the caller sees nothing and the openregister account holds the file.
	 *
	 * @return IRootFolder
	 */
	private function root(): IRootFolder {
		$callerFolder = $this->createMock(Folder::class);
		$callerFolder->method('getById')->willReturn([]);
		$callerFolder->method('getFirstNodeById')->willReturn(null);

		$file = $this->createMock(NcFile::class);
		$accountFolder = $this->createMock(Folder::class);
		$accountFolder->method('getFirstNodeById')->with(self::FILE_ID)->willReturn($file);

		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturnCallback(
			static function (string $uid) use ($accountFolder, $callerFolder): Folder {
				if ($uid === 'openregister') {
					return $accountFolder;
				}

				return $callerFolder;
			}
		);
		return $root;
	}//end root()

	private function owners(?ObjectEntity $object): ReviewPolicyFileOwners {
		$lookup = $this->createMock(ManagedFileOwnerLookup::class);
		$lookup->method('find')->willReturn($object);
		return new ReviewPolicyFileOwners(rootFolder: $this->root(), owners: $lookup);
	}//end owners()

	private function access(bool $read, bool $update, bool $addFiles): ObjectFileAccess {
		$access = $this->createMock(ObjectFileAccess::class);
		$access->method('mayRead')->willReturn($read);
		$access->method('mayUpdate')->willReturn($update);
		$access->method('mayChangeFiles')->willReturn($addFiles);
		return $access;
	}//end access()

	private function service(?ObjectEntity $object, ObjectFileAccess $access): ManualEntityService {
		$chunks = $this->createMock(ChunkMapper::class);
		$chunks->method('findBySource')->willReturnCallback(
			function (): array {
				$this->reachedChunks = true;
				return [];
			}
		);

		return new ManualEntityService(
			catalogue: new ManualEntityCatalogue(
				gdprEntityMapper: $this->createMock(GdprEntityMapper::class),
				entityRelationMapper: $this->createMock(EntityRelationMapper::class),
				chunkMapper: $chunks,
				matcher: new ChunkTextMatcher()
			),
			recording: new ManualEntityRecording(
				auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				rootFolder: $this->root(),
				db: $this->createMock(IDBConnection::class),
				fileOwners: $this->owners(object: $object),
				objectFileAccess: $access
			),
			context: new ManualEntityContext(logger: $this->createMock(LoggerInterface::class))
		);
	}//end service()

	private function refusal(ManualEntityService $service): ManualEntityException {
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('op1');
		try {
			$service->addManualEntity(new ManualEntityRequest(fileId: self::FILE_ID, value: 'Jan', type: 'PERSON', actor: $actor));
		} catch (ManualEntityException $e) {
			return $e;
		}

		self::fail('no ManualEntityException');
	}//end refusal()

	private function caller(FileChangeScope $scope): CallerFileAccess {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('op1');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		return new CallerFileAccess(fileReadScope: null, userSession: $session, rootFolder: $this->root(), fileChangeScope: $scope);
	}//end caller()

	public function testAnObjectFileTheActorMayUpdatePassesTheWriteCheck(): void {
		$e = $this->refusal($this->service(object: new ObjectEntity(), access: $this->access(read: true, update: true, addFiles: true)));

		self::assertTrue($this->reachedChunks);
		self::assertSame(ManualEntityException::REASON_FILE_NOT_EXTRACTED, $e->getReason());
		self::assertSame('File 42 has no extracted chunks; run text extraction first.', $e->getMessage());
	}//end testAnObjectFileTheActorMayUpdatePassesTheWriteCheck()

	public function testAReaderWithoutUpdateIsForbidden(): void {
		$e = $this->refusal($this->service(object: new ObjectEntity(), access: $this->access(read: true, update: false, addFiles: false)));

		self::assertFalse($this->reachedChunks);
		self::assertSame(ManualEntityException::REASON_FORBIDDEN, $e->getReason());
	}//end testAReaderWithoutUpdateIsForbidden()

	public function testAnObjectTheActorCannotReadStaysInvisible(): void {
		$e = $this->refusal($this->service(object: new ObjectEntity(), access: $this->access(read: false, update: true, addFiles: true)));

		self::assertFalse($this->reachedChunks);
		self::assertSame('File 42 is not accessible to the acting user.', $e->getMessage());
	}//end testAnObjectTheActorCannotReadStaysInvisible()

	public function testAFileOfNoObjectStaysInvisible(): void {
		$e = $this->refusal($this->service(object: null, access: $this->access(read: true, update: true, addFiles: true)));

		self::assertFalse($this->reachedChunks);
		self::assertSame('File 42 is not accessible to the acting user.', $e->getMessage());
	}//end testAFileOfNoObjectStaysInvisible()

	public function testAddingBesideAnObjectFileFollowsTheAddFilesRule(): void {
		self::assertTrue($this->addsBeside(read: true, addFiles: true));
		self::assertFalse($this->addsBeside(read: true, addFiles: false));
		self::assertFalse($this->addsBeside(read: false, addFiles: true));
	}//end testAddingBesideAnObjectFileFollowsTheAddFilesRule()

	private function addsBeside(bool $read, bool $addFiles): bool {
		$scope = new FileChangeScope(
			fileOwners: $this->owners(object: new ObjectEntity()),
			objectFileAccess: $this->access(read: $read, update: $addFiles, addFiles: $addFiles)
		);
		return $this->caller($scope)->objectAllowsAddingBeside(fileId: self::FILE_ID);
	}//end addsBeside()

	public function testAFileOfNoObjectKeepsTheCallersOwnAccess(): void {
		$scope = new FileChangeScope(fileOwners: $this->owners(object: null), objectFileAccess: $this->access(read: false, update: false, addFiles: false));

		self::assertNull($scope->mayAddBeside(fileId: self::FILE_ID));
		self::assertTrue($this->caller($scope)->objectAllowsAddingBeside(fileId: self::FILE_ID));
	}//end testAFileOfNoObjectKeepsTheCallersOwnAccess()

	public function testAnOwnerLookupThatFailsRefusesAddingBeside(): void {
		$lookup = $this->createMock(ManagedFileOwnerLookup::class);
		$lookup->method('find')->willThrowException(new \RuntimeException('database gone'));
		$access = $this->access(read: true, update: true, addFiles: true);
		$access->expects(self::never())->method('mayChangeFiles');
		$scope = new FileChangeScope(fileOwners: new ReviewPolicyFileOwners(rootFolder: $this->root(), owners: $lookup), objectFileAccess: $access);

		self::assertFalse($scope->mayAddBeside(fileId: self::FILE_ID));
		self::assertFalse($this->caller($scope)->objectAllowsAddingBeside(fileId: self::FILE_ID));
	}//end testAnOwnerLookupThatFailsRefusesAddingBeside()
	public function testChangingAnObjectFileFollowsTheObjectsRuleNotTheCallersTree(): void {
		$may = fn (bool $addFiles): bool => $this->caller(
			new FileChangeScope(
				fileOwners: $this->owners(object: new ObjectEntity()),
				objectFileAccess: $this->access(read: true, update: $addFiles, addFiles: $addFiles)
			)
		)->mayChange(fileId: self::FILE_ID);

		// The caller's own tree holds nothing, so only the object's verdict can say yes.
		self::assertTrue($may(true));
		self::assertFalse($may(false));
	}//end testChangingAnObjectFileFollowsTheObjectsRuleNotTheCallersTree()
}//end class
