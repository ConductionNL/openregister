<?php

/**
 * Picks the translated object name a reader should see.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Db\Schema;

/**
 * The name-picking half of {@see TranslationHandler::translatedName()}.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class TranslatedNamePicker {

	/**
	 * The translated name among the translatable properties, or null when the stored name stays.
	 *
	 * @param array        $stored    The object data before translation, with its language maps.
	 * @param array        $resolved  The same data after resolving translations.
	 * @param list<string> $propNames The translatable property names a render resolves.
	 * @param Schema       $schema    The object's schema.
	 * @param string       $name      The stored object name.
	 *
	 * @return string|null The translated name, or null.
	 */
	public function pick(array $stored, array $resolved, array $propNames, Schema $schema, string $name): ?string {
		$candidates = [];
		foreach ($propNames as $propName) {
			$candidates[$propName] = $this->nameTranslation(map: ($stored[$propName] ?? null), text: ($resolved[$propName] ?? null), name: $name);
		}

		$candidates = array_filter($candidates, 'is_string');
		return $this->preferredName(candidates: $candidates, schema: $schema, name: $name);
	}//end pick()

	/**
	 * A property's resolved text when its stored language map carries the object name, else null.
	 *
	 * @param mixed  $map  The property's stored value.
	 * @param mixed  $text The property's resolved value.
	 * @param string $name The stored object name.
	 *
	 * @return string|null
	 */
	private function nameTranslation(mixed $map, mixed $text, string $name): ?string {
		if ((is_array($map) === false || (new LanguageKeyedMap(value: $map))->isLanguageKeyed() === false) || in_array($name, $map, true) === false) {
			return null;
		}

		return $this->nonEmptyText(text: $text);
	}//end nameTranslation()

	/**
	 * The value when it is a non-empty string, else null.
	 *
	 * @param mixed $text The value.
	 *
	 * @return string|null
	 */
	private function nonEmptyText(mixed $text): ?string {
		if (is_string($text) === true && $text !== '') {
			return $text;
		}

		return null;
	}//end nonEmptyText()

	/**
	 * The name among the candidates a reader should see, or null when the stored name stays.
	 *
	 * Several properties can carry the name in the source language (a title
	 * and an untranslated subject); the configured name field decides, else
	 * the first one that has a translation for this reader.
	 *
	 * @param array<string, string> $candidates The translated texts per property.
	 * @param Schema                $schema     The object's schema.
	 * @param string                $name       The stored object name.
	 *
	 * @return string|null
	 */
	private function preferredName(array $candidates, Schema $schema, string $name): ?string {
		$nameField = ($schema->getConfiguration()['objectNameField'] ?? null);
		if (is_string($nameField) === true && isset($candidates[$nameField]) === true) {
			return $candidates[$nameField];
		}

		return $this->firstOtherText(candidates: $candidates, name: $name);
	}//end preferredName()

	/**
	 * The first candidate that differs from the stored name, or null.
	 *
	 * @param array<string, string> $candidates The translated texts per property.
	 * @param string                $name       The stored object name.
	 *
	 * @return string|null
	 */
	private function firstOtherText(array $candidates, string $name): ?string {
		foreach ($candidates as $text) {
			if ($text !== $name) {
				return $text;
			}
		}

		return null;
	}//end firstOtherText()
}//end class
