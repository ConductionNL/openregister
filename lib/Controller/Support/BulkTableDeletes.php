<?php

/**
 * Deletes and validates every object of a schema or a register.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The whole-table operations of the bulk routes, after the administrator check:
 * delete every object of a schema or of a register (soft, or hard on request),
 * and validate every object of a schema.
 */
final class BulkTableDeletes {
	/**
	 * Bundle the services and the gate.
	 *
	 * @param BulkControllerServices $services The services the bulk routes run on.
	 * @param BulkSchemaGate         $gate     The gate that answers a missing register or schema.
	 */
	public function __construct(
		private readonly BulkControllerServices $services,
		private readonly BulkSchemaGate $gate,
	) {
	}//end __construct()

	/**
	 * Delete every object of a schema named by its numeric id.
	 *
	 * @param string $register   The register id.
	 * @param string $schema     The schema id.
	 * @param bool   $hardDelete Whether to delete for good.
	 *
	 * @return JSONResponse The deletion report, a 400 for a non-numeric id or a 404.
	 */
	public function deleteSchema(string $register, string $schema, bool $hardDelete): JSONResponse {
		if (is_numeric($schema) === false) {
			return BulkRefusals::invalidId(what: 'schema');
		}

		$missing = $this->gate->schemaNotFound(schemaId: (int) $schema);
		if ($missing !== null) {
			return $missing;
		}

		$objects = $this->services->store->objectService;
		$objects->setRegister($register);
		$objects->setSchema($schema);
		$result = $this->deleteObjectsOfTable(
			table: new RegisterSchemaRef(register: (int) $register, schema: (int) $schema),
			hardDelete: $hardDelete
		);

		return BulkRefusals::schemaDeleteResponse(result: $result, hardDelete: $hardDelete);
	}//end deleteSchema()

	/**
	 * Delete every object of a resolved register and schema.
	 *
	 * @param array $resolved   The resolved register and schema ids.
	 * @param bool  $hardDelete Whether to delete for good.
	 *
	 * @return JSONResponse The deletion report, or a 404 for a missing schema.
	 */
	public function deleteSchemaObjects(array $resolved, bool $hardDelete): JSONResponse {
		$missing = $this->gate->schemaNotFound(schemaId: $resolved['schema']);
		if ($missing !== null) {
			return $missing;
		}

		$objects = $this->services->store->objectService;
		$objects->setRegister((string) $resolved['register']);
		$objects->setSchema((string) $resolved['schema']);
		$result = $this->deleteObjectsOfTable(
			table: new RegisterSchemaRef(register: $resolved['register'], schema: $resolved['schema']),
			hardDelete: $hardDelete
		);

		return BulkRefusals::schemaObjectsDeleteResponse(
			result: array_merge($result, ['register_id' => $resolved['register']]),
			hardDelete: $hardDelete
		);
	}//end deleteSchemaObjects()

	/**
	 * Delete every object of a register named by its numeric id.
	 *
	 * @param string $register   The register id.
	 * @param bool   $hardDelete Whether to delete for good.
	 *
	 * @return JSONResponse The deletion report, a 400 for a non-numeric id or a 404.
	 */
	public function deleteRegister(string $register, bool $hardDelete): JSONResponse {
		if (is_numeric($register) === false) {
			return BulkRefusals::invalidId(what: 'register');
		}

		$missing = $this->gate->registerNotFound(registerId: (int) $register);
		if ($missing !== null) {
			return $missing;
		}

		$objects = $this->services->store->objectService;
		$objects->setRegister($register);
		$result = $objects->deleteObjectsByRegister(registerId: (int) $register, hardDelete: $hardDelete);

		return BulkRefusals::registerDeleteResponse(result: $result, hardDelete: $hardDelete);
	}//end deleteRegister()

	/**
	 * Validate every object of a schema named by its numeric id.
	 *
	 * @param string $schema The schema id.
	 *
	 * @return JSONResponse The validation report, or a 400 for a non-numeric id.
	 */
	public function validateSchema(string $schema): JSONResponse {
		if (is_numeric($schema) === false) {
			return BulkRefusals::invalidId(what: 'schema');
		}

		return new JSONResponse(data: $this->services->store->objectService->validateObjectsBySchema((int) $schema));
	}//end validateSchema()

	/**
	 * The response for a refusal a whole-table delete can meet, or null for any other failure.
	 *
	 * @param Exception $exception The failure.
	 *
	 * @return JSONResponse|null The response for an object-state, lock or archival refusal.
	 */
	public function refusal(Exception $exception): ?JSONResponse {
		if ($exception instanceof ObjectStateWriteException) {
			return new JSONResponse(data: $exception->toResponseBody(), statusCode: ObjectStateWriteException::HTTP_STATUS);
		}

		if ($exception instanceof LockedException) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: LockedException::HTTP_STATUS);
		}

		if ($exception instanceof ArchivalImmutableException) {
			return new JSONResponse(data: $exception->toResponseBody(), statusCode: Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refusal()

	/**
	 * Delete the objects of one register and schema, soft or for good.
	 *
	 * @param RegisterSchemaRef $table      The register and schema.
	 * @param bool              $hardDelete Whether to delete for good.
	 *
	 * @return array The deletion result.
	 */
	private function deleteObjectsOfTable(RegisterSchemaRef $table, bool $hardDelete): array {
		if ($hardDelete === true) {
			return $this->services->store->objectService->hardDeleteObjectsOfTable(table: $table);
		}

		return $this->services->store->objectService->deleteObjectsOfTable(table: $table);
	}//end deleteObjectsOfTable()
}//end class
