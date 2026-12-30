<?php

/**
 * OpenRegister SearchFieldSchema
 *
 * The property definitions a field-qualified search term resolves against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Service\Schemas\PropertyTitles;

/**
 * A schema's properties and the active language, resolving a typed field name to properties.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class SearchFieldSchema {
	/**
	 * Constructor.
	 *
	 * @param array       $properties The schema's property definitions, keyed by name.
	 * @param string|null $language   The active language tag, or null when none is known.
	 */
	public function __construct(
		private array $properties,
		private ?string $language,
	) {
	}//end __construct()

	/**
	 * The properties whose technical name or name in the active language is the wanted name.
	 *
	 * @param string $wanted The typed name, lower case.
	 *
	 * @return array<int, string> The property names, in schema order.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function propertiesNamed(string $wanted): array {
		$matches = [];
		foreach ($this->properties as $name => $property) {
			$name = (string) $name;
			if (mb_strtolower($name) === $wanted || $this->labelMatches(property: $property, wanted: $wanted) === true) {
				$matches[] = $name;
			}
		}

		return $matches;
	}//end propertiesNamed()

	/**
	 * Whether a property's name in the active language is the wanted name.
	 *
	 * @param mixed  $property The property definition.
	 * @param string $wanted   The typed name, lower case.
	 *
	 * @return bool
	 */
	private function labelMatches(mixed $property, string $wanted): bool {
		$titles = self::titles(property: $property);
		if ($this->language === null || $titles === null) {
			return false;
		}

		$label = self::label(titles: $titles, language: $this->language);

		return $label !== null && mb_strtolower($label) === $wanted;
	}//end labelMatches()

	/**
	 * A property's names by lower-case language tag, or null when it declares none.
	 *
	 * @param mixed $property The property definition.
	 *
	 * @return array<string, mixed>|null The names.
	 */
	private static function titles(mixed $property): ?array {
		if (is_array($property) === false || is_array($property[PropertyTitles::KEY] ?? null) === false) {
			return null;
		}

		return array_change_key_case($property[PropertyTitles::KEY], CASE_LOWER);
	}//end titles()

	/**
	 * A property's name in a language: under the language tag, else under its base language.
	 *
	 * @param array<string, mixed> $titles   The property's names, by lower-case language tag.
	 * @param string               $language The language tag.
	 *
	 * @return string|null The name, or null when it has none in that language.
	 */
	private static function label(array $titles, string $language): ?string {
		$tag = strtolower($language);
		foreach ([$tag, explode('-', $tag)[0]] as $candidateTag) {
			if (is_string($titles[$candidateTag] ?? null) === true && $titles[$candidateTag] !== '') {
				return $titles[$candidateTag];
			}
		}

		return null;
	}//end label()
}//end class
