<?php

/**
 * OpenRegister SchemaCatalogue
 *
 * The vocabularies and checks of a schema's classification and catalogue block.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/schema-catalogue-metadata/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use OCA\OpenRegister\Formats\EmailFormat;

/**
 * Closed vocabularies (D-2), the save-path check, and the anonymous view.
 *
 * The classification is descriptive metadata: nothing here or anywhere reads
 * it as an access decision (openregister ADR-006).
 *
 * @spec openspec/specs/schema-catalogue-metadata/spec.md
 */
final class SchemaCatalogue {

	/**
	 * The classifications, the four values of the Objects API in English kebab case.
	 */
	public const CLASSIFICATIONS = ['open', 'internal', 'confidential', 'strictly-confidential'];

	/**
	 * The update frequencies.
	 */
	public const UPDATE_FREQUENCIES = ['realtime', 'daily', 'weekly', 'monthly', 'yearly', 'irregular'];

	/**
	 * Why a schema body's classification or catalogue block is refused, or null when it is fine.
	 *
	 * A key that is absent or null is not checked: absent means unchanged on
	 * an update and unset on a create.
	 *
	 * @param array<string, mixed> $data The schema body.
	 *
	 * @return array{field: string, message: string}|null The refusal, naming the field.
	 *
	 * @spec openspec/specs/schema-catalogue-metadata/spec.md#requirement-a-schema-carries-a-data-classification
	 */
	public static function violation(array $data): ?array {
		$refusal = self::classificationViolation(classification: ($data['classification'] ?? null));
		if ($refusal !== null) {
			return $refusal;
		}

		$catalogue = ($data['catalogue'] ?? null);
		if ($catalogue === null) {
			return null;
		}

		if (self::isCatalogueObject(catalogue: $catalogue) === false) {
			return self::refusal(field: 'catalogue', message: 'catalogue must be an object.');
		}

		return self::catalogueViolation(catalogue: $catalogue);
	}//end violation()

	/**
	 * The refusal of a declared classification that is not a known one.
	 *
	 * @param mixed $classification The declared classification, or null.
	 *
	 * @return array{field: string, message: string}|null The refusal, or null when it is absent or known.
	 */
	private static function classificationViolation(mixed $classification): ?array {
		if ($classification !== null && self::isClassification(value: $classification) === false) {
			return self::refusal(field: 'classification', message: 'classification must be one of: ' . implode(', ', self::CLASSIFICATIONS) . '.');
		}

		return null;
	}//end classificationViolation()

	/**
	 * Whether a catalogue block is an object: an array that is empty or not a list.
	 *
	 * @param mixed $catalogue The declared catalogue block.
	 *
	 * @return bool True for an object.
	 *
	 * @phpstan-assert-if-true array<string, mixed> $catalogue
	 */
	private static function isCatalogueObject(mixed $catalogue): bool {
		return is_array($catalogue) === true && ($catalogue === [] || array_is_list($catalogue) === false);
	}//end isCatalogueObject()

	/**
	 * Whether a value is one of the classifications.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool True when it is.
	 *
	 * @spec openspec/specs/schema-catalogue-metadata/spec.md#requirement-schemas-can-be-listed-by-classification
	 */
	public static function isClassification(mixed $value): bool {
		return is_string($value) === true && in_array($value, self::CLASSIFICATIONS, true) === true;
	}//end isClassification()

	/**
	 * A serialised schema as an anonymous caller may see it: without the catalogue's contact person.
	 *
	 * @param array<string, mixed> $schema The serialised schema.
	 *
	 * @return array<string, mixed> The schema.
	 *
	 * @spec openspec/specs/schema-catalogue-metadata/spec.md#requirement-a-schema-carries-catalogue-metadata
	 */
	public static function withoutContact(array $schema): array {
		if (is_array($schema['catalogue'] ?? null) === true) {
			unset($schema['catalogue']['contact']);
		}

		return $schema;
	}//end withoutContact()

	/**
	 * The checks inside the catalogue block.
	 *
	 * @param array<string, mixed> $catalogue The block.
	 *
	 * @return array{field: string, message: string}|null The refusal.
	 * @spec openspec/changes/openregister-legacy-quality-cleanup/tasks.md
	 */
	private static function catalogueViolation(array $catalogue): ?array {
		return self::partsViolation(catalogue: $catalogue)
			?? self::frequencyViolation(catalogue: $catalogue)
			?? self::emailViolation(catalogue: $catalogue);
	}//end catalogueViolation()

	/**
	 * The refusal of a `maintainer` or `contact` part that is not an object.
	 *
	 * @param array<string, mixed> $catalogue The catalogue block.
	 *
	 * @return array{field: string, message: string}|null The refusal, or null.
	 */
	private static function partsViolation(array $catalogue): ?array {
		foreach (['maintainer', 'contact'] as $part) {
			if (self::isObjectOrAbsent(value: ($catalogue[$part] ?? null)) === false) {
				return self::refusal(field: 'catalogue.' . $part, message: 'catalogue.' . $part . ' must be an object.');
			}
		}

		return null;
	}//end partsViolation()

	/**
	 * The refusal of an update frequency that is not a known one.
	 *
	 * @param array<string, mixed> $catalogue The catalogue block.
	 *
	 * @return array{field: string, message: string}|null The refusal, or null.
	 */
	private static function frequencyViolation(array $catalogue): ?array {
		$frequency = ($catalogue['updateFrequency'] ?? null);
		if ($frequency !== null && in_array($frequency, self::UPDATE_FREQUENCIES, true) === false) {
			return self::refusal(
				field: 'catalogue.updateFrequency',
				message: 'catalogue.updateFrequency must be one of: ' . implode(', ', self::UPDATE_FREQUENCIES) . '.'
			);
		}

		return null;
	}//end frequencyViolation()

	/**
	 * The refusal of a contact e-mail that is not an e-mail address.
	 *
	 * @param array<string, mixed> $catalogue The catalogue block.
	 *
	 * @return array{field: string, message: string}|null The refusal, or null.
	 */
	private static function emailViolation(array $catalogue): ?array {
		$email = ($catalogue['contact']['email'] ?? null);
		if ($email !== null && (new EmailFormat())->validate(data: $email) === false) {
			return self::refusal(field: 'catalogue.contact.email', message: 'catalogue.contact.email must be an e-mail address.');
		}

		return null;
	}//end emailViolation()

	/**
	 * Whether a value is absent or a JSON object: null, an empty array or an array with keys.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private static function isObjectOrAbsent(mixed $value): bool {
		if ($value === null || $value === []) {
			return true;
		}

		return is_array($value) === true && array_is_list($value) === false;
	}//end isObjectOrAbsent()

	/**
	 * A refusal naming its field.
	 *
	 * @param string $field   The field.
	 * @param string $message The message.
	 *
	 * @return array{field: string, message: string}
	 */
	private static function refusal(string $field, string $message): array {
		return ['field' => $field, 'message' => $message];
	}//end refusal()
}//end class
