<?php

/**
 * OpenRegister source language declaration
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schemas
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

namespace OCA\OpenRegister\Service\Schemas;

use Exception;

/**
 * A property's `sourceLanguage`: only on a translatable property, and a
 * BCP-47 language tag. Split out of PropertyValidatorHandler.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class SourceLanguageDeclaration {
	/**
	 * Refuse a sourceLanguage on a property that is not translatable, or one that is not a BCP-47 tag.
	 *
	 * @param array  $property The property definition to check.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When the sourceLanguage modifier is misplaced or malformed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function assert(array $property, string $path): void {
		if (array_key_exists('sourceLanguage', $property) === false) {
			return;
		}

		if (($property['translatable'] ?? false) !== true) {
			throw new Exception("'sourceLanguage' at '$path' requires translatable: true");
		}

		$this->assertLanguageTag(sourceLanguage: $property['sourceLanguage'], path: $path);
	}//end assert()

	/**
	 * Refuse a sourceLanguage that is not a non-empty BCP-47 tag.
	 *
	 * The syntax check is basic: 2-3 lowercase letters, then optional
	 * region or subtag suffixes.
	 *
	 * @param mixed  $sourceLanguage The declared source language.
	 * @param string $path           The current path in the schema, for the message.
	 *
	 * @throws Exception When the value is empty, not a string, or not a BCP-47 tag.
	 *
	 * @return void
	 */
	private function assertLanguageTag(mixed $sourceLanguage, string $path): void {
		if (is_string($sourceLanguage) === false || $sourceLanguage === '') {
			throw new Exception("'sourceLanguage' at '$path' must be a non-empty string");
		}

		if (preg_match('/^[a-z]{2,3}(-[a-zA-Z0-9]{2,8})*$/D', $sourceLanguage) !== 1) {
			throw new Exception(
				"'sourceLanguage' at '$path' is not a valid BCP-47 language tag: '$sourceLanguage'"
			);
		}
	}//end assertLanguageTag()
}//end class
