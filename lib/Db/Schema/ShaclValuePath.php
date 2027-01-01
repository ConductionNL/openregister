<?php

/**
 * ShaclValuePath: where a value in a shacl block is, and the checks that name it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

/**
 * Holds a value's path in the block, such as `shapes.0.format`, so each check
 * takes only the value and names the path in its `shacl_config_invalid`
 * refusal: the key in `detail.key` and in the message.
 *
 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
 */
final class ShaclValuePath
{

	/**
	 * Constructor.
	 *
	 * @param string $path The value's path, such as `shapes.0`.
	 */
	public function __construct(
		public readonly string $path,
	) {
	}//end __construct()

	/**
	 * The path of a key under this one.
	 *
	 * @param string $key The key.
	 *
	 * @return self The path `<this>.<key>`.
	 */
	public function at(string $key): self {
		return new self(path: $this->path.'.'.$key);
	}//end at()

	/**
	 * The value as an object (a map), or a refusal.
	 *
	 * @param mixed $value The value.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid when it is not an object.
	 *
	 * @return array<string, mixed> The map.
	 */
	public function map(mixed $value): array {
		if (is_array($value) === false || ($value !== [] && array_is_list($value) === true)) {
			throw $this->invalid(message: $this->path.' must be an object.');
		}

		return $value;
	}//end map()

	/**
	 * Refuse anything but a non-empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid.
	 *
	 * @return void
	 */
	public function text(mixed $value): void {
		if (is_string($value) === false || $value === '') {
			throw $this->invalid(message: $this->path.' must be a non-empty string.');
		}
	}//end text()

	/**
	 * Refuse a value outside the allowed ones.
	 *
	 * @param mixed             $value   The value.
	 * @param list<string|bool> $allowed The allowed values.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid.
	 *
	 * @return void
	 */
	public function oneOf(mixed $value, array $allowed): void {
		if (in_array($value, $allowed, true) === false) {
			throw $this->invalid(message: $this->path.' must be one of: '.implode(', ', $allowed).'.');
		}
	}//end oneOf()

	/**
	 * Refuse a map that does not have exactly these keys.
	 *
	 * @param array<string, mixed> $map  The map.
	 * @param list<string>         $keys The keys it must have, and the only ones it may have.
	 *
	 * @throws ShaclConfigurationException shacl_config_invalid naming the first unknown or missing key.
	 *
	 * @return void
	 */
	public function exactKeys(array $map, array $keys): void {
		$unknown = array_values(array_diff(array_keys($map), $keys));
		if ($unknown !== []) {
			throw $this->at(key: (string) $unknown[0])->invalid(message: 'A shapes slice has no key "'.$unknown[0].'".');
		}

		$missing = array_values(array_diff($keys, array_keys($map)));
		if ($missing !== []) {
			throw $this->at(key: $missing[0])->invalid(message: 'A shapes slice needs "'.$missing[0].'".');
		}
	}//end exactKeys()

	/**
	 * A shacl_config_invalid refusal naming this path.
	 *
	 * @param string $message What is wrong, for a person.
	 *
	 * @return ShaclConfigurationException The refusal.
	 */
	public function invalid(string $message): ShaclConfigurationException {
		return new ShaclConfigurationException(errorCode: 'shacl_config_invalid', why: ['message' => $message, 'detail' => ['key' => $this->path]]);
	}//end invalid()
}//end class
