<?php

/**
 * Which properties a write may not change, which are read-only to the caller, and which protected values an update carries forward.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyRbacHandlerInterface;

/**
 * The write side of property-level authorization.
 *
 * Split from PropertyRbacHandler, which keeps the read and update verdicts
 * and asks this class which submitted properties a write is refused, which
 * properties the caller may read but not update (the read-only hint), and
 * which protected stored values an update that omits them carries forward.
 * Every verdict on one property still comes from the handler.
 *
 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
 */
final class PropertyWriteRefusals {

	/**
	 * Constructor.
	 *
	 * @param PropertyRbacHandlerInterface $access The handler that answers read, update and admin for one property.
	 * @param PropertyRbacRules   $rules  The property authorizations and the lifecycle state's field rules.
	 */
	public function __construct(
		private readonly PropertyRbacHandlerInterface $access,
		private readonly PropertyRbacRules $rules,
	) {
	}//end __construct()

	/**
	 * Properties an update payload omits that the writer may not read (openregister#4170) or may not update.
	 *
	 * The read path strips a property whose `authorization.read` the caller
	 * fails, so a caller doing the natural GET, edit, PUT round trip sends a
	 * body without it, and the PUT null-fill would erase a value the caller was
	 * never shown. These are carried forward exactly as omitted write-only
	 * values are, through {@see restoreWriteOnlyValues()}.
	 *
	 * Omitting one the caller may not update would be the write the rule refuses.
	 * Decided on the STORED record's match envelope; call it on the RAW payload.
	 *
	 * @param ProtectedCarryForward $update The schema whose property authorization applies, the raw incoming update
	 *                                      payload and ObjectEntity::getMatchEnvelope() of the stored record.
	 *
	 * @return array<int, string> Top-level property names to carry forward (possibly empty).
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-update-that-omits-a-property-the-caller-may-not-update-keeps-it
	 */
	public function collectOmittedProtectedProperties(ProtectedCarryForward $update): array {
		if ($this->rules->authorizations->hasAny(properties: $update->schema->getProperties()) === false || $this->access->isAdmin() === true) {
			return [];
		}

		$omitted = [];
		foreach (array_keys($this->rules->authorizations->all(properties: $update->schema->getProperties())) as $propertyName) {
			$propertyName = (string) $propertyName;
			if ($this->carriesForward(update: $update, property: $propertyName) === true) {
				$omitted[] = $propertyName;
			}
		}

		return $omitted;
	}//end collectOmittedProtectedProperties()

	/**
	 * Whether a stored property the payload omits is one the writer may not read, or may not update.
	 *
	 * @param ProtectedCarryForward $update   The schema, the incoming payload and the stored object.
	 * @param string                $property The protected property.
	 *
	 * @return bool True when its omission must be carried forward.
	 */
	private function carriesForward(ProtectedCarryForward $update, string $property): bool {
		$stored = $update->stored;
		if (array_key_exists($property, $update->incoming) === true || array_key_exists($property, $stored) === false) {
			return false;
		}

		return $this->access->canReadProperty(
			property: new SchemaProperty(schema: $update->schema, name: $property),
			request: new PropertyAccessRequest(object: $stored)
		) === false
			|| $this->access->canUpdateProperty(
				property: new SchemaProperty(schema: $update->schema, name: $property),
				request: new PropertyAccessRequest(object: $stored)
			) === false;
	}//end carriesForward()

	/**
	 * Validate writable properties on incoming data
	 *
	 * Returns an array of property names that the user is not allowed to update.
	 * The caller should handle these violations (typically throw a validation error).
	 *
	 * @param PropertyWriteCheck $write The schema with its property definitions, the existing object data (empty for
	 *                                  creates) with the create flag, and the incoming data from the client.
	 *
	 * @return array Array of property names user cannot update
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security (validates incoming writes against
	 *       property update rules; skips unchanged values so PATCH may resubmit protected fields)
	 */
	public function getUnauthorizedProperties(PropertyWriteCheck $write): array {
		// A field the object's state HIDES is refused here and survives both
		// short-circuits below, so GraphQL and every other caller of this
		// method inherit the refusal without a call-site change. It belongs on
		// this path because a hidden field genuinely is one the caller may not
		// touch, and "not authorized to modify" is the true sentence for it.
		//
		// `readOnly` deliberately does NOT come through here. It is not an
		// authorization question, and this method's caller turns its answer
		// into "you are not authorized to modify", which would be the wrong
		// sentence for a field the user can see and normally edit.
		// StateFieldRuleListener refuses that one with 422 naming the field and
		// the state, which is what the requirement's scenario reads.
		$unauthorizedProps = $this->stateHiddenWrites(write: $write);

		// An admin, or a schema without property-level authorization, has no further restrictions.
		if ($this->access->isAdmin() === true || $this->rules->authorizations->hasAny(properties: $write->schema->getProperties()) === false) {
			return $unauthorizedProps;
		}

		$refused = $this->refusedWrites(write: $write);

		return array_values(array_unique([...$unauthorizedProps, ...$refused]));
	}//end getUnauthorizedProperties()

	/**
	 * The submitted governed properties the user may not write.
	 *
	 * @param PropertyWriteCheck $write The schema, the stored object with the create flag, and the incoming data.
	 *
	 * @return array<int, int|string> The refused property names, in schema order
	 */
	private function refusedWrites(PropertyWriteCheck $write): array {
		$refused = [];
		// Check each incoming property that has authorization rules; only submitted ones.
		foreach (array_keys($this->rules->authorizations->all(properties: $write->schema->getProperties())) as $name) {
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

		return $this->access->canUpdateProperty(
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
	private function stateHiddenWrites(PropertyWriteCheck $write): array {
		$object = $write->request->object;
		$incomingData = $write->incoming;
		$source = $object;
		if ($source === []) {
			$source = $incomingData;
		}

		$hidden = $this->rules->stateFieldRules->resolve(schema: $write->schema, data: $source)->getHidden();

		// Resubmitting the stored value is not a change, exactly as the
		// property-authorization loop below allows, so a PATCH may carry
		// the whole object back without tripping over its frozen fields.
		$changed = static fn ($property): bool => array_key_exists($property, $incomingData) === true
			&& ($object[$property] ?? null) !== $incomingData[$property];

		return array_values(array_filter($hidden, $changed));
	}//end stateHiddenWrites()

	/**
	 * The properties the current user may read but may not change, for one object.
	 *
	 * The hint a form disables and `@self.readOnlyProperties` carries. It is a
	 * HINT, not the gate: the save path still refuses a write to any of these
	 * (see {@see getUnauthorizedProperties()}). An admin, and a schema with no
	 * property-level authorization, has nothing read-only. A property with no
	 * `update` rule is writable by anyone who may write the object, so it is
	 * not read-only. A rule's `match` condition is evaluated against the object
	 * handed in.
	 *
	 * @param Schema               $schema The object's schema.
	 * @param array<string, mixed> $object The object data, for a rule's `match` condition.
	 *
	 * @return array<int, string> The read-only property names, in schema order.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-the-client-knows-which-fields-it-may-not-change
	 */
	public function readOnlyProperties(Schema $schema, array $object = []): array {
		if ($this->rules->authorizations->hasAny(properties: $schema->getProperties()) === false || $this->access->isAdmin() === true) {
			return [];
		}

		$request = new PropertyAccessRequest(object: $object);
		$names   = array_map('strval', array_keys($this->rules->authorizations->all(properties: $schema->getProperties())));

		return array_values(
			array_filter(
				$names,
				fn (string $name): bool => $this->isReadOnly(property: new SchemaProperty(schema: $schema, name: $name), request: $request)
			)
		);
	}//end readOnlyProperties()

	/**
	 * Whether the caller may read a property but not update it.
	 *
	 * @param SchemaProperty        $property The schema and property name.
	 * @param PropertyAccessRequest $request  The object the access is for.
	 *
	 * @return bool True when readable and not updatable.
	 */
	private function isReadOnly(SchemaProperty $property, PropertyAccessRequest $request): bool {
		return $this->access->canReadProperty(property: $property, request: $request) === true
			&& $this->access->canUpdateProperty(property: $property, request: $request) === false;
	}//end isReadOnly()
}//end class
