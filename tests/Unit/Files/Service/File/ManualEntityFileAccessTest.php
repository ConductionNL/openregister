<?php

/**
 * Unit tests for ManualEntityFileAccess.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Service\File\ManualEntityFileAccess;
use OCA\OpenRegister\Files\Service\File\ManualEntityRecording;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Service\Decision\ReviewPolicyFileOwners;
use OCA\OpenRegister\Service\File\ManagedFileOwnerLookup;
use OCP\Files\File as NcFile;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IDBConnection;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The write-access check: an updateable file in the actor's folder passes, a read-only one
 * is forbidden, and a file the actor cannot see (with no owning object) reads as not extracted.
 */
class ManualEntityFileAccessTest extends TestCase {

	/**
	 * An updateable file in the actor's folder passes without a log line.
	 *
	 * @return void
	 */
	public function testAnUpdateableFilePasses(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('info');

		$this->access(nodes: [$this->file(updateable: true)], logger: $logger)->assertWritable(request: $this->request());

		$this->addToAssertionCount(1);
	}//end testAnUpdateableFilePasses()

	/**
	 * A read-only file is refused as forbidden.
	 *
	 * @return void
	 */
	public function testAReadOnlyFileIsForbidden(): void {
		$this->expectExceptionObject(new ManualEntityException(reason: ManualEntityException::REASON_FORBIDDEN, message: 'write access to file required'));

		$this->access(nodes: [$this->file(updateable: false)], logger: $this->createMock(LoggerInterface::class))->assertWritable(request: $this->request());
	}//end testAReadOnlyFileIsForbidden()

	/**
	 * A file the actor cannot see, with no owning object wired, reads as not extracted.
	 *
	 * @return void
	 */
	public function testAnInvisibleFileReadsAsNotExtracted(): void {
		try {
			$this->access(nodes: [], logger: $this->createMock(LoggerInterface::class))->assertWritable(request: $this->request());
			self::fail('no ManualEntityException');
		} catch (ManualEntityException $e) {
			self::assertSame(ManualEntityException::REASON_FILE_NOT_EXTRACTED, $e->getReason());
			self::assertSame('File 42 is not accessible to the acting user.', $e->getMessage());
		}
	}//end testAnInvisibleFileReadsAsNotExtracted()

	/**
	 * An object's file, which the actor's own folder does not show, passes when the
	 * actor may read and update the object.
	 *
	 * @return void
	 */
	public function testAnObjectsFilePassesWhenTheActorMayUpdateTheObject(): void {
		$this->objectAccess(mayRead: true, mayUpdate: true)->assertWritable(request: $this->request());

		$this->addToAssertionCount(1);
	}//end testAnObjectsFilePassesWhenTheActorMayUpdateTheObject()

	/**
	 * An object's file the actor may read but not update is forbidden, not passed.
	 *
	 * @return void
	 */
	public function testAnObjectsFileTheActorMayOnlyReadIsForbidden(): void {
		try {
			$this->objectAccess(mayRead: true, mayUpdate: false)->assertWritable(request: $this->request());
			self::fail('no ManualEntityException');
		} catch (ManualEntityException $e) {
			self::assertSame(ManualEntityException::REASON_FORBIDDEN, $e->getReason());
		}
	}//end testAnObjectsFileTheActorMayOnlyReadIsForbidden()

	/**
	 * An object's file the actor may not read reads as not visible, and the update
	 * rule is never asked: no oracle on files the actor cannot see.
	 *
	 * @return void
	 */
	public function testAnObjectsFileTheActorMayNotReadIsNotVisible(): void {
		try {
			$this->objectAccess(mayRead: false, mayUpdate: true)->assertWritable(request: $this->request());
			self::fail('no ManualEntityException');
		} catch (ManualEntityException $e) {
			self::assertSame(ManualEntityException::REASON_FILE_NOT_EXTRACTED, $e->getReason());
		}
	}//end testAnObjectsFileTheActorMayNotReadIsNotVisible()

	/**
	 * The check over a file id 42 that the actor's folder does not show, held in the
	 * openregister home and owned by an object with the given rights.
	 *
	 * @param bool $mayRead   Whether the actor may read the owning object.
	 * @param bool $mayUpdate Whether the actor may update it.
	 *
	 * @return ManualEntityFileAccess
	 */
	private function objectAccess(bool $mayRead, bool $mayUpdate): ManualEntityFileAccess {
		$actorFolder = $this->createMock(Folder::class);
		$actorFolder->method('getById')->with(42)->willReturn([]);
		$home = $this->createMock(Folder::class);
		$home->method('getFirstNodeById')->with(42)->willReturn($this->file(updateable: false));
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturnMap([['openregister', $home], ['op1', $actorFolder]]);

		$object = new ObjectEntity();
		$lookup = $this->createMock(ManagedFileOwnerLookup::class);
		$lookup->method('find')->willReturn($object);
		$rights = $this->createMock(ObjectFileAccess::class);
		$rights->method('mayRead')->with($object)->willReturn($mayRead);
		$asked = $this->never();
		if ($mayRead === true) {
			$asked = $this->once();
		}

		$rights->expects($asked)->method('mayUpdate')->with($object)->willReturn($mayUpdate);

		return new ManualEntityFileAccess(
			recording: new ManualEntityRecording(
				auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				rootFolder: $root,
				db: $this->createMock(IDBConnection::class),
				fileOwners: new ReviewPolicyFileOwners(rootFolder: $root, owners: $lookup),
				objectFileAccess: $rights
			),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end objectAccess()

	/**
	 * The access check over a root folder whose user folder answers these nodes for file 42.
	 *
	 * @param array           $nodes  The nodes the actor's folder holds for the file.
	 * @param LoggerInterface $logger The log sink.
	 *
	 * @return ManualEntityFileAccess
	 */
	private function access(array $nodes, LoggerInterface $logger): ManualEntityFileAccess {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(42)->willReturn($nodes);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('op1')->willReturn($folder);

		return new ManualEntityFileAccess(
			recording: new ManualEntityRecording(
				auditTrailMapper: $this->createMock(AuditTrailMapper::class),
				rootFolder: $root,
				db: $this->createMock(IDBConnection::class)
			),
			logger: $logger
		);
	}//end access()

	/**
	 * A file node.
	 *
	 * @param bool $updateable Whether the actor may update it.
	 *
	 * @return NcFile
	 */
	private function file(bool $updateable): NcFile {
		$file = $this->createMock(NcFile::class);
		$file->method('isUpdateable')->willReturn($updateable);
		return $file;
	}//end file()

	/**
	 * The request for file 42 by op1.
	 *
	 * @return ManualEntityRequest
	 */
	private function request(): ManualEntityRequest {
		$actor = $this->createMock(IUser::class);
		$actor->method('getUID')->willReturn('op1');
		return new ManualEntityRequest(fileId: 42, value: 'Jan', type: 'PERSON', actor: $actor);
	}//end request()
}//end class
