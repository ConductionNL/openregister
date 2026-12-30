<?php

/**
 * File search hits on an object's file follow the object's read rule.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-reading-an-objects-files-follows-the-objects-read-rule-req-ofoa-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Service\File\FileReadScope;
use OCA\OpenRegister\Files\Service\File\FileReadScopeRules;
use OCA\OpenRegister\Files\Service\File\FileReadScopeTree;
use OCA\OpenRegister\Files\Service\File\ObjectFileAccess;
use OCA\OpenRegister\Service\FileService;
use OCP\Files\File;
use OCP\Files\Folder;
use OCP\Files\IRootFolder;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * A handler gets the hit on the intake's attachment, a non-member does not.
 */
#[CoversClass(\OCA\OpenRegister\Files\Service\File\FileReadScope::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\FileReadScopeTree::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\FileReadScopeRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class FileReadScopeManagedFileTest extends TestCase {

	/**
	 * A read scope for a caller whose object read verdict is $mayRead.
	 *
	 * @param bool $mayRead The object read rule's answer.
	 *
	 * @return FileReadScope
	 */
	private function scopeWhereObjectIs(bool $mayRead): FileReadScope {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('caller');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		// The file is not in the caller's own tree: it is in the openregister home.
		$ownTree = $this->createMock(Folder::class);
		$ownTree->method('getFirstNodeById')->willReturn(null);
		$root = $this->createMock(IRootFolder::class);
		$root->method('getUserFolder')->willReturn($ownTree);

		$attachment = $this->createMock(File::class);
		$fileService = $this->createMock(FileService::class);
		$fileService->method('getFileById')->willReturnCallback(
			static fn (int $id): ?File => ($id === 901 ? $attachment : null)
		);
		$fileService->method('isManagedFile')->willReturn(true);
		$fileService->method('findObjectForFile')->willReturn(new ObjectEntity());

		$access = $this->createMock(ObjectFileAccess::class);
		$access->method('mayRead')->willReturn($mayRead);

		return new FileReadScope(
			tree: new FileReadScopeTree(
				rootFolder: $root,
				userSession: $session
			),
			rules: new FileReadScopeRules(
				objectFileAccess: $access
			),
			logger: new NullLogger(),
			fileService: $fileService
		);
	}//end scopeWhereObjectIs()

	public function testAHandlerKeepsTheHitOnTheIntakesAttachment(): void {
		$hits = [['entity_type' => 'file', 'entity_id' => 901, 'text' => 'aanvraag']];

		$this->assertSame($hits, $this->scopeWhereObjectIs(true)->readableResults($hits));
	}//end testAHandlerKeepsTheHitOnTheIntakesAttachment()

	public function testANonMemberLosesTheHit(): void {
		$hits = [['entity_type' => 'file', 'entity_id' => 901, 'text' => 'aanvraag']];

		$this->assertSame([], $this->scopeWhereObjectIs(false)->readableResults($hits));
	}//end testANonMemberLosesTheHit()

	/**
	 * No hits asks nobody: not the session, not the file tree.
	 *
	 * @return void
	 */
	public function testNoHitsAsksNothing(): void {
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->expects($this->never())->method('getUser');
		$scope = new FileReadScope(
			tree: new FileReadScopeTree(rootFolder: $this->createMock(originalClassName: IRootFolder::class), userSession: $session),
			rules: new FileReadScopeRules(objectFileAccess: $this->createMock(originalClassName: ObjectFileAccess::class)),
			logger: new NullLogger()
		);

		$this->assertSame(expected: [], actual: $scope->readableResults(results: []));
	}//end testNoHitsAsksNothing()

	/**
	 * Without the object-store reader no file is an object's file: only the caller's own tree answers.
	 *
	 * @return void
	 */
	public function testWithoutTheObjectStoreReaderAHitOutsideTheCallersTreeIsDropped(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('caller');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$ownTree = $this->createMock(originalClassName: Folder::class);
		$ownTree->method('getFirstNodeById')->willReturnMap([[901, null], [902, $this->createMock(originalClassName: File::class)]]);
		$root = $this->createMock(originalClassName: IRootFolder::class);
		$root->method('getUserFolder')->willReturn($ownTree);
		$access = $this->createMock(originalClassName: ObjectFileAccess::class);
		$access->expects($this->never())->method('mayRead');
		$scope = new FileReadScope(
			tree: new FileReadScopeTree(rootFolder: $root, userSession: $session),
			rules: new FileReadScopeRules(objectFileAccess: $access),
			logger: new NullLogger()
		);
		$own  = ['entity_type' => 'file', 'entity_id' => 902];
		$hits = [['entity_type' => 'file', 'entity_id' => 901], $own];

		$this->assertSame(expected: [$own], actual: $scope->readableResults(results: $hits));
	}//end testWithoutTheObjectStoreReaderAHitOutsideTheCallersTreeIsDropped()
}//end class
