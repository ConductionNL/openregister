<?php

/**
 * CascadeCreator — creates one nested object of a cascade.
 *
 * Resolves the schema a property definition references, links the nested
 * object back to its parent through `inversedBy`, saves it without the
 * identity it carries (a nested inline object is always new), and tracks it
 * for the parent's `@self.objects`. Split off CascadingHandler so the handler
 * keeps the walk over the parent's properties.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */

namespace OCA\OpenRegister\Service\Object;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSaveGuards;

/**
 * Creates one nested object of a cascade.
 *
 * @spec openspec/specs/linked-entity-types/spec.md
 */
class CascadeCreator {

	/**
	 * Constructor.
	 *
	 * @param SaveObjectInterface   $saveHandler  Saves the nested object and tracks it for the parent.
	 * @param SchemaMapperInterface $schemaMapper Finds the referenced schema.
	 */
	public function __construct(
		private readonly SaveObjectInterface $saveHandler,
		private readonly SchemaMapperInterface $schemaMapper,
	) {
	}//end __construct()

	/**
	 * Create one nested object in the schema its definition references, linked
	 * back to the parent through `inversedBy`, and track it for the parent's
	 * `@self.objects`.
	 *
	 * @param array         $objectData The nested object.
	 * @param CascadeTarget $target     The parent and the property definition.
	 *
	 * @return string|null The created uuid, or null without a target schema.
	 *
	 * @throws NotAuthorizedException When the caller may not create objects in the target schema.
	 * @throws Exception When the save fails.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	public function create(array $objectData, CascadeTarget $target): ?string {
		$schema = $this->cascadeSchema(definition: $target->definition());
		if ($schema === null) {
			return null;
		}

		$this->saveHandler->assertMayCascadeCreate(schema: $schema, register: self::registerKey(target: $target));

		// A new uuid is generated; default RBAC and multitenancy apply to the cascade.
		$createdObject = $this->saveHandler->saveObject(
			data: self::withoutIdentity(objectData: $this->withInverse(objectData: $objectData, target: $target)),
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $target->register, schema: $schema)),
			guards: new ObjectSaveGuards(rbac: true, multitenancy: true)
		);

		return $this->trackCreated(createdObject: $createdObject);
	}//end create()

	/**
	 * The register a cascade target names, as a string.
	 *
	 * @param CascadeTarget $target The cascade target.
	 *
	 * @return string|null Null when the target names no register.
	 */
	private static function registerKey(CascadeTarget $target): ?string {
		$register = null;
		if ($target->register !== null) {
			$register = (string)$target->register;
		}

		return $register;
	}//end registerKey()

	/**
	 * The schema a `#/components/schemas/<slug>` reference names, or null.
	 *
	 * @param array $definition The property definition.
	 *
	 * @return Schema|null The referenced schema.
	 */
	private function cascadeSchema(array $definition): ?Schema {
		$schemaRef = $definition['$ref'] ?? null;
		if (in_array($schemaRef, [null, ''], true) === true || str_contains($schemaRef, '#/components/schemas/') === false) {
			return null;
		}

		$schemaSlug = substr($schemaRef, strrpos($schemaRef, '/') + 1);
		if ($schemaSlug === '') {
			return null;
		}

		return $this->findSchemaBySlug(slug: $schemaSlug);
	}//end cascadeSchema()

	/**
	 * The nested object with the parent's uuid under the definition's `inversedBy` property.
	 *
	 * @param array         $objectData The nested object.
	 * @param CascadeTarget $target     The parent and the property definition.
	 *
	 * @return array The nested object, linked back when the definition has an inverse.
	 */
	private function withInverse(array $objectData, CascadeTarget $target): array {
		$inversedBy = $target->definition()['inversedBy'] ?? null;
		if ($inversedBy !== null && $inversedBy !== '') {
			$objectData[$inversedBy] = $target->parentUuid;
		}

		return $objectData;
	}//end withInverse()

	/**
	 * Track a created nested object for the parent's `@self.objects`.
	 *
	 * @param ObjectEntity $createdObject The created object.
	 *
	 * @return string|null Its uuid.
	 */
	private function trackCreated(ObjectEntity $createdObject): ?string {
		$createdUuid = $createdObject->getUuid();
		if ($createdUuid !== null) {
			$this->saveHandler->trackCreatedSubObject($createdUuid, $createdObject->jsonSerialize());
		}

		return $createdUuid;
	}//end trackCreated()

	/**
	 * The schema with this slug, compared case-insensitively.
	 *
	 * @param string $slug The schema slug from a `#/components/schemas/<slug>` reference.
	 *
	 * @return Schema|null The schema, or null when none has the slug.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	private function findSchemaBySlug(string $slug): ?Schema {
		foreach ($this->schemaMapper->findAll() as $schema) {
			if (strcasecmp(string1: $schema->getSlug(), string2: $slug) === 0) {
				return $schema;
			}
		}

		return null;
	}//end findSchemaBySlug()

	/**
	 * A nested object without the identity it carries.
	 *
	 * A nested inline object is always created, never updated. The save handler
	 * takes `id` or `@self.id` as the uuid to write to and looks that uuid up
	 * past the read filters, so a caller-chosen id there would overwrite the row
	 * of that uuid with no permission check. The new object gets its own uuid.
	 *
	 * @param array $objectData The nested object.
	 *
	 * @return array The nested object without `id`, `@self.id` and `@self.uuid`.
	 *
	 * @spec openspec/specs/reference-existence-validation/spec.md
	 */
	private static function withoutIdentity(array $objectData): array {
		unset($objectData['id']);
		if (is_array($objectData['@self'] ?? null) === true) {
			unset($objectData['@self']['id'], $objectData['@self']['uuid']);
		}

		return $objectData;
	}//end withoutIdentity()
}//end class
