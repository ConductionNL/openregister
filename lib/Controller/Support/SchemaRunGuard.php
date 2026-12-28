<?php

/**
 * OpenRegister schema run lookups of the schema migration endpoints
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
use OCP\IRequest;

/**
 * The lookups every schema migration endpoint starts with: the schema, the register
 * holding its objects, the plan the caller sent and a run of the schema. Each answers
 * the value, or the refusal the endpoint returns as it is.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
final class SchemaRunGuard {
	/**
	 * Constructor.
	 *
	 * @param SchemaMigrationControllerServices $services The schema migration controller services.
	 * @param IRequest                          $request  The request the plan is read from.
	 */
	public function __construct(
		private readonly SchemaMigrationControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The schema, or the 404 when it does not exist.
	 *
	 * @param int $id The schema id.
	 *
	 * @return Schema|JSONResponse The schema or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function findSchema(int $id): Schema|JSONResponse {
		try {
			return $this->services->mappers->schemaMapper->find($id);
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => 'Schema not found'], 404);
		}
	}//end findSchema()

	/**
	 * The register an existing schema's objects live in, or the refusal.
	 *
	 * @param int $id The schema id.
	 *
	 * @return int|JSONResponse The register id or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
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
	 * @return int|JSONResponse The register id or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function registerIdOf(int $id): int|JSONResponse {
		$registerId = $this->services->domain->objectReader->resolveRegisterId(schemaId: $id);
		if ($registerId === null) {
			return new JSONResponse(['error' => 'No register contains this schema'], 422);
		}

		return $registerId;
	}//end registerIdOf()

	/**
	 * The migration plan the caller sent for an existing schema, or the refusal.
	 *
	 * @param int $id The schema id.
	 *
	 * @return array<string, mixed>|JSONResponse The plan or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function requestedPlan(int $id): array|JSONResponse {
		$schema = $this->findSchema(id: $id);
		if ($schema instanceof JSONResponse) {
			return $schema;
		}

		$plan = $this->request->getParam('plan');
		if (is_array($plan) === false) {
			return new JSONResponse(['error' => 'A "plan" array is required'], 422);
		}

		return $plan;
	}//end requestedPlan()

	/**
	 * A run that belongs to the schema, or the 404.
	 *
	 * @param int $id  The schema id.
	 * @param int $run The run id.
	 *
	 * @return SchemaRun|JSONResponse The run or the refusal.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function runOfSchema(int $id, int $run): SchemaRun|JSONResponse {
		try {
			$entity = $this->services->mappers->runMapper->find($run);
		} catch (DoesNotExistException) {
			return new JSONResponse(['error' => 'Run not found'], 404);
		}

		if ($entity->getSchemaId() !== $id) {
			return new JSONResponse(['error' => 'Run does not belong to this schema'], 404);
		}

		return $entity;
	}//end runOfSchema()
}//end class
