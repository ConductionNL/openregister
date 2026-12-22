<?php

/**
 * OpenRegister property delete and language rules.
 *
 * Checks the two modifiers that name behaviour outside the property itself:
 * the source language of a translatable property and the onDelete action of a
 * relation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schemas;

use Exception;
use OCA\OpenRegister\Service\Object\ReferenceKey;

/**
 * The save-time rules for sourceLanguage and onDelete.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
class PropertyDeleteAndLanguageRules {

	/**
	 * The actions an onDelete may name.
	 *
	 * @var array<int, string>
	 */
	private const ON_DELETE_ACTIONS = ['CASCADE', 'RESTRICT', 'SET_NULL', 'SET_DEFAULT', 'NO_ACTION'];

	/**
	 * Refuse a sourceLanguage on a property that is not translatable, or that is not a BCP-47 tag.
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
	public function assertSourceLanguage(array $property, string $path): void {
		if (array_key_exists('sourceLanguage', $property) === false) {
			return;
		}

		if (($property['translatable'] ?? false) !== true) {
			throw new Exception("'sourceLanguage' at '$path' requires translatable: true");
		}

		$this->assertLanguageTag(sourceLanguage: $property['sourceLanguage'], path: $path);
	}//end assertSourceLanguage()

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

	/**
	 * Refuse an onDelete outside a relation, outside the known actions, or other than RESTRICT on a reference by key.
	 *
	 * A reference by key only refuses: the other actions rewrite or delete by
	 * uuid and would act on the wrong value. An empty referenceKey or the
	 * literal `uuid` is a plain uuid reference, read the way the delete reads it.
	 *
	 * @param array  $property The property definition to check.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When the onDelete action is not allowed here.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	public function assertOnDelete(array $property, string $path): void {
		if (($property['onDelete'] ?? null) === null) {
			return;
		}

		if ($this->isRelation(property: $property) === false) {
			throw new Exception("'onDelete' at '$path' is only valid on relation properties with '\$ref' or 'referenceSchema'");
		}

		$this->assertOnDeleteAction(property: $property, path: $path);
	}//end assertOnDelete()

	/**
	 * Refuse an onDelete action other than RESTRICT on a reference by key, or outside the known actions.
	 *
	 * @param array  $property The relation property definition.
	 * @param string $path     The current path in the schema, for the message.
	 *
	 * @throws Exception When the action is not allowed.
	 *
	 * @return void
	 */
	private function assertOnDeleteAction(array $property, string $path): void {
		$upperValue = strtoupper((string)$property['onDelete']);
		if ((new ReferenceKey())->keyOf(property: $property) !== null && $upperValue !== 'RESTRICT') {
			throw new Exception("'referenceKey' at '$path' is only valid with onDelete RESTRICT");
		}

		if (in_array($upperValue, self::ON_DELETE_ACTIONS, true) === false) {
			$validList = implode(', ', self::ON_DELETE_ACTIONS);
			throw new Exception("Invalid onDelete value '{$property['onDelete']}' at '$path'. Must be one of: {$validList}");
		}
	}//end assertOnDeleteAction()

	/**
	 * Whether the property, or its items, references another schema.
	 *
	 * @param array $property The property definition.
	 *
	 * @return bool True when a `$ref` or `referenceSchema` is declared.
	 */
	private function isRelation(array $property): bool {
		$items = ($property['items'] ?? null);
		if (is_array($items) === false) {
			$items = [];
		}

		return isset($property['$ref']) === true || isset($items['$ref']) === true
			|| isset($property['referenceSchema']) === true || isset($items['referenceSchema']) === true;
	}//end isRelation()
}//end class
