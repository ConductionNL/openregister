<?php

/**
 * An open register is shared with its group read only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\RegisterFilesShare;
use OCA\OpenRegister\Service\File\RegisterFilesShareRefusals;
use OCP\Constants;
use OCP\Files\Folder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/file-actions/spec.md#scenario-an-open-register-is-shared-read-only
 */
#[CoversClass(RegisterFilesShare::class)]
#[UsesClass(RegisterFilesShareRefusals::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesSharePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
class RegisterFilesShareReadOnlyTest extends TestCase {

	/**
	 * Share the team group through a register whose schema reads to authenticated users, and report what the share was given.
	 *
	 * @return array{state: string, reasons: array<int, string>, with: string, permissions: int, type: int, created: int}
	 */
	private function sharedReadOnly(): array {
		$folders = $this->createMock(originalClassName: FolderManagementHandler::class);
		$folders->method('getRegisterFolderById')->willReturn(value: $this->createMock(originalClassName: Folder::class));

		$schema = new Schema();
		$schema->setSlug('cases');
		$schema->setAuthorization(['read' => ['authenticated']]);
		$schemas = $this->createMock(originalClassName: SchemaMapper::class);
		$schemas->method('findMultiple')->willReturn(value: [$schema]);

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturn(value: '{"enabled": false}');

		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('groupExists')->willReturn(value: true);

		$seen  = ['with' => '', 'permissions' => -1, 'type' => -1, 'created' => 0];
		$share = $this->createMock(originalClassName: IShare::class);
		$share->method('setSharedWith')->willReturnCallback(
			callback: function (string $group) use (&$seen, $share): IShare {
				$seen['with'] = $group;
				return $share;
			}
		);
		$share->method('setShareType')->willReturnCallback(
			callback: function (int $type) use (&$seen, $share): IShare {
				$seen['type'] = $type;
				return $share;
			}
		);
		$share->method('setPermissions')->willReturnCallback(
			callback: function (int $permissions) use (&$seen, $share): IShare {
				$seen['permissions'] = $permissions;
				return $share;
			}
		);

		$manager = $this->createMock(originalClassName: IShareManager::class);
		$manager->method('getSharesBy')->willReturn(value: []);
		$manager->method('newShare')->willReturn(value: $share);
		$manager->method('createShare')->willReturnCallback(
			callback: function (IShare $created) use (&$seen): IShare {
				$seen['created']++;
				return $created;
			}
		);

		$service = new RegisterFilesShare(
			folders: $folders,
			refusals: new RegisterFilesShareRefusals(schemas: $schemas, appConfig: $appConfig, groupManager: $groups),
			shareManager: $manager,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$register = new Register();
		$register->setSchemas([1]);
		$register->setConfiguration(['filesShare' => ['group' => 'team', 'permission' => 'read']]);

		return [...$service->reconcile(register: $register), ...$seen];
	}//end sharedReadOnly()

	/**
	 * The team group gets the register folder as one group share with the read permission only.
	 *
	 * @return void
	 */
	public function testAnOpenRegisterIsSharedWithTheGroupReadOnly(): void {
		$result = $this->sharedReadOnly();

		$this->assertSame(expected: RegisterFilesShare::SHARED, actual: $result['state']);
		$this->assertSame(expected: [], actual: $result['reasons']);
		$this->assertSame(expected: 1, actual: $result['created']);
		$this->assertSame(expected: 'team', actual: $result['with']);
		$this->assertSame(expected: IShare::TYPE_GROUP, actual: $result['type']);
		$this->assertSame(expected: Constants::PERMISSION_READ, actual: $result['permissions']);
	}//end testAnOpenRegisterIsSharedWithTheGroupReadOnly()
}//end class
