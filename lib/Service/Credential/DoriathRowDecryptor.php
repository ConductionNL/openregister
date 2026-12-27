<?php

/**
 * DoriathRowDecryptor — decrypts the fields of one Doriath secret row.
 *
 * Split out of {@see DoriathCredentialStore}, which finds the row; this class
 * turns it into named fields. `url` is plaintext; `login`, `key` and the
 * `additionalFields` JSON are decrypted with OpenRegister's system-scoped
 * private key through Doriath's stateless `DecryptService`. Every failure
 * answers null (fail closed), never a partial set, and no plaintext is logged.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use Closure;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Turns one Doriath secret row into the credential's named fields.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) DoriathRowFields holds stateless static readers
 *   for the duck-typed Doriath row, the same way DoriathCredentialStore uses them.
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
 */
class DoriathRowDecryptor implements DoriathCredentialKeys {
	/**
	 * The encrypted plain columns of a Doriath row: the getter and whether the value is secret.
	 *
	 * @var array<string, array{getter: string, secret: bool}>
	 */
	private const ENCRYPTED_COLUMNS = [
		CredentialFieldReader::FIELD_LOGIN => ['getter' => 'getLogin', 'secret' => false],
		CredentialFieldReader::FIELD_KEY   => ['getter' => 'getKey', 'secret' => true],
	];

	/**
	 * Constructor.
	 *
	 * @param DoriathKeyMaterial $keyMaterial    The system-scoped private key.
	 * @param LoggerInterface    $logger         Secret-free diagnostics.
	 * @param Closure(): object  $decryptService Resolves Doriath's DecryptService; throws when it is unavailable.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly DoriathKeyMaterial $keyMaterial,
		private readonly LoggerInterface $logger,
		private readonly Closure $decryptService,
	) {
	}//end __construct()

	/**
	 * Read the named fields of one Doriath row; null when any encrypted part fails to decrypt.
	 *
	 * @param object $row  The Doriath secret entity (`getKey()`, `getLogin()`, `getUrl()`, `getAdditionalFields()`).
	 * @param string $uuid The credential UUID (secret-free logging only).
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The fields by name, or null (fail closed).
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
	 */
	public function rowFields(object $row, string $uuid): ?array {
		$encrypted = $this->decryptedColumns(row: $row, uuid: $uuid);
		if ($encrypted === null) {
			return null;
		}

		// Decrypted only after the columns, so a row whose columns fail is not decrypted further.
		$additional = $this->additionalFields(row: $row, uuid: $uuid);
		if ($additional === null) {
			return null;
		}

		// A member named like a column never overwrites that column: the left side wins a union.
		$fields = $this->urlField(row: $row) + $encrypted + $additional;
		if ($fields === []) {
			return null;
		}

		return $fields;
	}//end rowFields()

	/**
	 * Decrypt one ciphertext blob of a Doriath row with OR's system-scoped private key.
	 *
	 * @param string $ciphertext The base64 RSA-OAEP blob (`key`, `login` or `additionalFields`).
	 * @param string $uuid       The credential UUID (secret-free logging only).
	 *
	 * @return string|null The plaintext, or null on any failure (fail closed).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function decrypt(string $ciphertext, string $uuid): ?string {
		$privatePem = $this->privateKey(uuid: $uuid);
		if ($privatePem === null) {
			return null;
		}

		return $this->rsaDecrypt(ciphertext: $ciphertext, privatePem: $privatePem, uuid: $uuid);
	}//end decrypt()

	/**
	 * The plaintext url of one Doriath row as a field, or nothing when the row has none.
	 *
	 * @param object $row The Doriath secret entity.
	 *
	 * @return array<string, array{value: string, secret: bool}> The url field, or an empty array.
	 */
	private function urlField(object $row): array {
		$url = DoriathRowFields::stringOf(row: $row, getter: 'getUrl');
		if ($url === '') {
			return [];
		}

		return [CredentialFieldReader::FIELD_URL => ['value' => $url, 'secret' => false]];
	}//end urlField()

	/**
	 * Decrypt the login and key columns of one Doriath row; null when either fails to decrypt.
	 *
	 * @param object $row  The Doriath secret entity.
	 * @param string $uuid The credential UUID (secret-free logging only).
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The decrypted fields by name, or null (fail closed).
	 */
	private function decryptedColumns(object $row, string $uuid): ?array {
		$fields = [];
		foreach (self::ENCRYPTED_COLUMNS as $name => $spec) {
			$ciphertext = DoriathRowFields::stringOf(row: $row, getter: $spec['getter']);
			if ($ciphertext === '') {
				continue;
			}

			$plain = $this->decrypt(ciphertext: $ciphertext, uuid: $uuid);
			if ($plain === null) {
				return null;
			}

			$fields[$name] = ['value' => $plain, 'secret' => $spec['secret']];
		}

		return $fields;
	}//end decryptedColumns()

	/**
	 * Decrypt the additional-fields JSON of one Doriath row into its members.
	 *
	 * @param object $row  The Doriath secret entity.
	 * @param string $uuid The credential UUID (secret-free logging only).
	 *
	 * @return array<string, array{value: string, secret: bool}>|null The members (empty when the row has none), or null when decryption fails.
	 */
	private function additionalFields(object $row, string $uuid): ?array {
		$additional = DoriathRowFields::stringOf(row: $row, getter: 'getAdditionalFields');
		if ($additional === '') {
			return [];
		}

		$plain = $this->decrypt(ciphertext: $additional, uuid: $uuid);
		if ($plain === null) {
			return null;
		}

		return DoriathRowFields::additionalMembers(json: $plain);
	}//end additionalFields()

	/**
	 * OR's system-scoped private key PEM, or null (logged) when it is not there.
	 *
	 * @param string $uuid The credential UUID being read (secret-free logging only).
	 *
	 * @return string|null The private key PEM, or null (fail closed). Never logged.
	 */
	private function privateKey(string $uuid): ?string {
		$privatePem = $this->keyMaterial->credentialsManager->retrieve('', self::PRIVATE_KEY_ID);
		if (is_string($privatePem) === false || $privatePem === '') {
			$this->logger->warning(
				'[DoriathCredentialStore] private key unavailable — failing closed',
				['credential' => $uuid]
			);
			return null;
		}

		return $privatePem;
	}//end privateKey()

	/**
	 * Decrypt one ciphertext blob through Doriath's DecryptService; null (logged) on any failure.
	 *
	 * @param string $ciphertext The base64 RSA-OAEP blob.
	 * @param string $privatePem OR's private key PEM. Never logged.
	 * @param string $uuid       The credential UUID (secret-free logging only).
	 *
	 * @return string|null The plaintext, or null (fail closed).
	 */
	private function rsaDecrypt(string $ciphertext, #[\SensitiveParameter] string $privatePem, string $uuid): ?string {
		try {
			$decryptService = ($this->decryptService)();
			return (string)$decryptService->rsaDecrypt($ciphertext, $privatePem);
		} catch (Throwable $e) {
			$this->logger->warning(
				'[DoriathCredentialStore] decryption failed — failing closed',
				['credential' => $uuid, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end rsaDecrypt()
}//end class
