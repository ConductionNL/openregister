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
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * The whole-table deletions of the bulk endpoints: every object of a schema, of a
 * register-and-schema table, or of a register.
 *
 * BulkController keeps the request flow: the administrator refusal, reading the
 * `hardDelete` flag, resolving slugs and mapping an unexpected failure. This class
 * checks the ids, deletes and answers. Extracted from BulkController to lower its
 * coupling (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
final readonly class BulkTableDeletion {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects   The object service the deletions run on.
	 * @param SchemaMapperInterface     $schemas   Finds a schema, to answer 404 for a missing one.
	 * @param RegisterMapperInterface   $registers Finds a register, to answer 404 for a missing one.
	 */
	public function __construct(
		private ObjectOperationsInterface $objects,
		private SchemaMapperInterface $schemas,
		private RegisterMapperInterface $registers,
	) {
	}//end __construct()

	/**
	 * Delete every object of a schema in a register, both given as numeric ids.
	 *
	 * @param string $register   The register id.
	 * @param string $schema     The schema id.
	 * @param bool   $hardDelete Whether to delete permanently instead of soft-deleting.
	 *
	 * @return JSONResponse The deletion result, 400 for a schema id that is not numeric, or 404 for a missing schema.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function deleteSchema(string $register, string $schema, bool $hardDelete): JSONResponse {
		if (is_numeric($schema) === false) {
			return BulkRefusals::invalidId(what: 'schema');
		}

		$missing = $this->schemaNotFound(schemaId: (int)$schema);
		if ($missing !== null) {
			return $missing;
		}

		$this->objects->setRegister($register);
		$this->objects->setSchema($schema);
		$result = $this->deleteTable(
			table: new RegisterSchemaRef(register: (int)$register, schema: (int)$schema),
			hardDelete: $hardDelete
		);

		return BulkRefusals::schemaDeleteResponse(result: $result, hardDelete: $hardDelete);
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
		$missing = $this->schemaNotFound(schemaId: $resolved['schema']);
		if ($missing !== null) {
			return $missing;
		}

		$this->objects->setRegister((string)$resolved['register']);
		$this->objects->setSchema((string)$resolved['schema']);
		$result = $this->deleteTable(
			table: new RegisterSchemaRef(register: $resolved['register'], schema: $resolved['schema']),
			hardDelete: $hardDelete
		);

		return BulkRefusals::schemaObjectsDeleteResponse(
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
		if (is_numeric($register) === false) {
			return BulkRefusals::invalidId(what: 'register');
		}

		$missing = $this->registerNotFound(registerId: (int)$register);
		if ($missing !== null) {
			return $missing;
		}

		$this->objects->setRegister($register);
		$result = $this->objects->deleteObjectsByRegister(registerId: (int)$register, hardDelete: $hardDelete);

		return BulkRefusals::registerDeleteResponse(result: $result, hardDelete: $hardDelete);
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
	 * A 404 answer when the schema does not exist.
	 *
	 * @param int|string $schemaId The schema id.
	 *
	 * @return JSONResponse|null The 404, or null when the schema exists.
	 */
	private function schemaNotFound(int|string $schemaId): ?JSONResponse {
		try {
			$this->schemas->find($schemaId);
		} catch (Throwable $e) {
			return new JSONResponse(data: ['error' => 'Schema not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end schemaNotFound()

	/**
	 * A 404 answer when the register does not exist.
	 *
	 * @param int $registerId The register id.
	 *
	 * @return JSONResponse|null The 404, or null when the register exists.
	 */
	private function registerNotFound(int $registerId): ?JSONResponse {
		try {
			$this->registers->find($registerId);
		} catch (Throwable $e) {
			return new JSONResponse(data: ['error' => 'Register not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		return null;
	}//end registerNotFound()
}//end class
