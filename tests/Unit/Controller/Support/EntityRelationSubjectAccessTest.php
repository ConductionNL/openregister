<?php

/**
 * EntityRelationSubjectAccess decides whether a user may write a relation's parent file or object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\EntityRelationSubjectAccess;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Controller\Support\EntityRelationSubjectAccess
 */
final class EntityRelationSubjectAccessTest extends TestCase {

	public function testARelationWithoutASubjectIsDenied(): void {
		$this->assertFalse($this->access(root: $this->createMock(IRootFolder::class))->canWrite(new EntityRelation(), 'alice'));
	}

	public function testAFileRelationFollowsTheFilesUpdateRight(): void {
		$writable = $this->createMock(File::class);
		$writable->method('isUpdateable')->willReturn(true);
		$readOnly = $this->createMock(File::class);
		$readOnly->method('isUpdateable')->willReturn(false);
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->willReturnMap([[7, [$writable]], [8, [$readOnly]]]);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->with('alice')->willReturn($folder);

		$access = $this->access(root: $root);

		$this->assertTrue($access->canWrite($this->onFile(fileId: 7), 'alice'));
		$this->assertFalse($access->canWrite($this->onFile(fileId: 8), 'alice'));
	}

	public function testAFileLookupThatFailsIsDeniedAndLogged(): void {
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willThrowException(new RuntimeException('storage down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->assertFalse($this->access(root: $root, logger: $logger)->canWrite($this->onFile(fileId: 7), 'alice'));
	}

	private function onFile(int $fileId): EntityRelation {
		$relation = new EntityRelation();
		$relation->setFileId($fileId);
		return $relation;
	}

	private function access(IRootFolder $root, ?LoggerInterface $logger=null): EntityRelationSubjectAccess {
		return new EntityRelationSubjectAccess(
			rootFolder: $root,
			permissionHandler: $this->createMock(ObjectAccessInterface::class),
			catalog: $this->createMock(RegisterSchemaCatalogInterface::class),
			emailLinkParents: $this->createMock(EmailLinkParentInterface::class),
			logger: ($logger ?? $this->createMock(LoggerInterface::class)),
			fileOwners: null
		);
	}
}
