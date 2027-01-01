<?php

/**
 * OpenRegister unenforced RBAC declarations
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Configuration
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

namespace OCA\OpenRegister\Service\Configuration;

/**
 * Finds the `x-property-rbac` blocks in an imported schema, which OpenRegister does not enforce.
 *
 * Leaf apps declared row rules there (learniq on 40 schemas) and they imported
 * without error while every signed-in user could read every row (#4064). Ruben's
 * decision (8 Dec 2026): apps move to native `authorization` match rules, and the
 * import warns on `x-property-rbac` so an app cannot ship a rule that does nothing.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-import-warns-about-x-property-rbac-which-is-not-enforced
 */
final class UnenforcedRbacDeclarations {

	/**
	 * The keyword nothing reads.
	 */
	public const KEYWORD = 'x-property-rbac';

	/**
	 * The import warning for one schema, or null when it declares no `x-property-rbac`.
	 *
	 * @param array<string, mixed> $data The schema definition as imported.
	 *
	 * @return array{family: string, schema: string, messages: list<string>}|null
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-import-warns-about-x-property-rbac-which-is-not-enforced
	 */
	public function warning(array $data): ?array {
		$places = $this->places(data: $data);
		if ($places === []) {
			return null;
		}

		$hasAuthorization = (empty($data['authorization']) === false);
		$messages         = [];
		foreach ($places as $place) {
			$messages[] = $this->message(place: $place, hasAuthorization: $hasAuthorization);
		}

		return ['family' => 'property-rbac', 'schema' => (string) ($data['slug'] ?? ''), 'messages' => $messages];
	}//end warning()

	/**
	 * The warning line for one place that declares the keyword.
	 *
	 * @param string $place            Where the keyword is declared.
	 * @param bool   $hasAuthorization Whether the schema has an authorization block.
	 *
	 * @return string The message, naming the open read access when there is no authorization block.
	 */
	private function message(string $place, bool $hasAuthorization): string {
		$message = sprintf(
			'%s on %s is not enforced: OpenRegister ignores it. Declare the rule as an authorization block with match entries instead.',
			self::KEYWORD,
			$place
		);
		if ($hasAuthorization === false) {
			$message .= ' This schema has no authorization block, so every signed-in user of the organisation can read its objects.';
		}

		return $message;
	}//end message()

	/**
	 * Where the schema declares the keyword: the schema itself and each property.
	 *
	 * @param array<string, mixed> $data The schema definition.
	 *
	 * @return list<string> Human names of the places.
	 */
	private function places(array $data): array {
		$places = [];
		if (array_key_exists(self::KEYWORD, $data) === true) {
			$places[] = 'the schema';
		}

		return array_merge($places, self::propertyPlaces(properties: ($data['properties'] ?? [])));
	}//end places()

	/**
	 * The properties that declare the keyword, by human name; none when properties is not a map.
	 *
	 * @param mixed $properties The schema's `properties`.
	 *
	 * @return list<string> Human names of the places.
	 */
	private static function propertyPlaces(mixed $properties): array {
		if (is_array($properties) === false) {
			return [];
		}

		$places = [];
		foreach ($properties as $name => $property) {
			if (is_array($property) === true && array_key_exists(self::KEYWORD, $property) === true) {
				$places[] = "property '$name'";
			}
		}

		return $places;
	}//end propertyPlaces()
}//end class
