<?php

/**
 * What an edit writes to the audit trail for a value: credentials masked, long values hashed.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

/**
 * Masks credential-named keys at any depth and keeps a long value as hash and length.
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
class AuditedValue {

	/**
	 * The longest JSON value kept as is; a longer one is kept as hash and length.
	 */
	public const MAX_BYTES = 2048;

	/**
	 * What a masked credential reads as.
	 */
	public const MASK = '********';

	/**
	 * Key names whose value is never written to the trail, compared without case.
	 */
	private const CREDENTIAL_KEYS = ['password', 'secret', 'token', 'apikey', 'clientsecret', 'privatekey'];

	/**
	 * The value as written to the trail: credentials masked at any depth, long values hashed.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	public function stored(mixed $value): mixed {
		$value = $this->masked(value: $value);
		$json  = (string)json_encode($value);
		if (strlen($json) > self::MAX_BYTES) {
			return ['sha256' => hash('sha256', $json), 'length' => strlen($json)];
		}

		return $value;
	}//end stored()

	/**
	 * The value with every credential-named key masked, at any depth.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function masked(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		foreach ($value as $key => $inner) {
			if (is_string($key) === true && $this->isCredentialKey(key: $key) === true) {
				$value[$key] = $this->maskIfPresent(value: $inner);
				continue;
			}

			$value[$key] = $this->masked(value: $inner);
		}

		return $value;
	}//end masked()

	/**
	 * Whether any segment of a path is a credential name.
	 *
	 * @param string $path The dotted path.
	 *
	 * @return bool
	 */
	public function namesCredential(string $path): bool {
		foreach (explode('.', $path) as $segment) {
			if ($this->isCredentialKey(key: $segment) === true) {
				return true;
			}
		}

		return false;
	}//end namesCredential()

	/**
	 * Whether a key names a credential.
	 *
	 * @param string $key The key.
	 *
	 * @return bool
	 */
	private function isCredentialKey(string $key): bool {
		return in_array(strtolower($key), self::CREDENTIAL_KEYS, true);
	}//end isCredentialKey()

	/**
	 * The mask for a value that was there, null for one that was not.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null
	 */
	public function maskIfPresent(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return self::MASK;
	}//end maskIfPresent()
}//end class
