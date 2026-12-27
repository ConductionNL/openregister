<?php

/**
 * Follows a dotted path through references to the e-mail address it names.
 *
 * `supplierRef.contactEmail` reads `supplierRef` on the triggering object,
 * follows it to the supplier and returns the supplier's `contactEmail`. Split
 * out of ReferencedAddressNotifier, which mails the addresses this resolves.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaReferenceResolverInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ReferencedAddressLimits;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use Psr\Log\LoggerInterface;

/**
 * Resolves the address an `email` recipient entry names.
 *
 * The referenced object is read as the system, bounded to the triggering
 * object's own organisation, and it must be an object of the schema the
 * reference property's `$ref` names. A property without a `$ref` is not
 * followed.
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */
class ReferencedAddressResolver implements ReferencedAddressLimits {

	/**
	 * The path names no value, or an empty one.
	 */
	public const REASON_NO_REFERENCE = 'no-reference';

	/**
	 * The reference points at an object that does not exist (or cannot be read).
	 */
	public const REASON_REFERENCE_NOT_FOUND = 'reference-not-found';

	/**
	 * The referenced object belongs to another organisation.
	 */
	public const REASON_OTHER_TENANT = 'refused-other-tenant';

	/**
	 * The value at the end of the path is not an e-mail address.
	 */
	public const REASON_NOT_AN_ADDRESS = 'not-an-address';

	/**
	 * Constructor.
	 *
	 * @param ReferenceLookupServices $lookups The object layer, schemas and `$ref` resolver references are followed with.
	 * @param LoggerInterface         $logger  Logger.
	 */
	public function __construct(
		private readonly ReferenceLookupServices $lookups,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The address a path names, or the reason it names none.
	 *
	 * Each segment but the last is read from the current data; when its value
	 * is a reference (a uuid string, or an object carrying `id` or `uuid`) the
	 * referenced object's data becomes the current data. The last segment is
	 * the address. A referenced object must be of the schema the reference
	 * property's `$ref` names; without a schema to read that from, no
	 * reference is followed.
	 *
	 * @param ReferenceOrigin $origin The triggering object, its data and its schema.
	 * @param string          $path   The dotted path, e.g. `supplierRef.contactEmail`.
	 *
	 * @return array{address: string|null, reason: string|null}
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
	 */
	public function resolve(ReferenceOrigin $origin, string $path): array {
		$segments = array_values(array_filter(explode('.', $path), static fn (string $segment): bool => $segment !== ''));
		if ($segments === [] || count($segments) > (self::MAX_HOPS + 1)) {
			return ['address' => null, 'reason' => self::REASON_NO_REFERENCE];
		}

		$last = array_pop($segments);
		$followed = $this->follow(origin: $origin, segments: $segments);
		if ($followed['reason'] !== null) {
			return ['address' => null, 'reason' => $followed['reason']];
		}

		return self::addressIn(value: ($followed['data'][$last] ?? null));
	}//end resolve()

	/**
	 * The email address a path's last value holds, or why it holds none.
	 *
	 * @param mixed $value The value the path's last segment reads.
	 *
	 * @return array{address: string|null, reason: string|null}
	 */
	private static function addressIn(mixed $value): array {
		if (is_string($value) === false || trim($value) === '') {
			return ['address' => null, 'reason' => self::REASON_NO_REFERENCE];
		}

		$address = trim($value);
		if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
			return ['address' => null, 'reason' => self::REASON_NOT_AN_ADDRESS];
		}

		return ['address' => $address, 'reason' => null];
	}//end addressIn()

	/**
	 * Follow each reference segment to the object it names.
	 *
	 * @param ReferenceOrigin    $origin   The triggering object, its data and its schema.
	 * @param array<int, string> $segments The reference segments, in order.
	 *
	 * @return array{data: array<string, mixed>, reason: string|null} The data reached, or why it was not.
	 */
	private function follow(ReferenceOrigin $origin, array $segments): array {
		$at = $origin;
		foreach ($segments as $segment) {
			$next = $this->hop(at: $at, segment: $segment);
			if (is_string($next) === true) {
				return ['data' => [], 'reason' => $next];
			}

			$at = $next;
		}

		return ['data' => $at->data, 'reason' => null];
	}//end follow()

	/**
	 * Follow one reference segment from where the walk stands.
	 *
	 * The position keeps the triggering object, so every hop is held to the
	 * triggering object's tenant; its data and schema move to the referenced object.
	 *
	 * @param ReferenceOrigin $at      The triggering object, with the data and schema reached so far.
	 * @param string          $segment The reference property to follow.
	 *
	 * @return ReferenceOrigin|string The position after the hop, or the reason it could not be made.
	 */
	private function hop(ReferenceOrigin $at, string $segment): ReferenceOrigin|string {
		$related = $this->referencedBy(at: $at, segment: $segment);
		if (is_string($related) === true) {
			return $related;
		}

		if ($this->sameTenant(origin: $at->object, related: $related) === false) {
			return self::REASON_OTHER_TENANT;
		}

		$declared = $this->declaredReference(schema: $at->schema, property: $segment);
		if ($declared === null || $this->isOfDeclaredSchema(property: $declared, related: $related) === false) {
			return self::REASON_REFERENCE_NOT_FOUND;
		}

		return new ReferenceOrigin(object: $at->object, data: $related->getObject(), schema: $this->schemaOf(object: $related));
	}//end hop()

	/**
	 * The object a segment's value references, or the reason there is none.
	 *
	 * @param ReferenceOrigin $at      The data reached so far.
	 * @param string          $segment The reference property.
	 *
	 * @return ObjectEntity|string The referenced object, or why it was not found.
	 */
	private function referencedBy(ReferenceOrigin $at, string $segment): ObjectEntity|string {
		$reference = $this->referenceOf(value: ($at->data[$segment] ?? null));
		if ($reference === null) {
			return self::REASON_NO_REFERENCE;
		}

		return $this->findReferenced(id: $reference) ?? self::REASON_REFERENCE_NOT_FOUND;
	}//end referencedBy()

	/**
	 * The id a stored reference value names, or null.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null
	 */
	private function referenceOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		if (is_string($value) === false || trim($value) === '') {
			return null;
		}

		return trim($value);
	}//end referenceOf()

	/**
	 * Read the referenced object as the system.
	 *
	 * @param string $id The reference.
	 *
	 * @return ObjectEntity|null
	 */
	private function findReferenced(string $id): ?ObjectEntity {
		try {
			return $this->lookups->objects->find(id: $id, options: new ObjectFindOptions(render: false, audit: false), _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[ReferencedAddressNotifier] reference "%s" did not resolve: %s', $id, $e->getMessage())
			);
			return null;
		}
	}//end findReferenced()

	/**
	 * The reference a schema declares for a property, or null when it declares none.
	 *
	 * The property's `$ref` is the only declaration of what the reference may
	 * name, so a property without one accepts nothing: the value is data the
	 * person saving the object controls.
	 *
	 * @param Schema|null $schema   The schema that declares the property.
	 * @param string      $property The reference property.
	 *
	 * @return ReferenceProperty|null
	 */
	private function declaredReference(?Schema $schema, string $property): ?ReferenceProperty {
		$ref = self::refOf(declared: (($schema?->getProperties() ?? [])[$property] ?? null));
		if (is_string($ref) === false || trim($ref) === '') {
			$this->logger->debug(
				sprintf('[ReferencedAddressNotifier] property "%s" declares no $ref, so its reference is not followed', $property)
			);
			return null;
		}

		return new ReferenceProperty(name: $property, ref: trim($ref));
	}//end declaredReference()

	/**
	 * The `$ref` of a property declaration, or null when the declaration is not an array.
	 *
	 * @param mixed $declared The property declaration.
	 *
	 * @return mixed The `$ref` as declared.
	 */
	private static function refOf(mixed $declared): mixed {
		if (is_array($declared) === false) {
			return null;
		}

		return ($declared['$ref'] ?? null);
	}//end refOf()

	/**
	 * Whether a referenced object is of the schema its reference property points at.
	 *
	 * A `$ref` that does not resolve to a schema accepts nothing.
	 *
	 * @param ReferenceProperty $property The reference property and its `$ref`.
	 * @param ObjectEntity      $related  The referenced object.
	 *
	 * @return bool
	 */
	private function isOfDeclaredSchema(ReferenceProperty $property, ObjectEntity $related): bool {
		// System-side: the comparison is metadata, and a writer who cannot read the target schema (an anonymous
		// form submit, a background job) must not silently turn the rule into one that sends nothing.
		$expected = $this->lookups->refs->resolveSchemaReference(reference: $property->ref, scope: SchemaReferenceResolverInterface::SYSTEM_SCOPE);
		$actual = (string)($related->getSchema() ?? '');
		if ($expected === null || $actual === '' || $expected !== $actual) {
			$this->logger->debug(
				sprintf('[ReferencedAddressNotifier] reference "%s" is not an object of the schema "%s" declares', $property->name, $property->ref)
			);
			return false;
		}

		return true;
	}//end isOfDeclaredSchema()

	/**
	 * The schema of a referenced object, for the next hop; null when it cannot be read.
	 *
	 * @param ObjectEntity $object The referenced object.
	 *
	 * @return Schema|null
	 */
	private function schemaOf(ObjectEntity $object): ?Schema {
		$id = (string)($object->getSchema() ?? '');
		if ($id === '') {
			return null;
		}

		try {
			return $this->lookups->schemas->find(id: $id, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->debug(
				sprintf('[ReferencedAddressNotifier] schema "%s" could not be read: %s', $id, $e->getMessage())
			);
			return null;
		}
	}//end schemaOf()

	/**
	 * Whether the referenced object may be read for the triggering one.
	 *
	 * A referenced object without an organisation is not tenant-bound and may
	 * be read. One with an organisation is read only for an object of that
	 * same organisation; an object without one may not reach into a tenant.
	 *
	 * @param ObjectEntity $origin  The triggering object.
	 * @param ObjectEntity $related The referenced object.
	 *
	 * @return bool
	 */
	private function sameTenant(ObjectEntity $origin, ObjectEntity $related): bool {
		$mine = (string)($origin->getOrganisation() ?? '');
		$theirs = (string)($related->getOrganisation() ?? '');
		if ($theirs === '') {
			return true;
		}

		return $mine === $theirs;
	}//end sameTenant()
}//end class
