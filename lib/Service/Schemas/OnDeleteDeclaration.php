<?php

/**
 * OpenRegister onDelete declaration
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
use OCA\OpenRegister\Service\Object\ReferenceKey;

/**
 * A property's `onDelete`: only on a relation (a `$ref` or `referenceSchema`,
 * on the property or its items), one of the referential actions, and with a
 * `referenceKey` only as RESTRICT. Split out of PropertyValidatorHandler.
 *
 * @spec openspec/specs/runtime-schema-api/spec.md
 */
final class OnDeleteDeclaration {
	/**
	 * The actions an onDelete may name.
	 *
	 * @var array<int, string>
	 */
	private const ON_DELETE_ACTIONS = ['CASCADE', 'RESTRICT', 'SET_NULL', 'SET_DEFAULT', 'NO_ACTION'];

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
	public function assert(array $property, string $path): void {
		if (($property['onDelete'] ?? null) === null) {
			return;
		}

		if ($this->isRelation(property: $property) === false) {
			throw new Exception("'onDelete' at '$path' is only valid on relation properties with '\$ref' or 'referenceSchema'");
		}

		$this->assertOnDeleteAction(property: $property, path: $path);
	}//end assert()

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
