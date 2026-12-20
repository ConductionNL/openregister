<?php

/**
 * AuditValueChange: how one changed path of an edited entity is written to the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

/**
 * Compares one path's old and new value and renders the entry the trail keeps.
 *
 * Scalars compare loosely ("1" equals 1), maps ignore key order. A
 * credential-named key is masked on both sides, at any depth, and a value
 * longer than 2 KB is stored as its sha256 and length, because the trail is
 * append-only.
 *
 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
 */
final class AuditValueChange {

	/**
	 * The longest JSON value kept as is; a longer one is kept as hash and length.
	 */
	public const MAX_VALUE_BYTES = 2048;

	/**
	 * What a masked credential reads as.
	 */
	public const MASK = '********';

	/**
	 * Key names whose value is never written to the trail, compared without case.
	 */
	private const CREDENTIAL_KEYS = ['password', 'secret', 'token', 'apikey', 'clientsecret', 'privatekey'];

	/**
	 * One entry when the values differ, none when they are the same.
	 *
	 * @param string              $path The dotted path.
	 * @param array{mixed, mixed} $pair The value before and the value after.
	 *
	 * @return array<int, array{path: string, old: mixed, new: mixed}>
	 *
	 * @spec openspec/changes/archive/2026-12-05-history-schema-and-settings-edits-audited/design.md
	 */
	public function change(string $path, array $pair): array {
		[$old, $new] = $pair;
		if ($this->same(a: $old, b: $new) === true) {
			return [];
		}

		if ($this->namesCredential(path: $path) === true) {
			return [['path' => $path, 'old' => $this->maskIfPresent(value: $old), 'new' => $this->maskIfPresent(value: $new)]];
		}

		return [['path' => $path, 'old' => $this->stored(value: $old), 'new' => $this->stored(value: $new)]];
	}//end change()

	/**
	 * The value as written to the trail: credentials masked at any depth, long values hashed.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function stored(mixed $value): mixed {
		$value = $this->masked(value: $value);
		$json  = (string)json_encode($value);
		if (strlen($json) > self::MAX_VALUE_BYTES) {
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
	private function namesCredential(string $path): bool {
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
	private function maskIfPresent(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return self::MASK;
	}//end maskIfPresent()

	/**
	 * Loose for scalars ("1" equals 1), strict otherwise, key order ignored in maps.
	 *
	 * @param mixed $a One value.
	 * @param mixed $b The other.
	 *
	 * @return bool
	 */
	private function same(mixed $a, mixed $b): bool {
		if (is_scalar($a) === true && is_scalar($b) === true) {
			return ((string)$a === (string)$b);
		}

		return $this->canonical(value: $a) === $this->canonical(value: $b);
	}//end same()

	/**
	 * The value with every map's keys sorted.
	 *
	 * @param mixed $value The value.
	 *
	 * @return mixed
	 */
	private function canonical(mixed $value): mixed {
		if (is_array($value) === false) {
			return $value;
		}

		if (array_is_list($value) === false) {
			ksort($value);
		}

		return array_map(fn (mixed $inner): mixed => $this->canonical(value: $inner), $value);
	}//end canonical()

}//end class
