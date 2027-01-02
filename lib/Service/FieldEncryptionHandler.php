<?php

/**
 * OpenRegister field-level encryption handler
 *
 * Encrypts and decrypts individual object property values flagged
 * `x-openregister-encrypted: true` in their schema definition. This is the
 * data-platform primitive that lets any app store municipal case data
 * (BSN, medical, financial) at rest without reimplementing crypto per app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/field-level-encryption/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\FieldDecryptionException;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldEncryptionHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\FieldEnvelopeOpenerInterface;
use OCP\Security\ICrypto;
use Psr\Log\LoggerInterface;

/**
 * Encrypts/decrypts schema-flagged object properties at the save/render boundary.
 *
 * Reuses Nextcloud's `OCP\Security\ICrypto` (AES-CBC with an HMAC-SHA512, keyed off the
 * instance secret in config.php) — the exact same primitive OpenRegister already
 * uses for source credentials ({@see \OCA\OpenRegister\Controller\SourcesController})
 * and the tenant audit-trail HMAC key ({@see TenantKeyService}). No new crypto is
 * introduced; key material is never handled directly by this class.
 *
 * Envelope format: every encrypted value is stored as
 * `ENVELOPE_PREFIX . ICrypto::encrypt($plaintext)`. The prefix disambiguates
 * ciphertext from plaintext during a mixed rollout (a field flagged encrypted
 * "today" may still hold plaintext from before the flag was set, until the
 * migration command — {@see \OCA\OpenRegister\Command\EncryptFieldCommand} —
 * or a subsequent save re-encrypts it) and lets decryption fail fast on a
 * value that was never encrypted rather than passing garbage to ICrypto.
 *
 * @package OCA\OpenRegister\Service
 *
 * @psalm-suppress UnusedClass
 */
class FieldEncryptionHandler implements FieldEncryptionHandlerInterface, FieldEnvelopeOpenerInterface {
	/**
	 * Prefix that marks a stored value as an OpenRegister encryption envelope.
	 *
	 * Versioned so a future envelope format change (e.g. a different AEAD
	 * construction) can be introduced without breaking values already encrypted
	 * under v1 — decryption dispatches on the version segment.
	 *
	 * @var string
	 */
	public const ENVELOPE_PREFIX = 'openregister:enc:v1:';

	/**
	 * Prefix of a value written under a rotated key: `openregister:enc:v2:<keyId>:<ciphertext>`.
	 *
	 * @var string
	 */
	public const ENVELOPE_V2_PREFIX = 'openregister:enc:v2:';

	/**
	 * Constructor.
	 *
	 * @param ICrypto $crypto Nextcloud crypto service (encrypt/decrypt at rest).
	 * @param LoggerInterface $logger PSR logger.
	 * @param FieldEncryptionKeyRing|null $keyRing The rotated keys; null keeps every value under the instance secret.
	 */
	public function __construct(
		private readonly ICrypto $crypto,
		private readonly LoggerInterface $logger,
		private readonly ?FieldEncryptionKeyRing $keyRing = null,
	) {
	}//end __construct()

	/**
	 * Whether a value is an OpenRegister encryption envelope (v1, or v2 under a rotated key).
	 *
	 * @param mixed $value The value to inspect.
	 *
	 * @return bool True when the value is a string carrying the envelope prefix.
	 */
	#[\Override]
	public function isEnvelope(mixed $value): bool {
		return is_string($value) === true
			&& (str_starts_with($value, self::ENVELOPE_PREFIX) === true || str_starts_with($value, self::ENVELOPE_V2_PREFIX) === true);
	}//end isEnvelope()

	/**
	 * Encrypt a single plaintext value into its stored envelope form.
	 *
	 * @param string $plaintext The plaintext value.
	 *
	 * @return string The envelope-tagged ciphertext.
	 */
	#[\Override]
	public function encryptValue(string $plaintext): string {
		$keyId = $this->activeKeyId();
		if ($keyId === '') {
			return self::ENVELOPE_PREFIX . $this->crypto->encrypt($plaintext);
		}

		return self::ENVELOPE_V2_PREFIX . $keyId . ':' . $this->crypto->encrypt($plaintext, (string) $this->keyRing?->secret(keyId: $keyId));
	}//end encryptValue()

	/**
	 * The key id a stored envelope was written under; an empty string for the instance secret (v1).
	 *
	 * @param string $envelope The envelope.
	 *
	 * @return string The key id.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
	 */
	public function keyIdOf(string $envelope): string {
		if (str_starts_with($envelope, self::ENVELOPE_V2_PREFIX) === false) {
			return '';
		}

		return (string) strstr(substr($envelope, strlen(self::ENVELOPE_V2_PREFIX)), ':', true);
	}//end keyIdOf()

	/**
	 * Whether an envelope is under another key than the one new values get, so a rotation re-wraps it.
	 *
	 * @param string $envelope The envelope.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
	 */
	#[\Override]
	public function needsRewrap(string $envelope): bool {
		return $this->isEnvelope(value: $envelope) === true && $this->keyIdOf(envelope: $envelope) !== $this->activeKeyId();
	}//end needsRewrap()

	/**
	 * Re-encrypt an envelope under the active key.
	 *
	 * @param string $envelope The envelope.
	 *
	 * @return string The envelope under the active key.
	 *
	 * @throws FieldDecryptionException When the old envelope cannot be opened.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
	 */
	#[\Override]
	public function rewrap(string $envelope): string {
		return $this->encryptValue(plaintext: $this->decryptValue(envelope: $envelope));
	}//end rewrap()

	/**
	 * The key new values are written under; empty for the instance secret.
	 *
	 * @return string
	 */
	private function activeKeyId(): string {
		if ($this->keyRing === null) {
			return '';
		}

		return $this->keyRing->activeKeyId();
	}//end activeKeyId()

	/**
	 * Decrypt a single envelope value back to plaintext.
	 *
	 * @param string $envelope The envelope-tagged ciphertext.
	 *
	 * @return string The decrypted plaintext.
	 *
	 * @throws FieldDecryptionException When the value is not a recognised
	 *                                  envelope, or ICrypto fails to decrypt it
	 *                                  (wrong/rotated instance secret, corrupted
	 *                                  ciphertext). Never swallowed — the fleet
	 *                                  lesson is that a swallowed catch here
	 *                                  looks like a healthy app with a dead
	 *                                  feature (silent data loss).
	 */
	#[\Override]
	public function decryptValue(string $envelope): string {
		if ($this->isEnvelope(value: $envelope) === false) {
			throw new FieldDecryptionException(
				message: 'Value is not an OpenRegister encryption envelope; cannot decrypt.'
			);
		}

		if (str_starts_with($envelope, self::ENVELOPE_V2_PREFIX) === true) {
			return $this->decryptUnderKey(envelope: $envelope);
		}

		return $this->decryptCiphertext(ciphertext: substr($envelope, strlen(self::ENVELOPE_PREFIX)));
	}//end decryptValue()

	/**
	 * Decrypt a v2 envelope with the key it names.
	 *
	 * @param string $envelope The v2 envelope.
	 *
	 * @return string The plaintext.
	 *
	 * @throws FieldDecryptionException When the ring does not hold the key, or the crypto layer refuses it.
	 */
	private function decryptUnderKey(string $envelope): string {
		$keyId  = $this->keyIdOf(envelope: $envelope);
		$secret = $this->keyRing?->secret(keyId: $keyId);
		if ($keyId === '' || $secret === null) {
			throw new FieldDecryptionException(message: "The field encryption key '$keyId' is not in the key ring; cannot decrypt.");
		}

		$ciphertext = substr($envelope, strlen(self::ENVELOPE_V2_PREFIX) + strlen($keyId) + 1);
		try {
			return $this->crypto->decrypt($ciphertext, $secret);
		} catch (\Throwable $e) {
			throw new FieldDecryptionException(message: 'Failed to decrypt field value: ' . $e->getMessage(), previous: $e);
		}
	}//end decryptUnderKey()

	/**
	 * Decrypt the ciphertext of an envelope.
	 *
	 * @param string $ciphertext The envelope without its prefix.
	 *
	 * @return string The plaintext.
	 *
	 * @throws FieldDecryptionException When the crypto layer refuses it.
	 */
	private function decryptCiphertext(string $ciphertext): string {
		try {
			return $this->crypto->decrypt($ciphertext);
		} catch (\Throwable $e) {
			throw new FieldDecryptionException(
				message: 'Failed to decrypt field value: ' . $e->getMessage(),
				previous: $e
			);
		}
	}//end decryptCiphertext()

	/**
	 * Encrypt every schema-flagged property present in the given data.
	 *
	 * Idempotent: a value that is already an envelope is left untouched, so
	 * calling this twice on the same data (e.g. a resave of an already-encrypted
	 * object, or a re-run of the migration command) never double-encrypts.
	 * Only string, non-empty values are encrypted — a null/empty value has
	 * nothing to protect and is passed through unchanged; a non-string value
	 * (array/object-typed property) is left as-is and logged, since ICrypto
	 * operates on strings (documented v1 limitation in design.md).
	 *
	 * @param array $data The object data about to be persisted.
	 * @param Schema $schema The object's schema (source of the encrypted-property list).
	 *
	 * @return array The data with flagged properties replaced by their envelope form.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-flagged-properties-are-encrypted-on-save
	 */
	#[\Override]
	public function encryptProperties(array $data, Schema $schema): array {
		if ($schema->hasEncryptedProperties() === false) {
			return $data;
		}

		foreach ($schema->getEncryptedProperties() as $property) {
			$data = $this->encryptPresent(data: $data, property: $property);
		}

		return $data;
	}//end encryptProperties()

	/**
	 * Encrypt one flagged property, when it is present and needs it.
	 *
	 * @param array  $data     The object data.
	 * @param string $property The flagged property.
	 *
	 * @return array The data, with that property encrypted where it needed to be.
	 */
	private function encryptPresent(array $data, string $property): array {
		if (array_key_exists($property, $data) === false) {
			return $data;
		}

		if ($this->needsEncryption(value: $data[$property], property: $property) === false) {
			return $data;
		}

		$data[$property] = $this->encryptValue(plaintext: $data[$property]);
		return $data;
	}//end encryptPresent()

	/**
	 * Whether a flagged value is a non-empty plaintext string; a non-string is logged.
	 *
	 * Null and '' have nothing to protect; an envelope is already encrypted
	 * (idempotent no-op).
	 *
	 * @param mixed  $value    The stored value.
	 * @param string $property The property, for the log line.
	 *
	 * @return bool
	 */
	private function needsEncryption(mixed $value, string $property): bool {
		if ($value === null || $value === '') {
			return false;
		}

		if (is_string($value) === false) {
			$this->logSkippedNonString(value: $value, property: $property);
			return false;
		}

		return $this->isEnvelope(value: $value) === false;
	}//end needsEncryption()

	/**
	 * Warn that a non-string value of an encrypted property was left as it is.
	 *
	 * @param mixed  $value    The value.
	 * @param string $property The property.
	 *
	 * @return void
	 */
	private function logSkippedNonString(mixed $value, string $property): void {
		$this->logger->warning(
			message: '[FieldEncryptionHandler] Skipped non-string value for encrypted property',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'property' => $property,
				'type' => gettype($value),
			]
		);
	}//end logSkippedNonString()

	/**
	 * Decrypt every schema-flagged property present in the given data.
	 *
	 * Only decrypts properties that are STILL PRESENT in `$data`. This is the
	 * composition point with RBAC/writeOnly redaction: the caller (RenderObject)
	 * runs this AFTER stripping fields the caller is not authorised to see, so
	 * an unauthorized reader never reaches this method for a field it should
	 * not have — it gets the same absent-field redaction every other property
	 * gets, never ciphertext, never plaintext.
	 *
	 * A value that is not (yet) an envelope is returned unchanged — the mixed
	 * plaintext/ciphertext rollout state described in design.md. A value that
	 * IS an envelope but fails to decrypt (missing/rotated instance secret,
	 * corrupted data) never fails silently: by default it is replaced with a
	 * structured error marker and logged at ERROR (so a single bad row does not
	 * 500 an entire list endpoint); pass `$throwOnFailure: true` for contexts
	 * that must fail loud instead (the migration command, single-object
	 * integrity checks).
	 *
	 * @param array                $data  The object data, possibly holding ciphertext.
	 * @param FieldDecryptionScope $scope The object's schema and whether a failure is rethrown.
	 *
	 * @return array The data with flagged properties decrypted where possible.
	 *
	 * @throws FieldDecryptionException When the scope rethrows and decryption fails.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-authorized-reads-are-decrypted-unauthorized-reads-never-see-ciphertext
	 */
	public function decryptInScope(array $data, FieldDecryptionScope $scope): array {
		if ($scope->schema->hasEncryptedProperties() === false) {
			return $data;
		}

		foreach ($scope->schema->getEncryptedProperties() as $property) {
			$data = $this->decryptPresent(data: $data, scope: $scope->forProperty(property: $property));
		}

		return $data;
	}//end decryptInScope()

	/**
	 * Decrypt the scope's property, when it is present and an envelope.
	 *
	 * A value not (yet) encrypted, or not a string, passes through: the mixed
	 * plaintext/ciphertext rollout state.
	 *
	 * @param array                $data  The rendered object data.
	 * @param FieldDecryptionScope $scope The pass, at the property.
	 *
	 * @return array The data, with that property decrypted or marked.
	 *
	 * @throws FieldDecryptionException When the scope rethrows and decryption fails.
	 */
	private function decryptPresent(array $data, FieldDecryptionScope $scope): array {
		$property = $scope->property();
		if (array_key_exists($property, $data) === false) {
			return $data;
		}

		$value = $data[$property];
		if (is_string($value) === false || $this->isEnvelope(value: $value) === false) {
			return $data;
		}

		$data[$property] = $this->decryptedOrMarker(envelope: $value, scope: $scope);
		return $data;
	}//end decryptPresent()

	/**
	 * The plaintext of an envelope, or — logged at ERROR — the error marker or a rethrow.
	 *
	 * @param string               $envelope The envelope value.
	 * @param FieldDecryptionScope $scope    The pass, at the property.
	 *
	 * @return string|array The plaintext, or the structured error marker.
	 *
	 * @throws FieldDecryptionException When the scope rethrows and decryption fails.
	 */
	private function decryptedOrMarker(string $envelope, FieldDecryptionScope $scope): string|array {
		try {
			return $this->decryptValue(envelope: $envelope);
		} catch (FieldDecryptionException $e) {
			$this->logDecryptionFailure(scope: $scope, error: $e);

			if ($scope->throwOnFailure === true) {
				throw $e;
			}

			return [
				'@openregister_decryption_error' => true,
				'message' => 'This field could not be decrypted (key unavailable or rotated).',
			];
		}//end try
	}//end decryptedOrMarker()

	/**
	 * Log a property that could not be decrypted.
	 *
	 * @param FieldDecryptionScope     $scope The schema and property.
	 * @param FieldDecryptionException $error Why it could not be decrypted.
	 *
	 * @return void
	 */
	private function logDecryptionFailure(FieldDecryptionScope $scope, FieldDecryptionException $error): void {
		$this->logger->error(
			message: '[FieldEncryptionHandler] Decryption failed for property',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'property' => $scope->property(),
				'schema' => $scope->schema->getId(),
				'error' => $error->getMessage(),
			]
		);
	}//end logDecryptionFailure()
}//end class
