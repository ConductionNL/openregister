<?php

/**
 * Where the sharer views come from: the account that gives them, and the object each one shows.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob\Support;

use OCA\OpenRegister\BackgroundJob\Support\SharerViewSource;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedFolderRootInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\Files\Folder;
use OCP\Files\Node;
use OCP\Files\NotFoundException;
use OCP\IUser;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(SharerViewSource::class)]
#[UsesClass(ObjectEntity::class)]
final class SharerViewSourceTest extends TestCase {
	private ManagedFolderRootInterface&MockObject $folders;
	private ObjectReaderInterface&MockObject $objects;

	protected function setUp(): void {
		$this->folders = $this->createMock(ManagedFolderRootInterface::class);
		$this->objects = $this->createMock(ObjectReaderInterface::class);
	}

	public function testTheOwnerIsTheUidOfTheFolderOwner(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('openregister');
		$this->folderOwnedBy($user);

		self::assertSame('openregister', $this->source()->owner());
	}

	public function testAFolderWithoutAnOwnerHasNoOwner(): void {
		$this->folderOwnedBy(null);

		self::assertNull($this->source()->owner());
	}

	public function testAFolderThatCannotBeResolvedThrows(): void {
		$this->folders->method('getOpenRegisterUserFolder')->willThrowException(new RuntimeException('no folder'));

		$this->expectException(RuntimeException::class);
		$this->source()->owner();
	}

	public function testAViewShowsTheObjectItsFolderIsNamedAfterReadWithoutRbacOrMultitenancy(): void {
		$object = new ObjectEntity();
		$this->objects->expects(self::once())->method('find')
			->with('object-1', null, null, false, false, false)
			->willReturn($object);

		self::assertSame($object, $this->source()->objectOf(view: $this->view('object-1')));
	}

	public function testAViewWhoseNodeIsMissingShowsNothingWithoutALookup(): void {
		$view = $this->createMock(IShare::class);
		$view->method('getNode')->willThrowException(new NotFoundException('gone'));
		$this->objects->expects(self::never())->method('find');

		self::assertNull($this->source()->objectOf(view: $view));
	}

	public function testAViewOnAnObjectThatIsGoneShowsNothing(): void {
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));

		self::assertNull($this->source()->objectOf(view: $this->view('object-1')));
	}

	public function testAFailedLookupIsThrown(): void {
		$this->objects->method('find')->willThrowException(new RuntimeException('database away'));

		$this->expectException(RuntimeException::class);
		$this->source()->objectOf(view: $this->view('object-1'));
	}

	private function folderOwnedBy(?IUser $user): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getOwner')->willReturn($user);
		$this->folders->method('getOpenRegisterUserFolder')->willReturn($folder);
	}

	private function view(string $nodeName): IShare&MockObject {
		$node = $this->createMock(Node::class);
		$node->method('getName')->willReturn($nodeName);
		$view = $this->createMock(IShare::class);
		$view->method('getNode')->willReturn($node);

		return $view;
	}

	private function source(): SharerViewSource {
		return new SharerViewSource(folders: $this->folders, objects: $this->objects);
	}
}
