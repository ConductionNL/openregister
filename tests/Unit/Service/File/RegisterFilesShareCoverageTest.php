<?php

/**
 * RegisterFilesShare: a register without a folder, and a share the manager will not remove.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\RegisterFilesShare;
use OCA\OpenRegister\Service\File\RegisterFilesSharePolicy;
use OCP\Files\Folder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(RegisterFilesShare::class)]
#[UsesClass(RegisterFilesSharePolicy::class)]
#[UsesClass(Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesShareRefusals::class)]
class RegisterFilesShareCoverageTest extends TestCase {

	private function service(?Folder $folder, IShareManager $manager, LoggerInterface $logger): RegisterFilesShare {
		$folders = $this->createMock(FolderManagementHandler::class);
		$folders->method('getRegisterFolderById')->willReturn($folder);

		return new RegisterFilesShare(
			folders: $folders,
			refusals: new \OCA\OpenRegister\Service\File\RegisterFilesShareRefusals(
				schemas: $this->createMock(SchemaMapper::class),
				appConfig: $this->createMock(IAppConfig::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			shareManager: $manager,
			logger: $logger
		);
	}//end service()

	public function testARegisterWithoutAFolderIsRefusedWithoutTouchingShares(): void {
		$manager = $this->createMock(IShareManager::class);
		$manager->expects($this->never())->method('getSharesBy');
		$manager->expects($this->never())->method('deleteShare');

		$register = new Register();
		$register->setConfiguration(['filesShare' => ['group' => 'team']]);

		$result = $this->service(null, $manager, $this->createMock(LoggerInterface::class))->reconcile($register);

		$this->assertSame(['state' => RegisterFilesShare::REFUSED, 'reasons' => ['the register has no folder']], $result);
	}//end testARegisterWithoutAFolderIsRefusedWithoutTouchingShares()

	public function testAShareThatCannotBeRemovedIsLoggedAndTheRestStillRemoved(): void {
		$broken = $this->createMock(IShare::class);
		$broken->method('getId')->willReturn('41');
		$fine = $this->createMock(IShare::class);
		$fine->method('getId')->willReturn('42');

		$removed = [];
		$manager = $this->createMock(IShareManager::class);
		$manager->method('getSharesBy')->willReturn([$broken, $fine]);
		$manager->expects($this->exactly(2))->method('deleteShare')->willReturnCallback(
			static function (IShare $share) use ($broken, &$removed): void {
				if ($share === $broken) {
					throw new RuntimeException('locked');
				}

				$removed[] = $share->getId();
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'[RegisterFilesShare] could not remove a register share',
			['share' => '41', 'error' => 'locked']
		);

		$register = new Register();
		$register->setConfiguration([]);

		$result = $this->service($this->createMock(Folder::class), $manager, $logger)->reconcile($register);

		$this->assertSame(RegisterFilesShare::OFF, $result['state']);
		$this->assertSame(['42'], $removed);
	}//end testAShareThatCannotBeRemovedIsLoggedAndTheRestStillRemoved()
}//end class
