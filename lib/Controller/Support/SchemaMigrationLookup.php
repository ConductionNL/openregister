<?php

/**
 * OpenRegister schema-migration lookups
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
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaRun;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The schema, register and run a schema-migration route acts on, or the error answer when one is missing.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaMigrationLookup {
	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationMappers $mappers The schema and run mappers.
	 * @param SchemaMigrationDomain  $domain  Locates a schema's register.
	 */
	public function __construct(
		private readonly SchemaMigrationMappers $mappers,
		private readonly SchemaMigrationDomain $domain,
	) {
	}//end __construct()

	/**
	 * The schema, or a 404 when it does not exist.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema|JSONResponse
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function schema(int $id): Schema|JSONResponse {
		try {
			return $this->mappers->schemaMapper->find($id);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'Schema not found'], 404);
		}
	}//end schema()

	/**
	 * The register of an existing schema: a 404 when the schema does not exist, a 422 when no register holds it.
	 *
	 * @param int $id The schema id.
	 *
	 * @return int|JSONResponse
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function registerIdFor(int $id): int|JSONResponse {
		$schema = $this->schema(id: $id);
		if ($schema instanceof JSONResponse) {
			return $schema;
		}

		return $this->registerIdOf(id: $id);
	}//end registerIdFor()

	/**
	 * The register that holds a schema, or a 422 when none does.
	 *
	 * @param int $id The schema id.
	 *
	 * @return int|JSONResponse
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function registerIdOf(int $id): int|JSONResponse {
		$registerId = $this->domain->objectReader->resolveRegisterId(schemaId: $id);
		if ($registerId === null) {
			return new JSONResponse(['error' => 'No register contains this schema'], 422);
		}

		return $registerId;
	}//end registerIdOf()

	/**
	 * A run of the schema, or a 404 when it does not exist or belongs to another schema.
	 *
	 * @param int $id  The schema id.
	 * @param int $run The run id.
	 *
	 * @return SchemaRun|JSONResponse
	 *
	 * @spec openspec/specs/schema-migration/spec.md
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
