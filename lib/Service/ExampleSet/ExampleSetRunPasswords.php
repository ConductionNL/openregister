<?php

/**
 * OpenRegister Example Set Run Passwords
 *
 * Unseals the passwords an example-set run carries: the run password the
 * caller chose, and the passwords made for the set's new accounts.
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
 * Reads the sealed passwords of a run; a password that cannot be read is logged and treated as absent, never guessed.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-run-password-is-given-to-the-sets-own-accounts-and-never-recorded
 */
final class ExampleSetRunPasswords {
	/**
	 * Constructor.
	 *
	 * @param ICrypto         $crypto Seals and unseals the passwords.
	 * @param LoggerInterface $logger Logs a password that cannot be read.
	 *
	 * @return void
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
	public function runPassword(array $run): string {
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
	}//end runPassword()

	/**
	 * Decrypt the sealed passwords; a password that cannot be read is reported as lost, never guessed.
	 *
	 * @param string $sealed The ICrypto ciphertext.
	 *
	 * @return array<string, string> Password by account id.
	 *
	 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-new-passwords-are-shown-once
	 */
	public function madePasswords(string $sealed): array {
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
	}//end madePasswords()
}//end class
