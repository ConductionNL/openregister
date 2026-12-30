<?php

/**
 * JsonColumnValue: decodes a schema column the database hands over as a JSON string.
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

namespace OCA\OpenRegister\Db\Schema;

/**
 * Turns the JSON text of a column such as `required` or `facets` into its PHP value,
 * with invalid JSON read as "no value" instead of an error.
 *
 * No strict_types: moved out of Schema, which declares none, so every value
 * keeps the coercion it had there.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class JsonColumnValue {

	/**
	 * The decoded value, or null when the text is not valid JSON.
	 *
	 * @param string $json The column's JSON text.
	 *
	 * @return mixed The decoded value (objects as associative arrays), or null.
	 */
	public function decodedOrNull(string $json): mixed {
		$decoded = json_decode($json, true);
		if (json_last_error() !== JSON_ERROR_NONE) {
			return null;
		}

		return $decoded;
	}//end decodedOrNull()

	/**
	 * The decoded array, or [] when the text is not valid JSON or not an array.
	 *
	 * @param string $json The column's JSON text.
	 *
	 * @return array The decoded array, or [].
	 */
	public function arrayOrEmpty(string $json): array {
		$decoded = $this->decodedOrNull(json: $json);
		if (is_array($decoded) === true) {
			return $decoded;
		}

		return [];
	}//end arrayOrEmpty()
}//end class
