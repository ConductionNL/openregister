<?php
/**
 * OpenRegister Example Set Run Passwords
 *
 * The passwords of an example-set run: the caller's run password unsealed for
 * the run, the passwords the install made sealed into the record, and those
 * read back once for the administrator.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-run-password-is-given-to-the-sets-own-accounts-and-never-recorded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Seals and unseals the passwords of a run with ICrypto; a password that cannot
 * be read is logged and treated as absent, never guessed.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-run-password-is-given-to-the-sets-own-accounts-and-never-recorded
 */
final class ExampleSetRunPasswords {

	/**
	 * Constructor.
	 *
	 * @param ICrypto         $crypto Seals the passwords in the run record.
	 * @param LoggerInterface $logger Records a password that cannot be read, never the password.
	 */
	public function __construct(
		private readonly ICrypto $crypto,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The run password, unsealed; '' when the run has none or it cannot be read.
	 *
	 * @param array<string, mixed> $run The queued record.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-run-password-is-given-to-the-sets-own-accounts-and-never-recorded
	 */
	public function taken(array $run): string {
		if (is_string($run['password'] ?? null) === false || $run['password'] === '') {
			return '';
		}

		try {
			return $this->crypto->decrypt($run['password']);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ExampleSetAdminService] The run password of an example set could not be read; new accounts get one each',
				['app' => AppIdentity::APP_ID, 'set' => (string) ($run['set'] ?? ''), 'exception' => $e->getMessage()]
			);
			return '';
		}
	}//end taken()

	/**
	 * The record with the made passwords sealed in it and the new account names listed.
	 *
	 * @param array<string, mixed> $run       The finished record.
	 * @param array<mixed>         $passwords The made passwords by account name.
	 *
	 * @return array<string, mixed> The record, unchanged when no password was made.
	 */
	public function withNewAccounts(array $run, array $passwords): array {
		if ($passwords === []) {
			return $run;
		}

		$run['passwords']   = $this->crypto->encrypt(json_encode($passwords, JSON_THROW_ON_ERROR));
		$run['newAccounts'] = array_keys($passwords);
		return $run;
	}//end withNewAccounts()

	/**
	 * Decrypt the sealed passwords; a password that cannot be read is reported as lost, never guessed.
	 *
	 * @param string $sealed The ICrypto ciphertext.
	 *
	 * @return array<string, string> Password by account id.
	 */
	public function opened(string $sealed): array {
		try {
			$passwords = json_decode($this->crypto->decrypt($sealed), true, 4, JSON_THROW_ON_ERROR);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[ExampleSetAdminService] The new passwords of an example set could not be read',
				['app' => AppIdentity::APP_ID, 'exception' => $e->getMessage()]
			);
			return [];
		}

		return array_map('strval', (array) $passwords);
	}//end opened()
}//end class
