<?php

/**
 * Resolves a relation field's UUID to the name of the object it points at.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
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

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Service\Object\CacheHandlerInterface;
use Psr\Log\LoggerInterface;

/**
 * The relation-name half of {@see MetadataHydrationHandler}, split out of it.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class RelationNameResolver {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface       $logger       Logger interface for logging operations.
	 * @param CacheHandlerInterface $cacheHandler Cache handler for UUID-to-name resolution.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly CacheHandlerInterface $cacheHandler,
	) {
	}//end __construct()

	/**
	 * Resolve a relation field value (UUID) to an object name.
	 *
	 * Checks if the field is a relation property (has $ref or format: uuid) in the schema,
	 * extracts the UUID from the value (which may be a string, array, or object), and
	 * resolves it to the referenced object's name via CacheHandler.
	 *
	 * @param FieldValue $field The field name in the schema and its raw value.
	 * @param array $schemaProperties The schema properties for relation detection.
	 *
	 * @return string|null The resolved name, or the original string value if not a relation.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function resolve(FieldValue $field, array $schemaProperties): ?string {
		$uuid = $this->relationUuid(field: $field, schemaProperties: $schemaProperties);
		if ($uuid === null) {
			return $this->stringOrNull(value: $field->value);
		}

		$property = ($schemaProperties[$field->name] ?? []);
		$schemaId = null;
		if (is_array($property) === true) {
			$schemaId = (new RelationPropertyShape(property: $property))->targetSchemaId();
		}

		return $this->objectName(target: new RelationTarget(uuid: $uuid, fieldName: $field->name), schemaId: $schemaId);
	}//end resolve()

	/**
	 * The UUID a relation field refers to.
	 *
	 * @param FieldValue $field The field name in the schema and its raw value.
	 * @param array $schemaProperties The schema properties for relation detection.
	 *
	 * @return string|null The UUID, or null when the value is null, the field is
	 *                     not a relation property, or no UUID is found in the value.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function relationUuid(FieldValue $field, array $schemaProperties): ?string {
		if ($field->value === null) {
			return null;
		}

		$property = $schemaProperties[$field->name] ?? null;
		if ($property === null) {
			return null;
		}

		return (new RelationPropertyShape(property: $property))->uuidIn(value: $field->value);
	}//end relationUuid()

	/**
	 * The name of the object a UUID refers to, via CacheHandler.
	 *
	 * When the relation names its schema, the object is read from that schema's
	 * tables first. The name lookup without it is one query over every magic
	 * table: on PostgreSQL that takes a lock per table inside the save's
	 * transaction, and with the default max_locks_per_transaction the lock table
	 * runs out ('out of shared memory'), which aborts the save.
	 *
	 * @param RelationTarget $target   The related object's UUID and the relation field.
	 * @param int|null       $schemaId The schema the relation points to, when it names one.
	 *
	 * @return string The name, or the UUID itself when name resolution fails.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function objectName(RelationTarget $target, ?int $schemaId = null): string {
		$name = null;
		if ($schemaId !== null) {
			$name = $this->nameInOwnSchema(target: $target, schemaId: $schemaId);
		}

		return $name ?? $this->cachedName(target: $target) ?? $target->uuid;
	}//end objectName()

	/**
	 * The name of the object read from the schema the relation names.
	 *
	 * @param RelationTarget $target   The related object's UUID and the relation field.
	 * @param int            $schemaId The schema the relation points to.
	 *
	 * @return string|null The name, or null when the object has none there or the read fails.
	 */
	private function nameInOwnSchema(RelationTarget $target, int $schemaId): ?string {
		$uuid = $target->uuid;
		try {
			$own = $this->cacheHandler->preloadObjects(identifiers: [$uuid], registerId: null, schemaIds: [$schemaId]);
			return $this->nameAmong(objects: $own, uuid: $uuid);
		} catch (\Exception $e) {
			$this->logOwnSchemaFailure(target: $target, detail: ['schema' => $schemaId, 'error' => $e->getMessage()]);
		}

		return null;
	}//end nameInOwnSchema()

	/**
	 * Log that the related object could not be read in the schema the relation names.
	 *
	 * @param RelationTarget                    $target The related object's UUID and the relation field.
	 * @param array{schema: int, error: string} $detail The schema read and the error.
	 *
	 * @return void
	 */
	private function logOwnSchemaFailure(RelationTarget $target, array $detail): void {
		$this->logger->warning(
			message: '[MetadataHydrationHandler] Failed to read a related object in its own schema',
			context: [
				'file'  => __FILE__,
				'line'  => __LINE__,
				'field' => $target->fieldName,
				'uuid'  => $target->uuid,
			] + $detail
		);
	}//end logOwnSchemaFailure()

	/**
	 * The non-empty name of the object with this UUID among the given objects.
	 *
	 * @param array  $objects The objects read.
	 * @param string   $uuid    The UUID.
	 *
	 * @return string|null
	 */
	private function nameAmong(array $objects, string $uuid): ?string {
		foreach ($objects as $object) {
			if ($object->getUuid() === $uuid && (string)$object->getName() !== '') {
				return (string)$object->getName();
			}
		}

		return null;
	}//end nameAmong()

	/**
	 * The name of the object from the name cache, which looks across every magic table.
	 *
	 * @param RelationTarget $target The related object's UUID and the relation field.
	 *
	 * @return string|null The name, or null when there is none or the lookup fails.
	 */
	private function cachedName(RelationTarget $target): ?string {
		try {
			$names = $this->cacheHandler->getMultipleObjectNames([$target->uuid]);
			if (empty($names[$target->uuid]) === false) {
				return $names[$target->uuid];
			}
		} catch (\Exception $e) {
			$this->logger->warning(
				message: '[MetadataHydrationHandler] Failed to resolve UUID to name',
				context: ['file' => __FILE__, 'line' => __LINE__, 'field' => $target->fieldName, 'uuid' => $target->uuid, 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end cachedName()

	/**
	 * A value when it is a string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The value, or null when it is not a string.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function stringOrNull(mixed $value): ?string {
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end stringOrNull()
}//end class
