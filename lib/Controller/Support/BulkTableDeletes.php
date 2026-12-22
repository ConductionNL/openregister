<?php

/**
 * OpenRegister bulk table deletes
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

use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The whole-table deletes of the bulk API: every object of a schema or a register.
 *
 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
 */
final class BulkTableDeletes {
	/**
	 * Bundle the services.
	 *
	 * @param BulkStore $store The bulk store: object service and mappers.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function __construct(
		private readonly BulkStore $store,
	) {
	}//end __construct()

	/**
	 * Delete a schema's objects named by numeric register and schema ids.
	 *
	 * @param array $ids        The `register` and `schema` ids as the route gave them.
	 * @param bool  $hardDelete Remove the rows instead of marking them deleted.
	 *
	 * @return JSONResponse 400 on a non-numeric id, 404 on an unknown schema, otherwise the outcome.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function ofSchemaId(array $ids, bool $hardDelete): JSONResponse {
		$refused = $this->schemaIdRefusal(schema: $ids['schema']);
		if ($refused !== null) {
			return $refused;
		}

		// Set register and schema context.
		$this->store->objectService->setRegister($ids['register']);
		$this->store->objectService->setSchema($ids['schema']);

		$result = $this->deleteObjectsOfTable(
			table: new RegisterSchemaRef(register: (int)$ids['register'], schema: (int)$ids['schema']),
			hardDelete: $hardDelete
		);

		return BulkRefusals::schemaDeleteResponse(result: $result, hardDelete: $hardDelete);
	}//end ofSchemaId()

	/**
	 * Delete every object of the resolved register and schema.
	 *
	 * @param array $resolved   The resolved register and schema ids.
	 * @param bool  $hardDelete Remove the rows instead of marking them deleted.
	 *
	 * @return JSONResponse 404 on an unknown schema, otherwise the outcome.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	public function ofResolved(array $resolved, bool $hardDelete): JSONResponse {
		$missing = $this->schemaNotFound(schemaId: $resolved['schema']);
		if ($missing !== null) {
			return $missing;
		}

		// Set register and schema context using resolved IDs.
		$this->store->objectService->setRegister((string)$resolved['register']);
		$this->store->objectService->setSchema((string)$resolved['schema']);

		$result = $this->deleteObjectsOfTable(
			table: new RegisterSchemaRef(register: $resolved['register'], schema: $resolved['schema']),
			hardDelete: $hardDelete
		);

		return BulkRefusals::schemaObjectsDeleteResponse(
			result: array_merge($result, ['register_id' => $resolved['register']]),
			hardDelete: $hardDelete
		);
	}//end ofResolved()

	/**
	 * Delete every object of a register named by numeric id.
	 *
	 * @param string $register   The register id.
	 * @param bool   $hardDelete Remove the rows instead of marking them deleted.
	 *
	 * @return JSONResponse 400 on a non-numeric id, 404 on an unknown register, otherwise the outcome.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-schema-wide-object-deletion-is-refused-on-an-archival-schema
	 */
	public function ofRegisterId(string $register, bool $hardDelete): JSONResponse {
		if (is_numeric($register) === false) {
			return BulkRefusals::invalidId(what: 'register');
		}

		$missing = $this->registerNotFound(registerId: (int)$register);
		if ($missing !== null) {
			return $missing;
		}

		// Set register context.
		$this->store->objectService->setRegister($register);

		$result = $this->store->objectService->deleteObjectsByRegister(registerId: (int)$register, hardDelete: $hardDelete);

		return BulkRefusals::registerDeleteResponse(result: $result, hardDelete: $hardDelete);
	}//end ofRegisterId()

	/**
	 * Refuse a schema id that is not numeric or names no schema.
	 *
	 * @param string $schema The schema id.
	 *
	 * @return JSONResponse|null 400 on a non-numeric id, 404 on an unknown schema, or null.
	 */
	private function schemaIdRefusal(string $schema): ?JSONResponse {
		if (is_numeric($schema) === false) {
			return BulkRefusals::invalidId(what: 'schema');
		}

		return $this->schemaNotFound(schemaId: (int)$schema);
	}//end schemaIdRefusal()

	/**
	 * Answer 404 when the schema does not load.
	 *
	 * @param mixed $schemaId The schema id.
	 *
	 * @return JSONResponse|null The 404 answer, or null when the schema exists.
	 */
	private function schemaNotFound(mixed $schemaId): ?JSONResponse {
		try {
			$this->store->schemaMapper->find($schemaId);
		} catch (\Throwable $e) {
			return new JSONResponse(
				data: ['error' => 'Schema not found'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return null;
	}//end schemaNotFound()

	/**
	 * The 404 for a register id that names no register, or null when it does.
	 *
	 * @param int $registerId The register id.
	 *
	 * @return JSONResponse|null
	 */
	private function registerNotFound(int $registerId): ?JSONResponse {
		try {
			$this->store->registerMapper->find($registerId);
		} catch (\Throwable $e) {
			return new JSONResponse(
				data: ['error' => 'Register not found'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return null;
	}//end registerNotFound()

	/**
	 * Empty one table through the object service: remove the rows, or mark them deleted.
	 *
	 * @param RegisterSchemaRef $table      The register and schema ids whose objects are deleted.
	 * @param bool              $hardDelete Remove the rows instead of marking them deleted.
	 *
	 * @return array The service's delete outcome.
	 */
	private function deleteObjectsOfTable(RegisterSchemaRef $table, bool $hardDelete): array {
		if ($hardDelete === true) {
			return $this->store->objectService->hardDeleteObjectsOfTable(table: $table);
		}

		return $this->store->objectService->deleteObjectsOfTable(table: $table);
	}//end deleteObjectsOfTable()
}//end class
