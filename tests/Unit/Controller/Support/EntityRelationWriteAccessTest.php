<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;
use OCA\OpenRegister\Controller\Support\EntityRelationWriteAccess;
use OCA\OpenRegister\Db\EntityRelation;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Integrations\EmailLinkParentInterface;
use OCA\OpenRegister\Service\Object\PermissionHandler;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The entity-relation write check: which subject is asked, and what denies.
 */
final class EntityRelationWriteAccessTest extends TestCase {

	private IRootFolder&MockObject $rootFolder;

	private EmailLinkParentInterface&MockObject $emailLinks;

	private PermissionHandler&MockObject $permissions;

	private LoggerInterface&MockObject $logger;

	protected function setUp(): void {
		$this->rootFolder = $this->createMock(IRootFolder::class);
		$this->emailLinks = $this->createMock(EmailLinkParentInterface::class);
		$this->permissions = $this->createMock(PermissionHandler::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	private function access(): EntityRelationWriteAccess {
		return new EntityRelationWriteAccess(
			rootFolder: $this->rootFolder,
			permissionHandler: $this->permissions,
			catalog: new SchemaCatalog(
				registers: $this->createMock(RegisterMapper::class),
				schemas: $this->createMock(SchemaMapper::class),
				tables: $this->createMock(MagicMapper::class)
			),
			emailLinkParents: $this->emailLinks,
			logger: $this->logger,
		);
	}//end access()

	private function userFolderWith(array $nodes): void {
		$folder = $this->createMock(Folder::class);
		$folder->method('getById')->with(5)->willReturn($nodes);
		$this->rootFolder->method('getUserFolder')->with('alice')->willReturn($folder);
	}//end userFolderWith()

	public function testARelationWithoutASubjectIsDenied(): void {
		$this->permissions->expects($this->never())->method('hasPermission');

		$this->assertFalse($this->access()->allows(relation: new EntityRelation(), userId: 'alice'));
	}//end testARelationWithoutASubjectIsDenied()

	public function testAnUpdateableFileIsAllowed(): void {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(true);
		$this->userFolderWith(nodes: [$file]);
		$relation = new EntityRelation();
		$relation->setFileId(5);

		$this->assertTrue($this->access()->allows(relation: $relation, userId: 'alice'));
	}//end testAnUpdateableFileIsAllowed()

	public function testAReadOnlyFileIsDenied(): void {
		$file = $this->createMock(File::class);
		$file->method('isUpdateable')->willReturn(false);
		$this->userFolderWith(nodes: [$file]);
		$relation = new EntityRelation();
		$relation->setFileId(5);

		$this->assertFalse($this->access()->allows(relation: $relation, userId: 'alice'));
	}//end testAReadOnlyFileIsDenied()

	public function testAFileOutsideTheUsersFolderWithoutAnOwnerLookupIsDenied(): void {
		$this->userFolderWith(nodes: []);
		$relation = new EntityRelation();
		$relation->setFileId(5);

		$this->assertFalse($this->access()->allows(relation: $relation, userId: 'alice'));
	}//end testAFileOutsideTheUsersFolderWithoutAnOwnerLookupIsDenied()

	public function testAFolderLookupThatFailsIsDeniedWithAWarning(): void {
		$this->rootFolder->method('getUserFolder')->willThrowException(new \RuntimeException('no folder'));
		$this->logger->expects($this->once())->method('warning')
			->with('[EntityRelationsController] File-bound auth check raised exception, denying');
		$relation = new EntityRelation();
		$relation->setFileId(5);

		$this->assertFalse($this->access()->allows(relation: $relation, userId: 'alice'));
	}//end testAFolderLookupThatFailsIsDeniedWithAWarning()

	public function testAnEmailLinkWithoutAParentObjectIsDenied(): void {
		$this->emailLinks->method('parentOf')->with(7)->willReturn(['objectUuid' => null, 'registerId' => null]);
		$this->logger->expects($this->once())->method('info')
			->with(
				'[EntityRelationsController] Email-bound PATCH denied — EmailLink has no parent object',
				$this->callback(static fn (array $context): bool => $context['email_id'] === 7 && $context['actor'] === 'alice')
			);
		$relation = new EntityRelation();
		$relation->setEmailId(7);

		$this->assertFalse($this->access()->allows(relation: $relation, userId: 'alice'));
	}//end testAnEmailLinkWithoutAParentObjectIsDenied()
}//end class
