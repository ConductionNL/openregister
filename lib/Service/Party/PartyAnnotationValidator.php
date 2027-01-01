<?php

/**
 * Shape validator for the `x-openregister-party` annotation.
 *
 * A declaration that does not parse is worse than none: the schema saves,
 * it reads as a party schema to whoever wrote it, and the addresses the
 * notification engine looks for are never there. So every field is checked
 * at save time and the error names the field.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

/**
 * Validates `x-openregister-party` in a schema shape.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
 */
class PartyAnnotationValidator {

	/**
	 * Validate the annotation in a schema shape.
	 *
	 * @param array<string, mixed> $schema Shape with `properties` and `x-openregister-party`.
	 *
	 * @return array<int, array{code: string, message: string}> Errors; empty when valid or absent.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function validate(array $schema): array {
		$annotation = ($schema['x-openregister-party'] ?? null);
		if ($annotation === null) {
			return [];
		}

		if (is_array($annotation) === false) {
			return [self::notObjectError()];
		}

		return array_merge(
			$this->validateKind(annotation: $annotation),
			(new PartyPropertyFields(declared: self::declaredProperties(schema: $schema)))->errors(annotation: $annotation),
			$this->validateMaxDepth(annotation: $annotation),
			$this->validateProfile(annotation: $annotation, schema: $schema)
		);
	}//end validate()

	/**
	 * The error for an annotation that is not an object.
	 *
	 * @return array{code: string, message: string} The error.
	 */
	private static function notObjectError(): array {
		return [
			'code' => 'party.not-object',
			'message' => 'x-openregister-party must be an object.',
		];
	}//end notObjectError()

	/**
	 * The property names the schema declares.
	 *
	 * @param array<string, mixed> $schema Shape with `properties`.
	 *
	 * @return array<int, string> The names; empty when it declares none.
	 */
	private static function declaredProperties(array $schema): array {
		if (is_array(($schema['properties'] ?? null)) === false) {
			return [];
		}

		return array_map('strval', array_keys($schema['properties']));
	}//end declaredProperties()

	/**
	 * The kind must be a non-empty string of at most 64 characters, the width
	 * of the link table's `party_kind` column. A kind that does not fit is a
	 * kind the link row would truncate, and a truncated kind matches nothing.
	 *
	 * @param array<string, mixed> $annotation The annotation.
	 *
	 * @return array<int, array{code: string, message: string}> Errors.
	 */
	private function validateKind(array $annotation): array {
		if (array_key_exists('kind', $annotation) === false) {
			return [];
		}

		$kind = $annotation['kind'];
		if (is_string($kind) === false || trim($kind) === '' || strlen(trim($kind)) > 64) {
			return [
				[
					'code' => 'party.invalid-kind',
					'message' => 'x-openregister-party "kind" must be a non-empty string of at most 64 characters.',
				],
			];
		}

		return [];
	}//end validateKind()

	/**
	 * The depth bound must be a positive integer.
	 *
	 * @param array<string, mixed> $annotation The annotation.
	 *
	 * @return array<int, array{code: string, message: string}> Errors.
	 */
	private function validateMaxDepth(array $annotation): array {
		if (array_key_exists('maxDepth', $annotation) === false) {
			return [];
		}

		$depth = $annotation['maxDepth'];
		if (is_int($depth) === false || $depth <= 0) {
			return [
				[
					'code' => 'party.invalid-max-depth',
					'message' => 'x-openregister-party "maxDepth" must be a positive integer.',
				],
			];
		}

		return [];
	}//end validateMaxDepth()

	/**
	 * A declared profile must be one OpenRegister ships, and the schema must
	 * carry its properties with their types.
	 *
	 * @param array<string, mixed> $annotation The annotation.
	 * @param array<string, mixed> $schema     Shape with `properties`.
	 *
	 * @return array<int, array{code: string, message: string}> Errors.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-schema-may-declare-a-shipped-profile
	 */
	private function validateProfile(array $annotation, array $schema): array {
		if (array_key_exists('profile', $annotation) === false) {
			return [];
		}

		$name    = $annotation['profile'];
		$profile = self::shippedProfile(name: $name);
		if ($profile === null) {
			return [self::unknownProfile(name: $name)];
		}

		return $profile->departures(declared: (array) ($schema['properties'] ?? []));
	}//end validateProfile()

	/**
	 * The error for a declared profile OpenRegister does not ship.
	 *
	 * @param mixed $name The declared profile name.
	 *
	 * @return array{code: string, message: string} The error.
	 */
	private static function unknownProfile(mixed $name): array {
		return [
			'code' => 'party.unknown-profile',
			'message' => sprintf('x-openregister-party "profile" names %s, which is not a profile OpenRegister ships.', json_encode($name)),
		];
	}//end unknownProfile()

	/**
	 * The shipped profile a declared name points at, or null when the name is not a string or not shipped.
	 *
	 * @param mixed $name The declared profile name.
	 *
	 * @return PartyProfile|null The profile.
	 */
	private static function shippedProfile(mixed $name): ?PartyProfile {
		if (is_string($name) === false) {
			return null;
		}

		return (new PartyProfiles())->find(name: trim($name));
	}//end shippedProfile()
}//end class
