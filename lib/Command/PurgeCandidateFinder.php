<?php

/**
 * PurgeCandidateFinder — finds and destroys the rows the purge command names.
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
 * The purge command's reach into the tables: find a row by UUID outside RBAC
 * and tenancy (trashed rows included) with its schema, and destroy it.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
final class PurgeCandidateFinder {

	/**
	 * Magic-table object lookup and delete.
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
	 * Take the object and schema mappers from the catalog.
	 *
	 * @param SchemaCatalogInterface $catalog Magic-table object lookup and delete, and the schema lookup.
	 *
	 * @return void
	 */
	public function __construct(SchemaCatalogInterface $catalog) {
		$this->objectMapper = $catalog->tables();
		$this->schemaMapper = $catalog->schemas();
	}//end __construct()

	/**
	 * The candidate a UUID resolves to, trashed objects included, with its schema.
	 *
	 * @param string $uuid The object UUID.
	 *
	 * @return PurgeCandidate The candidate.
	 *
	 * @throws \Throwable When no object matches.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function find(string $uuid): PurgeCandidate {
		$object = $this->objectMapper->find(
			identifier: $uuid,
			register: null,
			schema: null,
			includeDeleted: true,
			_rbac: false,
			_multitenancy: false
		);

		return new PurgeCandidate(uuid: $uuid, object: $object, schema: $this->resolveSchema(object: $object));
	}//end find()

	/**
	 * Permanently delete a candidate's row.
	 *
	 * @param PurgeCandidate $candidate The object, cleared for purging.
	 *
	 * @return void
	 *
	 * @throws \Throwable When the delete fails.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function destroy(PurgeCandidate $candidate): void {
		$this->objectMapper->delete($candidate->object);
	}//end destroy()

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
			return $this->schemaMapper->find((int)$schemaId);
		} catch (\Throwable $e) {
			return null;
		}
	}//end resolveSchema()
}//end class
