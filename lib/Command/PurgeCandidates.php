<?php

/**
 * PurgeCandidates — finds the object a purge names, with its schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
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

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * Finds the objects PurgeObjectCommand is asked to purge: by UUID, trashed
 * ones included, outside RBAC and tenancy, each with the schema whose
 * archival annotation decides whether it may go.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
final class PurgeCandidates {
	/**
	 * Magic-table object lookup.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $objectMapper;

	/**
	 * Schema lookup, to read the archival annotation.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Constructor.
	 *
	 * @param SchemaCatalogInterface $catalog The magic-table object lookup and the schema lookup.
	 */
	public function __construct(SchemaCatalogInterface $catalog) {
		$this->objectMapper = $catalog->tables();
		$this->schemaMapper = $catalog->schemas();
	}//end __construct()

	/**
	 * The candidate a named UUID makes, with its schema resolved.
	 *
	 * @param string $uuid The object UUID as named.
	 *
	 * @return PurgeCandidate The candidate.
	 *
	 * @throws \Throwable When no object matches.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function find(string $uuid): PurgeCandidate {
		$object = $this->findIncludingDeleted(uuid: $uuid);
		return new PurgeCandidate(uuid: $uuid, object: $object, schema: $this->resolveSchema(object: $object));
	}//end find()

	/**
	 * Find an object by UUID, trashed ones included, outside RBAC and tenancy.
	 *
	 * @param string $uuid The object UUID.
	 *
	 * @return ObjectEntity The object.
	 *
	 * @throws \Throwable When no object matches.
	 */
	private function findIncludingDeleted(string $uuid): ObjectEntity {
		return $this->objectMapper->find(
			identifier: $uuid,
			register: null,
			schema: null,
			includeDeleted: true,
			_rbac: false,
			_multitenancy: false
		);
	}//end findIncludingDeleted()

	/**
	 * Resolve an object's schema, or null when it cannot be found.
	 *
	 * @param ObjectEntity $object The object whose schema to resolve.
	 *
	 * @return Schema|null The schema, or null.
	 */
	private function resolveSchema(ObjectEntity $object): ?Schema {
		$schemaId = $object->getSchema();
		if ($schemaId === null || $schemaId === '') {
			return null;
		}

		try {
			// System read: the definition serves this step's own work (register-schema-read-rbac).
			return $this->schemaMapper->find((int)$schemaId, _rbac: false);
		} catch (\Throwable $e) {
			return null;
		}
	}//end resolveSchema()
}//end class
