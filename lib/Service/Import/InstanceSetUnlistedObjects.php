<?php

/**
 * InstanceSetUnlistedObjects: saves the exported objects the configuration import leaves alone.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Throwable;

/**
 * Saves the objects of an instance set without a slug, by uuid, through the normal save.
 *
 * Split out of {@see InstanceSetLoader}.
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-field-encrypted-values-leave-the-instance-only-inside-encryption
 */
class InstanceSetUnlistedObjects {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface|null $objects   Saves the objects the import leaves alone (no slug).
	 * @param RegisterMapperInterface|null   $registers Finds a loaded register the import result does not list.
	 */
	public function __construct(
		private readonly ?ObjectOperationsInterface $objects=null,
		private readonly ?RegisterMapperInterface $registers=null,
	) {
	}//end __construct()

	/**
	 * Save the objects the configuration import does not write: those without a slug.
	 *
	 * The configuration import writes only listed objects with an `@self.slug`
	 * (seed data, matched by slug). An exported register's objects usually have
	 * none, so they are saved here by their uuid through the normal save, which
	 * also re-encrypts field-encrypted properties with this instance's key.
	 * A failed save is reported on the object's row, not thrown.
	 *
	 * @param array<string, mixed> $export The register export.
	 * @param array<string, mixed> $result The configuration import's result.
	 * @param string               $name   The register's slug in the set.
	 * @param int|null             $registerId The register the import wrote, when it wrote one.
	 *
	 * @return array<string, true|string> Per uuid, true when saved or the error.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-field-encrypted-values-leave-the-instance-only-inside-encryption
	 */
	public function save(array $export, array $result, string $name, ?int $registerId=null): array {
		$registerId ??= $this->registerIdOf(slug: $name);
		if ($this->objects === null || $registerId === null) {
			return [];
		}

		$saved = [];
		foreach (self::unlistedObjects(export: $export, schemaIds: self::schemaIdsBySlug(result: $result)) as [$uuid, $object, $schemaId]) {
			$target       = new ObjectFindTarget(register: $registerId, schema: $schemaId);
			$saved[$uuid] = $this->saveUnlistedObject(object: $object, options: new ObjectSaveOptions(target: $target, uuid: $uuid));
		}

		return $saved;
	}//end save()

	/**
	 * The schema ids the import wrote, by slug.
	 *
	 * @param array<string, mixed> $result The configuration import's result.
	 *
	 * @return array<string, int> The ids.
	 */
	private static function schemaIdsBySlug(array $result): array {
		$schemaIds = [];
		foreach ((array)($result['schemas'] ?? []) as $schema) {
			$schemaIds[(string)$schema->getSlug()] = (int)$schema->getId();
		}

		return $schemaIds;
	}//end schemaIdsBySlug()

	/**
	 * The exported objects the configuration import leaves alone: with an id, of a written schema, without a slug.
	 *
	 * @param array<string, mixed> $export    The register export.
	 * @param array<string, int>   $schemaIds The written schemas' ids by slug.
	 *
	 * @return list<array{0: string, 1: array<string, mixed>, 2: int}> Each object's uuid, the object and its schema id.
	 */
	private static function unlistedObjects(array $export, array $schemaIds): array {
		$unlisted = [];
		foreach ((array)($export['components']['objects'] ?? []) as $object) {
			$uuid     = ExportedObjectUuid::of(object: $object);
			$schemaId = ($schemaIds[(string)($object['@self']['schema'] ?? '')] ?? null);
			if ($uuid !== null && $schemaId !== null && empty($object['@self']['slug'] ?? null) === true) {
				$unlisted[] = [$uuid, $object, $schemaId];
			}
		}

		return $unlisted;
	}//end unlistedObjects()

	/**
	 * Save one exported object through the normal save, without its export metadata.
	 *
	 * @param array<string, mixed> $object  The exported object.
	 * @param ObjectSaveOptions    $options Its register, schema and uuid.
	 *
	 * @return true|string True when saved, else the error.
	 */
	private function saveUnlistedObject(array $object, ObjectSaveOptions $options): true|string {
		$payload = $object;
		unset($payload['@self'], $payload['id']);
		try {
			$this->objects?->saveObject(object: $payload, options: $options, _rbac: false, _multitenancy: false);
			return true;
		} catch (Throwable $error) {
			return $error->getMessage();
		}
	}//end saveUnlistedObject()

	/**
	 * The id of a register by slug, read without RBAC or tenancy; null when there is none.
	 *
	 * An import that restores a register it already knew may not list it in its result.
	 *
	 * @param string $slug The register's slug.
	 *
	 * @return int|null The id.
	 */
	private function registerIdOf(string $slug): ?int {
		if ($this->registers === null) {
			return null;
		}

		try {
			return (int)$this->registers->find(id: $slug, _rbac: false, _multitenancy: false)->getId();
		} catch (Throwable $error) {
			return null;
		}
	}//end registerIdOf()
}//end class
