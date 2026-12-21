<?php

/**
 * PropertyWriteChecks: the properties a write may not change or must carry forward.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Kernel\Contracts\Core\FieldRulesSourceInterface;

/**
 * Finds the properties a write changes without the right to, and the protected properties an update must carry forward.
 *
 * Split out of PropertyRbacHandler, which answers getUnauthorizedProperties() and collectOmittedProtectedProperties() with it.
 */
class PropertyWriteChecks {

	/**
	 * Constructor.
	 *
	 * @param PropertyRuleCheck         $ruleCheck       Whether the caller may read or update a property.
	 * @param FieldRulesSourceInterface $stateFieldRules The lifecycle state's field rules.
	 */
	public function __construct(
		private readonly PropertyRuleCheck $ruleCheck,
		private readonly FieldRulesSourceInterface $stateFieldRules,
	) {
	}//end __construct()

	/**
	 * Whether a stored property the payload omits is one the writer may not read, or may not update.
	 *
	 * @param ProtectedCarryForward $update   The schema, the incoming payload and the stored object.
	 * @param string                $property The protected property.
	 *
	 * @return bool True when its omission must be carried forward.
	 */
	public function carriesForward(ProtectedCarryForward $update, string $property): bool {
		$stored = $update->stored;
		if (array_key_exists($property, $update->incoming) === true || array_key_exists($property, $stored) === false) {
			return false;
		}

		return $this->ruleCheck->mayRead(
			property: new SchemaProperty(schema: $update->schema, name: $property),
			request: new PropertyAccessRequest(object: $stored)
		) === false
			|| $this->ruleCheck->mayUpdate(
				property: new SchemaProperty(schema: $update->schema, name: $property),
				request: new PropertyAccessRequest(object: $stored)
			) === false;
	}//end carriesForward()

	/**
	 * The submitted governed properties the user may not write.
	 *
	 * @param PropertyWriteCheck $write The schema, the stored object with the create flag, and the incoming data.
	 *
	 * @return array<int, int|string> The refused property names, in schema order
	 */
	public function refusedWrites(PropertyWriteCheck $write): array {
		$refused = [];
		// Check each incoming property that has authorization rules; only submitted ones.
		foreach (array_keys((new PropertyAuthorization())->all(properties: $write->schema->getProperties())) as $name) {
			if (array_key_exists($name, $write->incoming) === true
				&& $this->refusesChange(write: $write, property: $name) === true
			) {
				$refused[] = $name;
			}
		}

		return $refused;
	}//end refusedWrites()

	/**
	 * Whether the user may not write a submitted value to one property.
	 *
	 * @param PropertyWriteCheck $write    The schema, the stored object with the create flag, and the incoming data.
	 * @param int|string         $property The submitted property.
	 *
	 * @return bool True when the write is refused
	 */
	private function refusesChange(PropertyWriteCheck $write, int|string $property): bool {
		$request = $write->request;

		// Skip authorization check if the value hasn't actually changed.
		// This allows PATCH operations to include unchanged protected fields
		// without triggering authorization errors. Kept by decision (#1795, 8 Dec
		// 2026): resubmitting the stored value is no write, so it is neither
		// refused nor audited (auth-system, unchanged protected values).
		if ($request->isCreate === false
			&& array_key_exists($property, $request->object) === true
			&& $write->incoming[$property] === $request->object[$property]
		) {
			return false;
		}

		return $this->ruleCheck->mayUpdate(
			property: new SchemaProperty(schema: $write->schema, name: $property),
			request: new PropertyAccessRequest(object: $request->object, isCreate: $request->isCreate)
		) === false;
	}//end refusesChange()

	/**
	 * The incoming properties the object's current lifecycle state hides.
	 *
	 * Only `hidden` answers here. `readOnly` and `required` are refusals ABOUT
	 * the write rather than about a property the caller may not touch, and both
	 * name the state in their message, so both live in StateFieldRuleListener.
	 *
	 * @param PropertyWriteCheck $write The schema, the stored object and the incoming data.
	 *
	 * @return array Array of property names the state hides
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	public function stateHiddenWrites(PropertyWriteCheck $write): array {
		$object = $write->request->object;
		$incomingData = $write->incoming;
		$source = $object;
		if ($source === []) {
			$source = $incomingData;
		}

		$hidden = $this->stateFieldRules->resolve(schema: $write->schema, data: $source)->getHidden();

		// Resubmitting the stored value is not a change, exactly as the
		// property-authorization loop below allows, so a PATCH may carry
		// the whole object back without tripping over its frozen fields.
		$changed = static fn ($property): bool => array_key_exists($property, $incomingData) === true
			&& ($object[$property] ?? null) !== $incomingData[$property];

		return array_values(array_filter($hidden, $changed));
	}//end stateHiddenWrites()
}//end class
