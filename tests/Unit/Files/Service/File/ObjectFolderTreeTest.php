<?php

/**
 * ObjectFolderTree: paths, names and node ids never leave the object folder.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use PHPUnit\Framework\Attributes\DataProvider;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\ObjectFolderConflictException;
use OCA\OpenRegister\Files\Service\File\FileRestrictionGuard;
use OCA\OpenRegister\Files\Service\File\ObjectFolderBrowser;
use OCA\OpenRegister\Files\Service\File\ObjectFolderTree;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\NotFoundException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\ObjectFolderTree::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ObjectFolderConflictException::class)]
class ObjectFolderTreeTest extends TestCase {

	private const ROOT = '/openregister/files/obj-1';

	private FileServiceInterface&MockObject $fileService;
	private Folder&MockObject $root;

	protected function setUp(): void {
		parent::setUp();
		$this->root = $this->createMock(Folder::class);
		$this->root->method('getId')->willReturn(1);
		$this->root->method('getPath')->willReturn(self::ROOT);
		$this->fileService = $this->createMock(FileServiceInterface::class);
	}//end setUp()

	private function tree(?FileRestrictionGuard $restrictions = null): ObjectFolderTree {
		return new ObjectFolderTree(fileService: $this->fileService, restrictions: $restrictions);
	}//end tree()

	private function fileAt(int $id, string $path): File&MockObject {
		$file = $this->createMock(File::class);
		$file->method('getId')->willReturn($id);
		$file->method('getName')->willReturn(basename($path));
		$file->method('getPath')->willReturn($path);
		$file->method('getMimetype')->willReturn('application/pdf');
		$file->method('getSize')->willReturn(12);
		$file->method('getMTime')->willReturn(1700000000);
		return $file;
	}//end fileAt()

	public function testTheObjectFolderIsWhatTheFileServiceResolves(): void {
		$this->fileService->method('getObjectFolder')->willReturn($this->root);

		$this->assertSame($this->root, $this->tree()->objectFolder(object: new ObjectEntity()));
	}//end testTheObjectFolderIsWhatTheFileServiceResolves()

	public function testAFailedLookupMeansTheObjectHasNoFolder(): void {
		$this->fileService->method('getObjectFolder')->willThrowException(new RuntimeException('no storage'));

		$this->expectException(NotFoundException::class);
		$this->tree()->objectFolder(object: new ObjectEntity());
	}//end testAFailedLookupMeansTheObjectHasNoFolder()

	public function testNoFolderMeansTheObjectHasNoFolder(): void {
		$this->fileService->method('getObjectFolder')->willReturn(null);

		$this->expectException(NotFoundException::class);
		$this->tree()->objectFolder(object: new ObjectEntity());
	}//end testNoFolderMeansTheObjectHasNoFolder()

	public function testAnEmptyPathIsTheRootItself(): void {
		$this->root->expects($this->never())->method('get');

		$this->assertSame($this->root, $this->tree()->folderAt(root: $this->root, path: '/'));
	}//end testAnEmptyPathIsTheRootItself()

	public function testASubfolderIsFoundByItsTrimmedPath(): void {
		$sub = $this->createMock(Folder::class);
		$this->root->expects($this->once())->method('get')->with('docs/2026')->willReturn($sub);

		$this->assertSame($sub, $this->tree()->folderAt(root: $this->root, path: '/docs/2026/'));
	}//end testASubfolderIsFoundByItsTrimmedPath()

	public function testAPathToAFileIsNotAFolder(): void {
		$this->root->method('get')->willReturn($this->createMock(File::class));

		$this->expectException(NotFoundException::class);
		$this->tree()->folderAt(root: $this->root, path: 'docs/a.pdf');
	}//end testAPathToAFileIsNotAFolder()

	/**
	 * @return array<string, array{string}>
	 */
	public static function escapingPaths(): array {
		return [
			'parent' => ['docs/../../other'],
			'current' => ['./docs'],
			'empty segment' => ['docs//2026'],
			'backslash' => ['docs\\..'],
			'nul byte' => ["docs\0"],
		];
	}//end escapingPaths()

	/**
	 */
	#[DataProvider('escapingPaths')]
	public function testAPathThatCouldLeaveTheFolderIsRefusedWithBadPath(string $path): void {
		$this->root->expects($this->never())->method('get');

		try {
			$this->tree()->folderAt(root: $this->root, path: $path);
			$this->fail('The path was accepted');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(ObjectFolderBrowser::BAD_PATH, $e->getCode());
		}
	}//end testAPathThatCouldLeaveTheFolderIsRefusedWithBadPath()

	public function testANameIsTrimmed(): void {
		$this->assertSame('besluit.pdf', $this->tree()->validName(name: '  besluit.pdf '));
	}//end testANameIsTrimmed()

	/**
	 * @return array<string, array{string}>
	 */
	public static function unusableNames(): array {
		return [
			'blank' => ['   '],
			'dot' => ['.'],
			'dot dot' => ['..'],
			'slash' => ['a/b'],
			'colon' => ['a:b'],
			'pipe' => ['a|b'],
			'nul byte' => ["a\0b"],
		];
	}//end unusableNames()

	/**
	 */
	#[DataProvider('unusableNames')]
	public function testAnUnusableNameIsRefusedWithBadName(string $name): void {
		try {
			$this->tree()->validName(name: $name);
			$this->fail('The name was accepted');
		} catch (InvalidArgumentException $e) {
			$this->assertSame(ObjectFolderBrowser::BAD_NAME, $e->getCode());
		}
	}//end testAnUnusableNameIsRefusedWithBadName()

	public function testATakenNameIsAConflict(): void {
		$this->root->method('nodeExists')->with('a.pdf')->willReturn(true);

		try {
			$this->tree()->assertFree(folder: $this->root, name: 'a.pdf');
			$this->fail('The taken name was accepted');
		} catch (ObjectFolderConflictException $e) {
			$this->assertSame(ObjectFolderBrowser::TAKEN, $e->getCode());
		}
	}//end testATakenNameIsAConflict()

	public function testAFreeNamePasses(): void {
		$this->root->method('nodeExists')->willReturn(false);

		$this->tree()->assertFree(folder: $this->root, name: 'a.pdf');
		$this->addToAssertionCount(1);
	}//end testAFreeNamePasses()

	public function testANodeBelowTheRootIsFound(): void {
		$file = $this->fileAt(id: 5, path: self::ROOT . '/docs/a.pdf');
		$this->root->method('getFirstNodeById')->with(5)->willReturn($file);

		$this->assertSame($file, $this->tree()->nodeIn(root: $this->root, nodeId: 5));
	}//end testANodeBelowTheRootIsFound()

	/**
	 * @return array<string, array{int, string|null}>
	 */
	public static function nodesOutsideTheFolder(): array {
		return [
			'zero id' => [0, null],
			'the root itself' => [1, null],
			'unknown id' => [9, null],
			'a sibling folder with the same prefix' => [9, self::ROOT . '-other/a.pdf'],
		];
	}//end nodesOutsideTheFolder()

	/**
	 */
	#[DataProvider('nodesOutsideTheFolder')]
	public function testANodeOutsideTheFolderIsNotFound(int $nodeId, ?string $path): void {
		$node = null;
		if ($path !== null) {
			$node = $this->fileAt(id: $nodeId, path: $path);
		}

		$this->root->method('getFirstNodeById')->willReturn($node);

		$this->expectException(NotFoundException::class);
		$this->tree()->nodeIn(root: $this->root, nodeId: $nodeId);
	}//end testANodeOutsideTheFolderIsNotFound()

	public function testARestrictedFileTheCallerMayNotReadIsNotFound(): void {
		$this->root->method('getFirstNodeById')->willReturn($this->fileAt(id: 5, path: self::ROOT . '/a.pdf'));
		$guard = $this->createMock(FileRestrictionGuard::class);
		$guard->method('mayRead')->with(5)->willReturn(false);

		$this->expectException(NotFoundException::class);
		$this->tree(restrictions: $guard)->nodeIn(root: $this->root, nodeId: 5);
	}//end testARestrictedFileTheCallerMayNotReadIsNotFound()

	public function testTheListingLeavesOutWhatTheGuardLeavesOut(): void {
		$open = $this->fileAt(id: 5, path: self::ROOT . '/open.pdf');
		$closed = $this->fileAt(id: 6, path: self::ROOT . '/closed.pdf');
		$this->root->method('getDirectoryListing')->willReturn([$open, $closed]);
		$guard = $this->createMock(FileRestrictionGuard::class);
		$guard->method('readableNodes')->with([$open, $closed])->willReturn([$open]);

		$this->assertSame([$open], $this->tree(restrictions: $guard)->readableListing(folder: $this->root));
		$this->assertSame([$open, $closed], $this->tree()->readableListing(folder: $this->root));
	}//end testTheListingLeavesOutWhatTheGuardLeavesOut()

	public function testANodeIsDescribedWithItsPathFromTheObjectFolder(): void {
		$file = $this->fileAt(id: 5, path: self::ROOT . '/docs/a.pdf');

		$this->assertSame(
			[
				'id' => 5,
				'name' => 'a.pdf',
				'type' => 'file',
				'mimetype' => 'application/pdf',
				'size' => 12,
				'mtime' => 1700000000,
				'path' => 'docs/a.pdf',
			],
			$this->tree()->describe(root: $this->root, node: $file)
		);
	}//end testANodeIsDescribedWithItsPathFromTheObjectFolder()

	public function testTheRootIsTheEmptyPathAndAFolderIsTypedFolder(): void {
		$this->root->method('getName')->willReturn('obj-1');

		$entry = $this->tree()->describe(root: $this->root, node: $this->root);

		$this->assertSame('', $entry['path']);
		$this->assertSame('folder', $entry['type']);
	}//end testTheRootIsTheEmptyPathAndAFolderIsTypedFolder()
}//end class
