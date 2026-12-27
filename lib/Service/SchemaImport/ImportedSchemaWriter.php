<?php

/**
 * OpenRegister Schema Import — ImportedSchemaWriter.
 *
 * Persists one schema a provider import produced through the canonical
 * creation path (SchemaMapper::createFromArray, so uuid, slug, version,
 * facets and the SchemaCreatedEvent audit row apply) and adds it to the
 * target register. Also answers whether a slug is taken already.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport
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

namespace OCA\OpenRegister\Service\SchemaImport;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;

/**
 * Writes imported schemas and reads slug collisions.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
 */
class ImportedSchemaWriter {
	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface   $schemas   The schema mapper (canonical create path).
	 * @param RegisterMapperInterface $registers The register mapper (target register link).
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemas,
		private readonly RegisterMapperInterface $registers,
	) {
	}//end __construct()

	/**
	 * Whether a schema with this slug exists already.
	 *
	 * @param string $slug The proposed or chosen slug.
	 *
	 * @return bool True when the import must stop until the slug changes.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function slugTaken(string $slug): bool {
		return $this->schemas->findAll(limit: 1, filters: ['slug' => $slug]) !== [];
	}//end slugTaken()

	/**
	 * Create the schema and add it to the target register.
	 *
	 * @param array<string, mixed> $schema     The schema array (title, slug, properties, configuration, source).
	 * @param int|null             $registerId The target register, or null for none.
	 *
	 * @return array<string, mixed> id, uuid, slug and register of the created schema.
	 *
	 * @throws \Exception When the validator or the database refuses the schema.
	 *
	 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-004
	 */
	public function write(array $schema, ?int $registerId): array {
		$created = $this->schemas->createFromArray($schema);
		$id      = (int) $created->getId();
		if ($registerId !== null) {
			$this->addToRegister(registerId: $registerId, schemaId: $id);
		}

		return ['id' => $id, 'uuid' => $created->getUuid(), 'slug' => $created->getSlug(), 'register' => $registerId];
	}//end write()

	/**
	 * Add a schema id to a register's schema list when it is not on it yet.
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId   The schema id.
	 *
	 * @return void
	 */
	private function addToRegister(int $registerId, int $schemaId): void {
		$register = $this->registers->find($registerId);
		$schemas  = $register->getSchemas();
		if (in_array($schemaId, $schemas, false) === true) {
			return;
		}

		$schemas[] = $schemaId;
		$register->setSchemas($schemas);
		$this->registers->update($register);
	}//end addToRegister()
}//end class
