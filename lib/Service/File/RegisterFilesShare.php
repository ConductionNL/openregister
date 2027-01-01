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
use OCA\OpenRegister\Kernel\Contracts\Core\ManagedRegisterFoldersInterface;
use OCP\Constants;
use OCP\Files\Folder;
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
	 * @param RegisterFilesShareRefusals      $refusals     The reasons the share is refused: group, schema authorisation, multitenancy.
	 * @param IShareManager                   $shareManager Nextcloud's share manager.
	 * @param LoggerInterface                 $logger       Logs refusals and share changes.
	 */
	public function __construct(
		private readonly ManagedRegisterFoldersInterface $folders,
		private readonly RegisterFilesShareRefusals $refusals,
		private readonly IShareManager $shareManager,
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

		$reasons = $this->refusals->refusals(register: $register, setting: $setting);
		if ($reasons !== []) {
			return $this->refuse(shares: $ours, context: ['register' => $register->getId(), 'group' => $setting['group'], 'reasons' => $reasons]);
		}

		return $this->ensureShared(folder: $folder, setting: $setting, ours: $ours);
	}//end reconcileFolder()

	/**
	 * Keep the first of our shares that matches the setting, or create one when none does.
	 *
	 * @param Folder                                   $folder  The register folder.
	 * @param array{group: string, permission: string} $setting The parsed setting.
	 * @param list<IShare>                             $ours    Our current group shares.
	 *
	 * @return array{state: string, reasons: list<string>} The folder is shared, with no refusal.
	 */
	private function ensureShared(Folder $folder, array $setting, array $ours): array {
		if ($this->keepFirstMatch(shares: $ours, setting: $setting) === false) {
			$this->createShare(folder: $folder, setting: $setting);
		}

		return $this->result(state: self::SHARED, reasons: []);
	}//end ensureShared()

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
