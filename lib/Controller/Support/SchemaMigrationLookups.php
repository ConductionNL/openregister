<?php

/**
 * OpenRegister schema migration lookups
 *
 * The schema, its register and its runs the schema migration endpoints act on, or the refusal when one is missing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaRun;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Lookups of the schema migration endpoints, answering a 404 or 422 refusal instead of throwing.
 */
final class SchemaMigrationLookups {
	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationMappers $mappers Schema and run lookups.
	 * @param SchemaMigrationDomain $domain The object reader that resolves a schema's register.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly SchemaMigrationMappers $mappers,
		private readonly SchemaMigrationDomain $domain,
	) {
	}//end __construct()

	/**
	 * The schema, or the 404 when it does not exist.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema|JSONResponse The schema, or the refusal.
	 */
	public function findSchema(int $id): Schema|JSONResponse {
		try {
			return $this->mappers->schemaMapper->find($id);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Schema not found'], 404);
		}
	}//end findSchema()

	/**
	 * The register an existing schema's objects live in, or the refusal.
	 *
	 * @param int $id The schema id.
	 *
	 * @return int|JSONResponse The register id, or a 404/422 refusal.
	 */
	public function registerIdFor(int $id): int|JSONResponse {
		$schema = $this->findSchema(id: $id);
		if ($schema instanceof JSONResponse) {
			return $schema;
		}

		return $this->registerIdOf(id: $id);
	}//end registerIdFor()

	/**
	 * The register containing a schema, or the 422 when none does.
	 *
	 * @param int $id The schema id.
	 *
	 * @return int|JSONResponse The register id, or the refusal.
	 */
	public function registerIdOf(int $id): int|JSONResponse {
		$registerId = $this->domain->objectReader->resolveRegisterId(schemaId: $id);
		if ($registerId === null) {
			return new JSONResponse(['error' => 'No register contains this schema'], 422);
		}

		return $registerId;
	}//end registerIdOf()

	/**
	 * A run that belongs to the schema, or the 404.
	 *
	 * @param int $id The schema id.
	 * @param int $run The run id.
	 *
	 * @return SchemaRun|JSONResponse The run, or the refusal.
	 */
	public function runOfSchema(int $id, int $run): SchemaRun|JSONResponse {
		try {
			$entity = $this->mappers->runMapper->find($run);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Run not found'], 404);
		}

		if ($entity->getSchemaId() !== $id) {
			return new JSONResponse(['error' => 'Run does not belong to this schema'], 404);
		}

		return $entity;
	}//end runOfSchema()
}//end class
