<?php

/**
 * OpenRegister Bulk Operations Controller
 *
 * Controller for handling bulk operations on objects in the OpenRegister app.
 * Provides endpoints for bulk delete and save operations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/object-lifecycle/spec.md
 */

namespace OCA\OpenRegister\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\BulkControllerServices;
use OCA\OpenRegister\Controller\Support\BulkRowWrites;
use OCA\OpenRegister\Controller\Support\BulkSchemaGate;
use OCA\OpenRegister\Controller\Support\BulkTableDeletes;
use OCA\OpenRegister\Controller\Support\BulkSaveResponses;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Resilience\Sheddable;

/**
 * Bulk operations controller for OpenRegister
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class BulkController extends Controller {
	use HandlesExceptionsTrait;
	
	/**
	 * Logger, read by HandlesExceptionsTrait to log the detail of a failure.
	 *
	 * @var LoggerInterface|null
	 */
	protected readonly ?LoggerInterface $logger;

	/**
	 * The most rows one atomic batch may carry. One transaction holds its locks
	 * until the last row is written, so an unbounded batch would hold them for
	 * as long as the client cares to send rows.
	 */
	public const ATOMIC_BATCH_LIMIT = BulkSaveResponses::ATOMIC_BATCH_LIMIT;


	/**
	 * Who may run which bulk operation
	 *
	 * @var BulkSchemaGate
	 */
	private readonly BulkSchemaGate $gate;

	/**
	 * Saves a batch of objects and deletes objects by uuid
	 *
	 * @var BulkRowWrites
	 */
	private readonly BulkRowWrites $rowWrites;

	/**
	 * Deletes and validates every object of a schema or register
	 *
	 * @var BulkTableDeletes
	 */
	private readonly BulkTableDeletes $tableDeletes;

	/**
	 * Constructor for BulkController
	 *
	 * @param IRequest               $request  The request object
	 * @param BulkControllerServices $services The bulk store, the platform services and the logger
	 */
	public function __construct(
		IRequest $request,
		BulkControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->gate         = new BulkSchemaGate(services: $services);
		$this->rowWrites    = new BulkRowWrites(services: $services, gate: $this->gate);
		$this->tableDeletes = new BulkTableDeletes(services: $services, gate: $this->gate);
		$this->logger        = $services->logger;
	}//end __construct()








	/**
	 * Perform bulk delete operations on objects
	 *
	 * @param string $register The register identifier
	 * @param string $schema The schema identifier
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with bulk delete result
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[Sheddable]
	public function delete(string $register, string $schema): JSONResponse {
		try {
			return $this->rowWrites->delete(target: new RegisterSchemaRef(register: $register, schema: $schema), data: $this->request->getParams());
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Bulk delete operation failed');
		}
	}//end delete()









	/**
	 * Perform bulk save operations on objects
	 *
	 * Request body:
	 *  - `objects`  (required) the rows to write.
	 *  - `stream`   (optional) row-at-a-time write path, for administrators only — see writeStreamedBatch().
	 *  - `partial`  (optional) opt into best-effort semantics: a batch with
	 *               rejected rows still answers 200 instead of 422. It does NOT
	 *               make `success` true — see bulkSaveResponse() for why.
	 *
	 * Response body always carries `saved_count`, `failed_count`,
	 * `requested_count` and `failures` (index / uuid / error / type per
	 * rejected object), so a shortfall names itself instead of hiding behind a
	 * count the caller has to think to compare.
	 *
	 * @param string $register The register identifier
	 * @param string $schema The schema identifier
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with bulk save operation results
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	#[Sheddable]
	public function save(string $register, string $schema): JSONResponse {
		try {
			return $this->rowWrites->save(target: new RegisterSchemaRef(register: $register, schema: $schema), data: $this->request->getParams());
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Bulk save operation failed');
		}
	}//end save()





	/**
	 * Delete all objects belonging to a specific schema
	 *
	 * Despite its name and its route (`/api/bulk/{register}/{schema}/delete-schema`),
	 * this endpoint does NOT delete the schema — it deletes the schema's OBJECTS. It
	 * is a near-duplicate of deleteSchemaObjects(), differing only in that it requires
	 * numeric ids instead of resolving slugs.
	 *
	 * @param string $register The register identifier
	 * @param string $schema The schema identifier
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with schema delete result
	 *
	 * @deprecated Use bulk#deleteSchemaObjects (`/api/bulk/{register}/{schema}/delete-objects`)
	 *             to delete a schema's objects, or `DELETE /api/schemas/{id}?deleteObjects=true`
	 *             to delete the schema AND its objects. Retained only for API back-compat;
	 *             the misleading name is documented rather than changed.
	 *
	 * @spec openspec/changes/schema-delete-cascade/specs/runtime-schema-api/spec.md
	 */
	#[Sheddable]
	public function deleteSchema(string $register, string $schema): JSONResponse {
		$refusal = $this->gate->wholeTableDeleteRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->tableDeletes->deleteSchema(
				target: new RegisterSchemaRef(register: $register, schema: $schema),
				hardDelete: $this->hardDeleteRequested()
			);
		} catch (Exception $e) {
			return $this->tableDeleteFailure(exception: $e, prefix: 'Schema objects deletion failed: ');
		}
	}//end deleteSchema()





	/**
	 * Whether the request asks for a hard delete.
	 *
	 * A JSON body delivers a real bool, but a form/query request delivers the
	 * string "true" — which would be a TypeError against the bool-typed service
	 * parameter, so normalize here.
	 *
	 * @return bool
	 */
	private function hardDeleteRequested(): bool {
		$data = $this->request->getParams();

		return filter_var(($data['hardDelete'] ?? false), FILTER_VALIDATE_BOOLEAN);
	}//end hardDeleteRequested()

	/**
	 * Map a failed table delete to its answer.
	 *
	 * A frozen row is a 409, a locked row a 423 and a schema holding legally
	 * retained records a 403 — deliberate refusals, not left to the generic 500.
	 *
	 * @param Exception $exception The failure.
	 * @param string    $prefix    The log context of any other failure, which answers through handleApiException().
	 *
	 * @return JSONResponse The answer.
	 */
	private function tableDeleteFailure(Exception $exception, string $prefix): JSONResponse {
		$refusal = $this->tableDeletes->refusal(exception: $exception);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->handleApiException(e: $exception, context: rtrim(string: $prefix, characters: ': '));
	}//end tableDeleteFailure()

	/**
	 * Delete all objects belonging to a specific register and schema combination.
	 *
	 * This endpoint provides a convenient way to delete all objects for a given
	 * register/schema combination from the frontend action menu. It uses optimized
	 * SQL queries to delete objects efficiently from magic tables.
	 *
	 * @param string $register The register identifier (ID or slug).
	 * @param string $schema The schema identifier (ID or slug).
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with deletion result.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-object-data/tasks.md#task-15
	 */
	#[Sheddable]
	public function deleteSchemaObjects(string $register, string $schema): JSONResponse {
		$refusal = $this->gate->wholeTableDeleteRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$resolved = $this->rowWrites->resolve(target: new RegisterSchemaRef(register: $register, schema: $schema));
			if ($resolved instanceof JSONResponse) {
				return $resolved;
			}

			return $this->tableDeletes->deleteSchemaObjects(
				resolved: $resolved,
				hardDelete: $this->hardDeleteRequested()
			);
		} catch (Exception $e) {
			return $this->tableDeleteFailure(exception: $e, prefix: 'Objects deletion failed: ');
		}
	}//end deleteSchemaObjects()




	/**
	 * Delete all objects belonging to a specific register
	 *
	 * @param string $register The register identifier
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with register delete result
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md#requirement-schema-wide-object-deletion-is-refused-on-an-archival-schema
	 */
	#[Sheddable]
	public function deleteRegister(string $register): JSONResponse {
		$refusal = $this->gate->wholeTableDeleteRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->tableDeletes->deleteRegister(register: $register, hardDelete: $this->hardDeleteRequested());
		} catch (Exception $e) {
			return $this->tableDeleteFailure(exception: $e, prefix: 'Register objects deletion failed: ');
		}
	}//end deleteRegister()


	/**
	 * Run validation for all objects belonging to a specific schema.
	 *
	 * The run reads every object of the schema, across organisations, so it is
	 * for instance administrators only.
	 *
	 * @param string $schema The schema identifier
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with validation result, or 403 for a caller who is no administrator
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	#[Sheddable]
	public function runSchemaValidation(string $schema): JSONResponse {
		$refusal = $this->gate->adminOnly(error: 'Validating every object of a schema is for administrators.');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->tableDeletes->validateSchema(schema: $schema);
		} catch (Exception $e) {
			$errorMsg = 'Schema validation failed: ' . $e->getMessage();
			return new JSONResponse(
				data: ['error' => $errorMsg],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try
	}//end runSchemaValidation()

}//end class
