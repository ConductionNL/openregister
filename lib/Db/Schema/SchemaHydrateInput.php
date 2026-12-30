<?php

/**
 * SchemaHydrateInput: the stateless shaping of a schema's hydrate input.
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

use DateTime;
use Exception;

/**
 * Orders, defaults and decodes the values Schema::hydrate() reads, holding no state.
 *
 * No strict_types: moved out of Schema, which declares none, so every value
 * keeps the coercion it had there.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class SchemaHydrateInput {
	/**
	 * The input with `configuration` moved to the end, so it is hydrated last.
	 *
	 * The configuration is validated against the schema's properties (a
	 * write-only path must be rooted at one). Hydrated in input order, a body
	 * that listed `configuration` before `properties` was checked against the
	 * properties stored before this write: a write-only path to a property the
	 * same body adds was refused, and the whole configuration became null.
	 * Last, it is checked against the properties this write leaves, whatever
	 * order the keys arrive in.
	 *
	 * @param array<string, mixed> $object The hydrate input.
	 *
	 * @return array<string, mixed> The same entries, `configuration` last.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function configurationLast(array $object): array {
		if (array_key_exists('configuration', $object) === false) {
			return $object;
		}

		$configuration = $object['configuration'];
		unset($object['configuration']);
		$object['configuration'] = $configuration;

		return $object;
	}//end configurationLast()

	/**
	 * The input with `draft` dropped and the fields every schema hydrates.
	 *
	 * A draft is written by the draft routes only: an import, a PUT body or a
	 * re-imported export carrying `draft` would otherwise set a pending edit
	 * nobody asked for (modelling-schema-draft). `required` always exists so
	 * validation works, and `hardValidation` defaults to true so schemas
	 * validate unless explicitly disabled.
	 *
	 * @param array<string, mixed> $object The input.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
	 */
	public function withHydrateDefaults(array $object): array {
		unset($object['draft'], $object['formerSlugs']);

		$object['metadata'] = ($object['metadata'] ?? []);
		$object['required'] = ($object['required'] ?? []);
		$object['hardValidation'] = ($object['hardValidation'] ?? true);

		return $object;
	}//end withHydrateDefaults()

	/**
	 * A configuration given as JSON text decoded, null when the text is invalid.
	 *
	 * @param mixed $value The configuration.
	 *
	 * @return mixed
	 *
	 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
	 */
	public function decodedConfiguration(mixed $value): mixed {
		if (is_string($value) === false) {
			return $value;
		}

		$decoded = json_decode($value, true);
		if (json_last_error() === JSON_ERROR_NONE) {
			return $decoded;
		}

		return null;
	}//end decodedConfiguration()

	/**
	 * A datetime field's value as a DateTime; anything unusable becomes null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTime|null
	 *
	 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
	 */
	public function dateOrNull(mixed $value): ?DateTime {
		if ($value instanceof DateTime) {
			return $value;
		}

		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $this->parsedDate(value: $value);
	}//end dateOrNull()

	/**
	 * A date string parsed, or null when it is not a date.
	 *
	 * @param string $value The date string.
	 *
	 * @return DateTime|null
	 */
	private function parsedDate(string $value): ?DateTime {
		try {
			return new DateTime($value);
		} catch (Exception $e) {
			return null;
		}
	}//end parsedDate()
}//end class
