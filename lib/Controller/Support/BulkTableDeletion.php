<?php

/**
 * OpenRegister BulkTableDeletion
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
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use Exception;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;

/**
 * The whole-table deletions of the bulk endpoints: every object of a schema, of a
 * register-and-schema table, or of a register.
 *
 * BulkController keeps the request flow: the administrator refusal, reading the
 * `hardDelete` flag, resolving slugs and mapping an unexpected failure. This class
 * checks the ids through BulkTableIds, deletes and answers. Extracted from BulkController to lower its
 * coupling (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class BulkTableDeletion {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects The object service the deletions run on.
	 * @param BulkTableIds              $ids     Refuses an id that is not numeric or names nothing.
	 */
	public function __construct(
		private ObjectOperationsInterface $objects,
		private BulkTableIds $ids,
	) {
	}//end __construct()

	/**
	 * Delete every object of a schema in a register, both given as numeric ids.
	 *
	 * @param array{register: string, schema: string} $table      The register and schema ids.
	 * @param bool                                    $hardDelete Whether to delete permanently instead of soft-deleting.
	 *
	 * @return JSONResponse The deletion result, 400 for a schema id that is not numeric, or 404 for a missing schema.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function deleteSchema(array $table, bool $hardDelete): JSONResponse {
		$refused = $this->ids->schemaRefusal(schema: $table['schema']);
		if ($refused !== null) {
			return $refused;
		}

		$this->scope(table: $table);
		$result = $this->deleteTable(
			table: new RegisterSchemaRef(register: (int)$table['register'], schema: (int)$table['schema']),
			hardDelete: $hardDelete
		);

		return BulkTableRefusals::schemaDeleteResponse(result: $result, hardDelete: $hardDelete);
	}//end deleteSchema()

	/**
	 * Delete every object of a resolved register-and-schema table.
	 *
	 * @param array{register: int|string, schema: int|string} $resolved   The resolved register and schema ids.
	 * @param bool                                            $hardDelete Whether to delete permanently instead of soft-deleting.
	 *
	 * @return JSONResponse The deletion result with the register id, or 404 for a missing schema.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function deleteSchemaObjects(array $resolved, bool $hardDelete): JSONResponse {
		$missing = $this->ids->schemaNotFound(schemaId: $resolved['schema']);
		if ($missing !== null) {
			return $missing;
		}

		$this->scope(table: $resolved);
		$result = $this->deleteTable(
			table: new RegisterSchemaRef(register: $resolved['register'], schema: $resolved['schema']),
			hardDelete: $hardDelete
		);

		return BulkTableRefusals::schemaObjectsDeleteResponse(
			result: array_merge($result, ['register_id' => $resolved['register']]),
			hardDelete: $hardDelete
		);
	}//end deleteSchemaObjects()

	/**
	 * Delete every object of a register, given as a numeric id.
	 *
	 * @param string $register   The register id.
	 * @param bool   $hardDelete Whether to delete permanently instead of soft-deleting.
	 *
	 * @return JSONResponse The deletion result, 400 for a register id that is not numeric, or 404 for a missing register.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function deleteRegister(string $register, bool $hardDelete): JSONResponse {
		$refused = $this->ids->registerRefusal(register: $register);
		if ($refused !== null) {
			return $refused;
		}

		$this->objects->setRegister($register);
		$result = $this->objects->deleteObjectsByRegister(registerId: (int)$register, hardDelete: $hardDelete);

		return BulkTableRefusals::registerDeleteResponse(result: $result, hardDelete: $hardDelete);
	}//end deleteRegister()

	/**
	 * The answer for a deletion refused by the object's own state: a state-write refusal, a lock or an archival hold.
	 *
	 * @param Exception $exception What the deletion threw.
	 *
	 * @return JSONResponse|null The answer, or null for any other failure (the controller maps that one).
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function refusedByState(Exception $exception): ?JSONResponse {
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
	}//end refusedByState()

	/**
	 * Soft- or hard-delete every object of one table.
	 *
	 * @param RegisterSchemaRef $table      The register and schema.
	 * @param bool              $hardDelete Whether to delete permanently.
	 *
	 * @return array<string, mixed> The deletion result.
	 */
	private function deleteTable(RegisterSchemaRef $table, bool $hardDelete): array {
		if ($hardDelete === true) {
			return $this->objects->hardDeleteObjectsOfTable(table: $table);
		}

		return $this->objects->deleteObjectsOfTable(table: $table);
	}//end deleteTable()

	/**
	 * Point the object service at the table's register and schema.
	 *
	 * @param array{register: int|string, schema: int|string} $table The register and schema ids.
	 *
	 * @return void
	 */
	private function scope(array $table): void {
		$this->objects->setRegister((string)$table['register']);
		$this->objects->setSchema((string)$table['schema']);
	}//end scope()
}//end class
