<?php

/**
 * Gets the openregister account ready for the object file move.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/file-actions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCP\Encryption\IManager as IEncryptionManager;
use OCP\IConfig;
use OCP\IUser;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Gives the openregister account an unlimited quota unless an admin set one, and logs encryption.
 *
 * @spec openspec/specs/file-actions/spec.md
 */
class ObjectFileMoveAccountPreparer {

	/**
	 * Constructor.
	 *
	 * @param IConfig            $config            Reads whether an admin set the account's quota.
	 * @param IEncryptionManager $encryptionManager Tells whether server-side encryption is on.
	 * @param LoggerInterface    $logger            Records what was done.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly IEncryptionManager $encryptionManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Prepare the account: unlimited quota unless set, and a log line when files are re-encrypted.
	 *
	 * @param IUser $account The openregister account.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	public function prepare(IUser $account): void {
		$this->ensureUnlimitedQuota(account: $account);
		$this->noteEncryption();
	}//end prepare()

	/**
	 * Log that moved files are re-encrypted, when server-side encryption is on.
	 *
	 * @return void
	 */
	private function noteEncryption(): void {
		if ($this->encryptionManager->isEnabled() === true) {
			$this->logger->info(
				message: '[ObjectFileMigration] Server-side encryption is on: moved files are re-encrypted for the openregister account.',
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end noteEncryption()

	/**
	 * Give the openregister account an unlimited quota, unless an admin set one.
	 *
	 * @param IUser $account The openregister account.
	 *
	 * @return void
	 */
	private function ensureUnlimitedQuota(IUser $account): void {
		try {
			// The raw value: IUser::getQuota() resolves `default` to the
			// instance default, which would hide whether an admin set one.
			if ($this->config->getUserValue($account->getUID(), 'files', 'quota', 'default') === 'default') {
				$account->setQuota('none');
			}
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[ObjectFileMigration] Could not set the openregister quota: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
		}
	}//end ensureUnlimitedQuota()
}//end class
