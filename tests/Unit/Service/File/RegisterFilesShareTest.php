<?php

/**
 * RegisterFilesShare keeps one group share of a register folder in line with its setting (#4473).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\File;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\File\FolderManagementHandler;
use OCA\OpenRegister\Service\File\RegisterFilesShare;
use OCA\OpenRegister\Service\File\RegisterFilesSharePolicy;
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

#[CoversClass(RegisterFilesShare::class)]
#[UsesClass(RegisterFilesSharePolicy::class)]
#[UsesClass(Register::class)]
#[UsesClass(Schema::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\File\RegisterFilesShareRefusals::class)]
class RegisterFilesShareTest extends TestCase {

	/**
	 * Shares the manager deleted.
	 *
	 * @var list<IShare>
	 */
	private array $deleted = [];

	/**
	 * Shares the manager created.
	 *
	 * @var list<IShare>
	 */
	private array $created = [];

	/**
	 * A share double.
	 *
	 * @param string $group       The group it is shared with.
	 * @param int    $permissions Its permission bits.
	 *
	 * @return IShare
	 */
	private function share(string $group, int $permissions): IShare {
		$share = $this->createMock(IShare::class);
		$share->method('getSharedWith')->willReturn($group);
		$share->method('getPermissions')->willReturn($permissions);
		return $share;
	}//end share()

	/**
	 * The service over doubles.
	 *
	 * @param list<IShare>              $ours          The group shares the openregister account made.
	 * @param array<string, mixed>|null $authorization The one schema's authorization block.
	 * @param bool                      $groupExists   Whether the group exists.
	 *
	 * @return RegisterFilesShare
	 */
	private function service(array $ours, ?array $authorization = ['read' => ['team']], bool $groupExists = true): RegisterFilesShare {
		$folders = $this->createMock(FolderManagementHandler::class);
		$folders->method('getRegisterFolderById')->willReturn($this->createMock(Folder::class));

		$schema = new Schema();
		$schema->setSlug('cases');
		$schema->setAuthorization($authorization);
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findMultiple')->willReturn([$schema]);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('{"enabled": false}');

		$manager = $this->createMock(IShareManager::class);
		$manager->method('getSharesBy')->willReturn($ours);
		$manager->method('newShare')->willReturnCallback(fn (): IShare => $this->createMock(IShare::class));
		$manager->method('deleteShare')->willReturnCallback(
			function (IShare $share): void {
				$this->deleted[] = $share;
			}
		);
		$manager->method('createShare')->willReturnCallback(
			function (IShare $share): IShare {
				$this->created[] = $share;
				return $share;
			}
		);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturn($groupExists);

		return new RegisterFilesShare(
			folders: $folders,
			refusals: new \OCA\OpenRegister\Service\File\RegisterFilesShareRefusals(
				schemas: $schemas,
				appConfig: $appConfig,
				groupManager: $groups
			),
			shareManager: $manager,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end service()

	/**
	 * A register with the given setting.
	 *
	 * @param array<string, mixed>|null $setting The filesShare setting, or null for none.
	 *
	 * @return Register
	 */
	private function register(?array $setting): Register {
		$register = new Register();
		$register->setSchemas([1]);
		$configuration = [];
		if ($setting !== null) {
			$configuration['filesShare'] = $setting;
		}

		$register->setConfiguration($configuration);
		return $register;
	}//end register()

	/**
	 * A covered setting with no share yet creates one read-only group share.
	 *
	 * @return void
	 */
	public function testACoveredSettingCreatesOneShare(): void {
		$result = $this->service(ours: [])->reconcile($this->register(['group' => 'team']));
		$this->assertSame(['state' => RegisterFilesShare::SHARED, 'reasons' => []], $result);
		$this->assertCount(1, $this->created);
		$this->assertSame([], $this->deleted);
	}//end testACoveredSettingCreatesOneShare()

	/**
	 * A matching share is kept; a stale one of ours (other group) is removed.
	 *
	 * @return void
	 */
	public function testAMatchingShareIsKeptAndAStaleOneRemoved(): void {
		$match = $this->share('team', Constants::PERMISSION_READ);
		$stale = $this->share('old-team', Constants::PERMISSION_READ);
		$this->service(ours: [$stale, $match])->reconcile($this->register(['group' => 'team']));
		$this->assertSame([], $this->created);
		$this->assertSame([$stale], $this->deleted);
	}//end testAMatchingShareIsKeptAndAStaleOneRemoved()

	/**
	 * Switching off removes our shares only (the manager lists only ours).
	 *
	 * @return void
	 */
	public function testSwitchingOffRemovesOurShare(): void {
		$ours   = $this->share('team', Constants::PERMISSION_READ);
		$result = $this->service(ours: [$ours])->reconcile($this->register(null));
		$this->assertSame(RegisterFilesShare::OFF, $result['state']);
		$this->assertSame([$ours], $this->deleted);
		$this->assertSame([], $this->created);
	}//end testSwitchingOffRemovesOurShare()

	/**
	 * A rule that no longer covers the group removes the share and says why.
	 *
	 * @return void
	 */
	public function testANarrowedRuleRemovesTheShare(): void {
		$ours    = $this->share('team', Constants::PERMISSION_READ);
		$service = $this->service(ours: [$ours], authorization: ['read' => [['group' => 'team', 'match' => ['status' => 'open']]]]);
		$result  = $service->reconcile($this->register(['group' => 'team']));
		$this->assertSame(RegisterFilesShare::REFUSED, $result['state']);
		$this->assertSame(['schema cases does not grant read to team without a condition'], $result['reasons']);
		$this->assertSame([$ours], $this->deleted);
		$this->assertSame([], $this->created);
	}//end testANarrowedRuleRemovesTheShare()

	/**
	 * A missing group refuses; an edit setting on a read share replaces it.
	 *
	 * @return void
	 */
	public function testAMissingGroupRefusesAndAnEditSettingReplacesAReadShare(): void {
		$result = $this->service(ours: [], groupExists: false)->reconcile($this->register(['group' => 'team']));
		$this->assertSame(['group team does not exist'], $result['reasons']);

		$read = $this->share('team', Constants::PERMISSION_READ);
		$this->service(ours: [$read], authorization: ['read' => ['team'], 'update' => ['team']])
			->reconcile($this->register(['group' => 'team', 'permission' => 'edit']));
		$this->assertSame([$read], $this->deleted);
		$this->assertCount(1, $this->created);
	}//end testAMissingGroupRefusesAndAnEditSettingReplacesAReadShare()
}//end class
