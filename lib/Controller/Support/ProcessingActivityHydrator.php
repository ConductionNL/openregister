<?php

/**
 * Writes a request payload onto a processing activity.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Verwerkingsactiviteit;

/**
 * Hydrate (or update) a Verwerkingsactiviteit from a request payload.
 *
 * Only fields present in the payload are written. A string field is cast to
 * string (null stays null); an array field takes the value when it is an
 * array and null otherwise.
 *
 * @spec openspec/specs/verwerkingsregister-api/spec.md
 */
final class ProcessingActivityHydrator {

	/**
	 * Write the payload onto the entity.
	 *
	 * @param Verwerkingsactiviteit $entity  Fresh or existing entity.
	 * @param array                 $payload Request body / query params.
	 *
	 * @return Verwerkingsactiviteit Hydrated entity (NOT yet persisted).
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	public function hydrate(Verwerkingsactiviteit $entity, array $payload): Verwerkingsactiviteit {
		$this->hydrateStrings(entity: $entity, payload: $payload);
		$this->hydrateArrays(entity: $entity, payload: $payload);

		if (array_key_exists('specialCategories', $payload) === true) {
			$entity->setSpecialCategories($this->flagValue(value: $payload['specialCategories']));
		}

		return $entity;
	}//end hydrate()

	/**
	 * Write the string fields present in the payload.
	 *
	 * @param Verwerkingsactiviteit $entity  The entity to write onto.
	 * @param array                 $payload Request body / query params.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function hydrateStrings(Verwerkingsactiviteit $entity, array $payload): void {
		foreach (self::payloadFields(key: 'string') as $field => $setter) {
			if (array_key_exists($field, $payload) === true) {
				$entity->{$setter}($this->stringValue(value: $payload[$field]));
			}
		}
	}//end hydrateStrings()

	/**
	 * Write the array fields present in the payload.
	 *
	 * @param Verwerkingsactiviteit $entity  The entity to write onto.
	 * @param array                 $payload Request body / query params.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function hydrateArrays(Verwerkingsactiviteit $entity, array $payload): void {
		foreach (self::payloadFields(key: 'array') as $field => $setter) {
			if (array_key_exists($field, $payload) === true) {
				$entity->{$setter}($this->arrayValue(value: $payload[$field]));
			}
		}
	}//end hydrateArrays()

	/**
	 * A string field's value: null stays null, anything else is cast.
	 *
	 * @param mixed $value The payload value.
	 *
	 * @return string|null The value to write.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function stringValue(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end stringValue()

	/**
	 * A flag's value: true, 1, "1", "true" and "yes" are set, anything else is not.
	 *
	 * @param mixed $value The payload value.
	 *
	 * @return bool The flag.
	 *
	 * @spec openspec/specs/avg-verwerkingsregister/spec.md#requirement-processing-activities-must-be-art-301-complete-lifecycle-governed-and-versioned-via-the-audit-trail-or-pa-1
	 */
	private function flagValue(mixed $value): bool {
		return filter_var($value, FILTER_VALIDATE_BOOLEAN) === true;
	}//end flagValue()

	/**
	 * An array field's value: the array, or null for anything else.
	 *
	 * @param mixed $value The payload value.
	 *
	 * @return array|null The value to write.
	 *
	 * @spec openspec/specs/verwerkingsregister-api/spec.md
	 */
	private function arrayValue(mixed $value): ?array {
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end arrayValue()

	/**
	 * One table of processing-activity-fields.json beside this class, read once per process: string or array, each payload key => setter.
	 *
	 * @param string $key The table's name.
	 *
	 * @return array<string, string> Payload key => setter.
	 */
	private static function payloadFields(string $key): array {
		static $tables = null;
		if ($tables === null) {
			$tables = json_decode((string) file_get_contents(__DIR__ . '/processing-activity-fields.json'), true, 3, JSON_THROW_ON_ERROR);
		}

		return $tables[$key];
	}//end payloadFields()
}//end class
