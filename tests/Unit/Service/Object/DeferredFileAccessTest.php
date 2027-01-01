<?php

/**
 * DeferredFileAccessTest: FileService's folder access and file lookup, with FileService resolved on first call.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/objects-crud/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use LogicException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Object\DeferredFileAccess;
use OCA\OpenRegister\Service\Object\DeferredFileAccessRegistrar;
use OCA\OpenRegister\Kernel\Contracts\Core\FileNodeLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFolderAccessInterface;
use OCA\OpenRegister\Service\FileService;
use OCP\Files\File;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\DeferredFileAccess::class)]
#[CoversClass(\OCA\OpenRegister\Service\Object\DeferredFileAccessRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\Collaborators\ObjectStorageServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderFileSources::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DeferredFileAccessTest extends TestCase {

	/**
	 * Nothing is resolved until a call; then FileService is resolved once and every call goes to it.
	 *
	 * @return void
	 */
	public function testResolvesFileServiceOnceOnTheFirstCall(): void {
		$file        = $this->createMock(File::class);
		$object      = new ObjectEntity();
		$user        = $this->createMock(IUser::class);
		$fileService = $this->createMock(FileService::class);
		$fileService->expects($this->once())->method('getFileById')->with(42)->willReturn($file);
		$fileService->expects($this->once())->method('assertObjectFolderAccessible')->with($object, $user);
		$fileService->expects($this->once())->method('resetFolderAccessRevalidationCache');

		$container = $this->createMock(ContainerInterface::class);
		$asked     = [];
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($fileService, &$asked): FileService {
				$asked[] = $id;
				return $fileService;
			}
		);
		$access = new DeferredFileAccess(container: $container);

		$this->assertSame($file, $access->getFileById(fileId: 42));
		$access->assertObjectFolderAccessible(object: $object, currentUser: $user);
		$access->resetFolderAccessRevalidationCache();
		$this->assertSame([FileNodeLookupInterface::class, ObjectFolderAccessInterface::class], $asked, 'each contract resolved once');
	}//end testResolvesFileServiceOnceOnTheFirstCall()

	/**
	 * A container that answers something else is refused, not used.
	 *
	 * @return void
	 */
	public function testRefusesAnythingButFileService(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());

		$this->expectException(LogicException::class);
		(new DeferredFileAccess(container: $container))->getFileById(fileId: 1);
	}//end testRefusesAnythingButFileService()

	/**
	 * The folder access is refused when the container answers something else, or the deferred access itself.
	 *
	 * @return void
	 */
	public function testTheFolderAccessRefusesAnythingButTheFolderAccessService(): void {
		$other = $this->createMock(ContainerInterface::class);
		$other->method('get')->willReturn(new \stdClass());

		try {
			(new DeferredFileAccess(container: $other))->resetFolderAccessRevalidationCache();
			$this->fail('a container answering something else must be refused');
		} catch (LogicException $e) {
			$this->assertSame('The container did not return the folder access service.', $e->getMessage());
		}

		$looping = $this->createMock(ContainerInterface::class);
		$access  = new DeferredFileAccess(container: $looping);
		$looping->method('get')->willReturn($access);

		$this->expectException(LogicException::class);
		$this->expectExceptionMessage('The container did not return the folder access service.');
		$access->resetFolderAccessRevalidationCache();
	}//end testTheFolderAccessRefusesAnythingButTheFolderAccessService()

	/**
	 * The storage bundle and the render sources get the deferred access, and building them resolves no FileService.
	 *
	 * @return void
	 */
	public function testTheHoldersAreBuiltWithoutFileService(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id): object {
				$this->assertNotContains($id, [FileService::class, FileNodeLookupInterface::class, ObjectFolderAccessInterface::class], 'building a holder resolved FileService');
				return $this->createMock($id);
			}
		);

		$this->assertInstanceOf(DeferredFileAccess::class, DeferredFileAccessRegistrar::storage(container: $container)->fileService);
		$this->assertInstanceOf(DeferredFileAccess::class, DeferredFileAccessRegistrar::renderFiles(container: $container)->fileService);
	}//end testTheHoldersAreBuiltWithoutFileService()
}//end class
