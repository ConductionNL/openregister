<?php

/**
 * Keeps a register's opt-in share into Files in line with its setting and the object rules (#4473).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedRegisterFoldersInterface;
use OCP\Constants;
use OCP\Files\Folder;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\Share\IManager as IShareManager;
use OCP\Share\IShare;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Creates, keeps or removes the one group share of a register folder that `configuration.filesShare` asks for.
 *
 * The share is made by the `openregister` account, which owns every register folder.
 * Only group shares that account made on the folder are ever changed or removed; a
 * share an admin made by hand stays. Every call re-runs the widening check of
 * {@see RegisterFilesSharePolicy}, so calling it again after a rule change (the
 * daily reconcile) removes a share the rules no longer cover.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Folder, schemas, settings, shares and groups are each one step of the reconcile.
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */
final class RegisterFilesShare {

	/**
	 * Result state: a share exists that matches the setting.
	 */
	public const SHARED = 'shared';

	/**
	 * Result state: no setting, and no share of ours is left.
	 */
	public const OFF = 'off';

	/**
	 * Result state: the setting asks for a share the rules do not cover; none is left.
	 */
	public const REFUSED = 'refused';

	/**
	 * The widening check.
	 *
	 * @var RegisterFilesSharePolicy
	 */
	private RegisterFilesSharePolicy $policy;

	/**
	 * Constructor.
	 *
	 * @param ManagedRegisterFoldersInterface $folders      Finds the register folder in the openregister home.
	 * @param SchemaMapperInterface   $schemas      Loads the register's schemas.
	 * @param IAppConfig              $appConfig    Holds the multitenancy setting.
	 * @param IShareManager           $shareManager Nextcloud's share manager.
	 * @param IGroupManager           $groupManager Checks the group exists.
	 * @param LoggerInterface         $logger       Logs refusals and share changes.
	 */
	public function __construct(
		private readonly ManagedRegisterFoldersInterface $folders,
		private readonly SchemaMapperInterface $schemas,
		private readonly IAppConfig $appConfig,
		private readonly IShareManager $shareManager,
		private readonly IGroupManager $groupManager,
		private readonly LoggerInterface $logger,
	) {
		$this->policy = new RegisterFilesSharePolicy();
	}//end __construct()

	/**
	 * Bring the register's share in line with its setting and the current rules.
	 *
	 * @param Register $register The register.
	 *
	 * @return array{state: string, reasons: list<string>} What is true afterwards, and why a share was refused.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
	 */
	public function reconcile(Register $register): array {
		$folder = $this->folders->getRegisterFolderById(register: $register);
		if ($folder === null) {
			return $this->result(state: self::REFUSED, reasons: ['the register has no folder']);
		}

		return $this->reconcileFolder(register: $register, folder: $folder);
	}//end reconcile()

	/**
	 * Bring the shares of the register's folder in line with its setting and the current rules.
	 *
	 * @param Register $register The register.
	 * @param Folder   $folder   Its folder.
	 *
	 * @return array{state: string, reasons: list<string>} What is true afterwards, and why a share was refused.
	 */
	private function reconcileFolder(Register $register, Folder $folder): array {
		$setting = $this->policy->settingOf(configuration: $register->getConfiguration());
		$ours    = $this->ourShares(folder: $folder);
		if ($setting === null) {
			$this->remove(shares: $ours);
			return $this->result(state: self::OFF, reasons: []);
		}

		$reasons = $this->refusals(register: $register, setting: $setting);
		if ($reasons !== []) {
			return $this->refuse(shares: $ours, context: ['register' => $register->getId(), 'group' => $setting['group'], 'reasons' => $reasons]);
		}

		$this->keepOne(folder: $folder, shares: $ours, setting: $setting);
		return $this->result(state: self::SHARED, reasons: []);
	}//end reconcileFolder()

	/**
	 * Remove our shares and log why the setting was refused.
	 *
	 * @param list<IShare>                                                $shares  Our current group shares.
	 * @param array{register: mixed, group: string, reasons: list<string>} $context The register, the group and the refusals.
	 *
	 * @return array{state: string, reasons: list<string>}
	 */
	private function refuse(array $shares, array $context): array {
		$this->remove(shares: $shares);
		$this->logger->warning('[RegisterFilesShare] share into Files refused', $context);

		return $this->result(state: self::REFUSED, reasons: $context['reasons']);
	}//end refuse()

	/**
	 * Why the setting may not be honoured: a missing group, or the policy's refusals.
	 *
	 * @param Register                                 $register The register.
	 * @param array{group: string, permission: string} $setting  The parsed setting.
	 *
	 * @return list<string>
	 */
	private function refusals(Register $register, array $setting): array {
		if ($this->groupManager->groupExists($setting['group']) === false) {
			return ['group ' . $setting['group'] . ' does not exist'];
		}

		return $this->policy->refusals(
			setting: $setting,
			schemas: $this->authorizationBlocks(register: $register),
			multitenancy: $this->isMultiTenancyEnabled()
		);
	}//end refusals()

	/**
	 * The authorization block of each of the register's schemas, by slug (or title, or id).
	 *
	 * @param Register $register The register.
	 *
	 * @return array<string, mixed>
	 */
	private function authorizationBlocks(Register $register): array {
		$blocks = [];
		$ids    = array_values(array_filter(array_map('strval', $register->getSchemas()), static fn (string $id): bool => $id !== ''));
		foreach ($this->schemas->findMultiple(ids: $ids, _rbac: false, _multitenancy: false) as $schema) {
			$label          = (string)($schema->getSlug() ?? $schema->getTitle() ?? $schema->getId());
			$blocks[$label] = $schema->getAuthorization();
		}

		return $blocks;
	}//end authorizationBlocks()

	/**
	 * Whether multitenancy is on (the same app setting the settings page writes).
	 *
	 * @return bool
	 */
	private function isMultiTenancyEnabled(): bool {
		$config = json_decode($this->appConfig->getValueString(AppIdentity::APP_ID, 'multitenancy', ''), true);
		return is_array($config) === true && ($config['enabled'] ?? false) === true;
	}//end isMultiTenancyEnabled()

	/**
	 * Keep exactly one share of ours that matches the setting; remove the rest, create it if missing.
	 *
	 * @param Folder                                   $folder  The register folder.
	 * @param list<IShare>                             $shares  Our current group shares on it.
	 * @param array{group: string, permission: string} $setting The parsed setting.
	 *
	 * @return void
	 */
	private function keepOne(Folder $folder, array $shares, array $setting): void {
		if ($this->keepFirstMatch(shares: $shares, setting: $setting) === false) {
			$this->createShare(folder: $folder, setting: $setting);
		}
	}//end keepOne()

	/**
	 * Keep the first share that matches the setting and remove every other one.
	 *
	 * @param list<IShare>                             $shares  Our current group shares.
	 * @param array{group: string, permission: string} $setting The parsed setting.
	 *
	 * @return bool Whether a matching share was kept.
	 */
	private function keepFirstMatch(array $shares, array $setting): bool {
		$permissions = self::permissionsFor(permission: $setting['permission']);
		$kept        = false;
		foreach ($shares as $share) {
			if ($kept === false && $share->getSharedWith() === $setting['group'] && $share->getPermissions() === $permissions) {
				$kept = true;
				continue;
			}

			$this->remove(shares: [$share]);
		}

		return $kept;
	}//end keepFirstMatch()

	/**
	 * Share the register folder with the setting's group, owned by the document store account.
	 *
	 * @param Folder                                   $folder  The register folder.
	 * @param array{group: string, permission: string} $setting The parsed setting.
	 *
	 * @return void
	 */
	private function createShare(Folder $folder, array $setting): void {
		$share = $this->shareManager->newShare();
		$share->setNode($folder);
		$share->setShareType(IShare::TYPE_GROUP);
		$share->setSharedWith($setting['group']);
		$share->setSharedBy(DocumentStore::ACCOUNT);
		$share->setShareOwner(DocumentStore::ACCOUNT);
		$share->setPermissions(self::permissionsFor(permission: $setting['permission']));
		$this->shareManager->createShare($share);
		$this->logger->info(
			'[RegisterFilesShare] register folder shared into Files',
			['folder' => $folder->getId(), 'group' => $setting['group'], 'permission' => $setting['permission']]
		);
	}//end createShare()

	/**
	 * The Nextcloud permission bits for a setting: read only, or read with edit (no re-share).
	 *
	 * @param string $permission The setting's permission (read or edit).
	 *
	 * @return int
	 */
	private static function permissionsFor(string $permission): int {
		if ($permission === 'edit') {
			return Constants::PERMISSION_READ | Constants::PERMISSION_UPDATE | Constants::PERMISSION_CREATE | Constants::PERMISSION_DELETE;
		}

		return Constants::PERMISSION_READ;
	}//end permissionsFor()

	/**
	 * The group shares the openregister account made on the folder.
	 *
	 * @param Folder $folder The register folder.
	 *
	 * @return list<IShare>
	 */
	private function ourShares(Folder $folder): array {
		return array_values(
			$this->shareManager->getSharesBy(DocumentStore::ACCOUNT, IShare::TYPE_GROUP, $folder, false, -1)
		);
	}//end ourShares()

	/**
	 * Remove shares, logging a share that could not be removed.
	 *
	 * @param list<IShare> $shares The shares to remove.
	 *
	 * @return void
	 */
	private function remove(array $shares): void {
		foreach ($shares as $share) {
			try {
				$this->shareManager->deleteShare($share);
			} catch (Throwable $throwable) {
				$this->logger->error(
					'[RegisterFilesShare] could not remove a register share',
					['share' => $share->getId(), 'error' => $throwable->getMessage()]
				);
			}
		}
	}//end remove()

	/**
	 * The result shape.
	 *
	 * @param string       $state   One of the state constants.
	 * @param list<string> $reasons Why a share was refused.
	 *
	 * @return array{state: string, reasons: list<string>}
	 */
	private function result(string $state, array $reasons): array {
		return ['state' => $state, 'reasons' => $reasons];
	}//end result()
}//end class
