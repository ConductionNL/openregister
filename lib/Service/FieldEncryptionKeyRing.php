<?php

/**
 * OpenRegister field encryption key ring
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCP\IAppConfig;
use OCP\Security\ISecureRandom;

/**
 * The field encryption keys an administrator rotated in, and which one new values are written under.
 *
 * Before any rotation there is no ring: values are v1 envelopes under the
 * instance secret, as they always were. `occ openregister:encryption:rotate-key
 * --new-key` adds a key and makes it active; new values are then v2 envelopes
 * naming that key, and the same command re-wraps the old ones. Old keys stay in
 * the ring so a value not yet re-wrapped still opens (#2709, Ruben's decision
 * 8 Dec 2026: key rotation only).
 *
 * The ring is a sensitive app config value, so Nextcloud stores it encrypted
 * under the instance secret like any other secret in app config.
 *
 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
 */
class FieldEncryptionKeyRing {

	/**
	 * App config key of the ring: a JSON object of key id => secret.
	 */
	public const CONFIG_KEYS = 'field_encryption_keys';

	/**
	 * App config key of the key id new values are written under; empty means the instance secret.
	 */
	public const CONFIG_ACTIVE = 'field_encryption_active_key';

	/**
	 * Bind the settings store and the random source.
	 *
	 * @param IAppConfig    $appConfig Holds the ring.
	 * @param ISecureRandom $random    Makes new keys.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly ISecureRandom $random,
	) {
	}//end __construct()

	/**
	 * The key id new values are written under, or an empty string for the instance secret.
	 *
	 * @return string The active key id.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
	 */
	public function activeKeyId(): string {
		$active = $this->appConfig->getValueString('openregister', self::CONFIG_ACTIVE, '');
		if ($active !== '' && $this->secret(keyId: $active) === null) {
			return '';
		}

		return $active;
	}//end activeKeyId()

	/**
	 * The secret of one key, or null when the ring does not hold it.
	 *
	 * @param string $keyId The key id.
	 *
	 * @return string|null The secret.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
	 */
	public function secret(string $keyId): ?string {
		$secret = ($this->keys()[$keyId] ?? null);
		if (is_string($secret) === false || $secret === '') {
			return null;
		}

		return $secret;
	}//end secret()

	/**
	 * Add a new key and make it the one new values are written under.
	 *
	 * @return string The new key id.
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-the-field-encryption-key-can-be-rotated
	 */
	public function rotate(): string {
		$keys  = $this->keys();
		$keyId = gmdate('YmdHis') . $this->random->generate(6, ISecureRandom::CHAR_LOWER . ISecureRandom::CHAR_DIGITS);
		$keys[$keyId] = $this->random->generate(64, ISecureRandom::CHAR_ALPHANUMERIC);

		$this->appConfig->setValueString('openregister', self::CONFIG_KEYS, (string) json_encode($keys), false, true);
		$this->appConfig->setValueString('openregister', self::CONFIG_ACTIVE, $keyId);

		return $keyId;
	}//end rotate()

	/**
	 * The whole ring.
	 *
	 * @return array<string, string> Key id => secret.
	 */
	private function keys(): array {
		$decoded = json_decode($this->appConfig->getValueString('openregister', self::CONFIG_KEYS, ''), true);

		if (is_array($decoded) === false) {
			return [];
		}

		return $decoded;
	}//end keys()
}//end class
