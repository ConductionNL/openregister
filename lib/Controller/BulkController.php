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

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Exception;
use OCA\OpenRegister\Controller\Support\BulkControllerServices;
use OCA\OpenRegister\Controller\Support\BulkSaveBatch;
use OCA\OpenRegister\Controller\Support\BulkSaveCounts;
use OCA\OpenRegister\Controller\Support\BulkSaveReport;
use OCA\OpenRegister\Controller\Support\BulkSaveSummary;
use OCA\OpenRegister\Controller\Support\BulkStore;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Dto\BulkRowCount;
use OCA\OpenRegister\Dto\BulkSaveOutcomeInterface;
use OCA\OpenRegister\Dto\BulkSaveOutcomes;
use OCA\OpenRegister\Dto\StreamedRowCount;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Controller\Trait\ResolvesRegisterAndSchemaTrait;
use OCA\OpenRegister\Exception\ArchivalImmutableException;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Exception\ObjectStateWriteException;
use OCA\OpenRegister\Exception\RegisterNotFoundException;
use OCA\OpenRegister\Exception\SchemaNotFoundException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\Object\BatchOperationStatus;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use OCA\OpenRegister\Service\Object\SaveObject\StreamingSave;
use OCA\OpenRegister\Service\Rbac\RbacCollaborators;
use OCA\OpenRegister\Service\Rbac\SchemaManageGateInterface;
use OCA\OpenRegister\Service\Schemas\RowSchemaRefsInRegister;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Service\Resilience\Sheddable;

/**
 * Bulk operations controller for OpenRegister
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 *
 * @spec openspec/specs/data-import-export/spec.md
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class BulkController extends Controller {
	use HandlesExceptionsTrait;
	use ResolvesRegisterAndSchemaTrait;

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
	public const ATOMIC_BATCH_LIMIT = 1000;

	/**
	 * The object service
	 *
	 * @var ObjectOperationsInterface
	 */
	private readonly ObjectOperationsInterface $objectService;

	/**
	 * The bulk store; its object service also offers the streaming save
	 *
	 * @var BulkStore
	 */
	private readonly BulkStore $store;

	/**
	 * Mapper for resolving registers (RBAC gates)
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Mapper for resolving schemas (RBAC gates)
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * User session for admin/manage checks
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Group manager for admin/manage checks
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * The connection an atomic batch runs its transaction on
	 *
	 * @var IDBConnection
	 */
	private readonly IDBConnection $db;

	/**
	 * Who may manage a schema. Built from the collaborators above when null.
	 *
	 * @var ?SchemaManageGateInterface
	 */
	private readonly ?SchemaManageGateInterface $schemaManageGate;

	/**
	 * Constructor for the BulkController
	 *
	 * @param IRequest $request The request object
	 * @param BulkControllerServices $services The bulk controller services.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		BulkControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->store = $services->store;
		$this->objectService = $services->store->objectService;
		$this->registerMapper = $services->store->registerMapper;
		$this->schemaMapper = $services->store->schemaMapper;
		$this->userSession = $services->platform->userSession;
		$this->groupManager = $services->platform->groupManager;
		$this->db = $services->platform->db;
		$this->schemaManageGate = $services->store->schemaManageGate;
		$this->logger = $services->logger;
	}//end __construct()

	/**
	 * Check if the current user has 'manage' permission on a schema.
	 *
	 * Default-SECURE mirror of `SchemasController::checkSchemaManagePermission()`:
	 * a schema with no `manage` authorization rule can only be managed by
	 * administrators. When manage rules are present, membership of one of the
	 * listed groups grants permission (admins always pass). Deliberately NOT
	 * `PermissionHandlerInterface::hasPermission()`, which is default-OPEN for object
	 * data RBAC and therefore unsuitable for gating schema-definition writes.
	 *
	 * @param Schema $schema The schema to check manage permission for.
	 *
	 * @return bool True if the current user may manage this schema.
	 *
	 */
	private function checkSchemaManagePermission(Schema $schema): bool {
		return $this->manageGate()->mayManage(schema: $schema);
	}//end checkSchemaManagePermission()

	/**
	 * The refusal of a single-schema bulk write the caller may not manage, or null.
	 *
	 * Mixed-schema (0) batches name their schema per row and are checked against
	 * {@see SchemaManageGateInterface::firstUnmanageableRowSchema()} once the rows are read.
	 *
	 * @param int $schemaId The resolved schema id, 0 for mixed-schema.
	 *
	 * @return JSONResponse|null 404 or 403, or null when the write may go ahead.
	 */
	private function refusedSchemaGate(int $schemaId): ?JSONResponse {
		if ($schemaId === 0) {
			return null;
		}

		try {
			$schema = $this->schemaMapper->find($schemaId);
		} catch (\Throwable $e) {
			return new JSONResponse(data: ['error' => 'Schema not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		if ($this->checkSchemaManagePermission(schema: $schema) === false) {
			return self::forbidden(error: 'User does not have permission to bulk-write objects on this schema');
		}

		return null;
	}//end refusedSchemaGate()

	/**
	 * The refusal of a mixed-schema batch naming a schema the caller may not manage, or a row naming none, or null.
	 *
	 * @param bool         $isMixedSchema Whether the batch names its schema per row.
	 * @param array<mixed> $objects       The rows.
	 *
	 * @return JSONResponse|null 400 for a row without @self.schema, 403, or null when every row
	 *                           names a schema that passes or the batch is single-schema.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-the-mixed-schema-bulk-route-checks-every-schema-its-rows-name
	 */
	private function refusedRowSchemas(bool $isMixedSchema, array $objects): ?JSONResponse {
		if ($isMixedSchema === false) {
			return null;
		}

		$unmanageable = $this->manageGate()->firstUnmanageableRowSchema(objects: $objects);
		if ($unmanageable === null) {
			return null;
		}

		if ($unmanageable === SchemaManageGateInterface::NO_SCHEMA) {
			return self::rowWithoutSchema();
		}

		return self::forbidden(error: 'User does not have permission to bulk-write objects on schema ' . $unmanageable);
	}//end refusedRowSchemas()

	/**
	 * The 400 refusal of a mixed-schema batch with a row that names no schema.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function rowWithoutSchema(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Every object of a mixed-schema bulk write must name its schema in @self.schema.'],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end rowWithoutSchema()

	/**
	 * The pass that pins a mixed-schema row's slug to the register's own schema.
	 *
	 * @return RowSchemaRefsInRegister The pass.
	 *
	 * @spec openspec/specs/schema-slug-resolution/spec.md
	 */
	private function rowSchemaRefs(): RowSchemaRefsInRegister {
		return new RowSchemaRefsInRegister(
			lookup: new SchemaRefInRegister(schemas: $this->schemaMapper, registers: $this->registerMapper)
		);
	}//end rowSchemaRefs()

	/**
	 * The schema manage gate, built from this controller's collaborators when none was injected.
	 *
	 * @return SchemaManageGateInterface The gate.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RbacCollaborators is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function manageGate(): SchemaManageGateInterface {
		return ($this->schemaManageGate ?? RbacCollaborators::schemaManageGate(
			userSession: $this->userSession,
			groupManager: $this->groupManager,
			schemaMapper: $this->schemaMapper
		));
	}//end manageGate()

	/**
	 * The refusal of a delete that empties whole tables, or null for an administrator.
	 *
	 * These deletes filter on register and schema only, so they reach the rows of every
	 * organisation in the table. A `manage` rule answers for the schema's definition, not
	 * for those rows.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller is an administrator.
	 */
	private function wholeTableDeleteRefusal(): ?JSONResponse {
		if ($this->manageGate()->callerIsAdministrator() === true) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'Deleting every object of a schema or register is for administrators.'],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end wholeTableDeleteRefusal()


	/**
	 * Resolve a register/schema path pair to numeric ids.
	 *
	 * This method used to hold its own copy of the resolution logic. That copy
	 * was identical to ObjectsController's until #2858 and #2860 fixed the
	 * other one — after which `GET /api/objects/19/9476` succeeded while
	 * `POST /api/bulk/19/9475/save` still answered
	 * `404 Register not found: '19'` for the same register. openregister#2820
	 * had survived its own fix, in the copy nobody edited.
	 *
	 * @param string $register Register slug, uuid or numeric id.
	 * @param string $schema   Schema slug, uuid or numeric id.
	 *
	 * @return array The resolved ids.
	 *
	 * @throws RegisterNotFoundException When the register does not resolve.
	 * @throws SchemaNotFoundException   When the schema does not resolve.
	 *
	 * @spec openspec/specs/register-scoped-slug-resolution/spec.md
	 */
	private function resolveRegisterSchemaIds(string $register, string $schema): array {
		$resolved = $this->resolveRegisterSchemaRef(
			ref: new RegisterSchemaRef(register: $register, schema: $schema),
			objectService: $this->objectService
		);

		// Re-anchor on the resolved NUMERIC ids, as this controller did before:
		// downstream bulk handlers read the service's current register/schema
		// rather than the returned array.
		$this->objectService->setRegister(register: (string)$resolved['register'])
			->setSchema(schema: (string)$resolved['schema']);

		return ['register' => $resolved['register'], 'schema' => $resolved['schema']];
	}//end resolveRegisterSchemaIds()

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
			// Resolve slugs to numeric IDs.
			$resolved = $this->resolveOrNotFound(register: $register, schema: $schema);
			if ($resolved instanceof JSONResponse) {
				return $resolved;
			}

			return $this->deleteResolved(resolved: $resolved);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Bulk delete operation failed');
		}//end try
	}//end delete()

	/**
	 * Resolve a register/schema path pair, answering 404 when either is unknown.
	 *
	 * @param string $register Register slug, uuid or numeric id.
	 * @param string $schema   Schema slug, uuid or numeric id.
	 *
	 * @return array|JSONResponse The resolved ids, or the 404 answer.
	 */
	private function resolveOrNotFound(string $register, string $schema): array|JSONResponse {
		try {
			return $this->resolveRegisterSchemaIds(register: $register, schema: $schema);
		} catch (RegisterNotFoundException|SchemaNotFoundException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage()], statusCode: Http::STATUS_NOT_FOUND);
		}
	}//end resolveOrNotFound()

	/**
	 * Validate the requested uuids and delete them in the resolved register and schema.
	 *
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return JSONResponse 400 on invalid input, otherwise the delete outcome.
	 */
	private function deleteResolved(array $resolved): JSONResponse {
		// Get request data.
		$data = $this->request->getParams();
		$uuids = $data['uuids'] ?? [];

		// Validate input.
		if (empty($uuids) === true || is_array($uuids) === false) {
			return self::arrayRequired(field: 'uuids');
		}

		// DEDUPLICATE BEFORE COUNTING. Naming the same object twice is one
		// deletion, and the service resolves each UUID once — so counting the
		// raw list as `requested_count` would leave `requested = deleted +
		// skipped` unsatisfiable for a caller that repeated an entry, which is
		// exactly the arithmetic this endpoint is supposed to make legible.
		$uuids = array_values(array_unique($uuids));

		// Set register and schema context using resolved IDs.
		$this->objectService->setRegister((string)$resolved['register']);
		$this->objectService->setSchema((string)$resolved['schema']);

		// Perform bulk delete operation with referential integrity enforcement per object.
		$result = $this->objectService->deleteObjects($uuids);

		return $this->bulkDeleteResponse(uuids: $uuids, result: $result);
	}//end deleteResolved()

	/**
	 * Build the bulk-delete answer, reporting any refused rows.
	 *
	 * @param array $uuids  The deduplicated uuids the caller asked to delete.
	 * @param array $result The service's delete outcome.
	 *
	 * @return JSONResponse The 200 answer.
	 */
	private function bulkDeleteResponse(array $uuids, array $result): JSONResponse {
		$deletedUuids = $result['deleted_uuids'];
		$skippedUuids = $result['skipped_uuids'];

		// `success` REPORTS THE SHORTFALL, as the bulk save path already does
		// (see bulkSaveResponse()). A row this endpoint refused is a row the caller
		// still believes it deleted, and a constant `true` said exactly that:
		// the live symptom of the filter bug was a 200 reading `success: true,
		// requested_count: 1, deleted_count: 0` over an untouched object.
		return new JSONResponse(
			data: [
				'success' => empty($skippedUuids),
				'message' => self::bulkDeleteMessage(skippedUuids: $skippedUuids, requestedCount: count($uuids)),
				'deleted_count' => count($deletedUuids),
				'deleted_uuids' => $deletedUuids,
				'requested_count' => count($uuids),
			] + self::bulkDeleteSkippedAndCascade(result: $result)
		);
	}//end bulkDeleteResponse()

	/**
	 * The second half of the bulk-delete answer: the refused rows, the cascade and the total.
	 *
	 * @param array $result The service's delete outcome.
	 *
	 * @return array<string, mixed> The skipped rows with their reasons, the cascade count and the total affected.
	 */
	private static function bulkDeleteSkippedAndCascade(array $result): array {
		$skippedUuids = $result['skipped_uuids'];
		$cascadeCount = $result['cascade_count'];

		return [
			'skipped_count' => count($skippedUuids),
			'skipped_uuids' => $skippedUuids,
			'skipped_reasons' => ($result['skipped_reasons'] ?? []),
			'cascade_count' => $cascadeCount,
			'total_affected' => count($result['deleted_uuids']) + $cascadeCount,
		];
	}//end bulkDeleteSkippedAndCascade()

	/**
	 * The bulk-delete message: success, or how many of the requested rows were refused.
	 *
	 * @param array $skippedUuids   The refused uuids.
	 * @param int   $requestedCount The rows the caller asked to delete.
	 *
	 * @return string
	 */
	private static function bulkDeleteMessage(array $skippedUuids, int $requestedCount): string {
		if (empty($skippedUuids) === true) {
			return 'Bulk delete operation completed successfully';
		}

		return sprintf(
			'Bulk delete completed with %d of %d objects refused; see skipped_reasons.',
			count($skippedUuids),
			$requestedCount
		);
	}//end bulkDeleteMessage()

	/**
	 * Write a batch in one transaction: every row, or none (REQ-ATOMIC-001).
	 *
	 * The save path refuses invalid rows one by one and keeps writing the rest,
	 * so the transaction is what makes it all or nothing: when any row is
	 * refused, or the save throws, every row it wrote is rolled back and the
	 * answer names the first refused row. The per-chunk transactions inside the
	 * save nest as savepoints under this one. The bulk path dispatches no object
	 * events (`events: false`), so nothing leaves the transaction before it
	 * commits; the audit rows it writes are rolled back with the objects.
	 * `stream` and `partial` do not apply: the streaming path commits per row,
	 * and a partial result is exactly what an atomic batch refuses.
	 *
	 * @param BulkSaveBatch $batch The rows, register and schema; never partial.
	 *
	 * @return JSONResponse 200 when every row wrote; 422 naming the first refused row; 413 over the limit.
	 *
	 * @spec openspec/specs/objects-crud/spec.md
	 */
	private function writeAtomicBatch(BulkSaveBatch $batch): JSONResponse {
		$requestedCount = count($batch->objects);
		$refusal = $this->atomicBatchLimitRefusal(requestedCount: $requestedCount);
		if ($refusal !== null) {
			return $refusal;
		}

		$this->db->beginTransaction();
		try {
			$response = $this->writeCheckedBatch(batch: $batch);
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		return $this->settleAtomicBatch(response: $response, requestedCount: $requestedCount);
	}//end writeAtomicBatch()

	/**
	 * Refuse an atomic batch over ATOMIC_BATCH_LIMIT rows.
	 *
	 * @param int $requestedCount The rows the caller sent.
	 *
	 * @return JSONResponse|null The 413 answer, or null when the batch fits.
	 */
	private function atomicBatchLimitRefusal(int $requestedCount): ?JSONResponse {
		if ($requestedCount <= self::ATOMIC_BATCH_LIMIT) {
			return null;
		}

		return new JSONResponse(
			data: [
				'error' => self::atomicLimitError(requestedCount: $requestedCount),
				'limit' => self::ATOMIC_BATCH_LIMIT,
				'requested_count' => $requestedCount,
			],
			statusCode: Http::STATUS_REQUEST_ENTITY_TOO_LARGE
		);
	}//end atomicBatchLimitRefusal()

	/**
	 * The error text of an atomic batch over ATOMIC_BATCH_LIMIT rows.
	 *
	 * @param int $requestedCount The rows the caller sent.
	 *
	 * @return string The error naming the limit and the batch size.
	 */
	private static function atomicLimitError(int $requestedCount): string {
		return sprintf(
			'An atomic batch may carry at most %d rows; this one has %d. Split it, or send it without atomic.',
			self::ATOMIC_BATCH_LIMIT,
			$requestedCount
		);
	}//end atomicLimitError()

	/**
	 * Commit the atomic batch when every row wrote, otherwise roll it back.
	 *
	 * @param JSONResponse $response       The batch outcome written inside the transaction.
	 * @param int          $requestedCount The rows the caller sent.
	 *
	 * @return JSONResponse 200 when committed; 422 naming the first refused row.
	 */
	private function settleAtomicBatch(JSONResponse $response, int $requestedCount): JSONResponse {
		$data = $response->getData();
		if (is_array($data) === false) {
			$data = [];
		}

		if (($data['success'] ?? false) === true) {
			$this->db->commit();
			$data['atomic'] = true;
			return new JSONResponse(data: $data, statusCode: Http::STATUS_OK);
		}

		$this->db->rollBack();

		return $this->atomicRollbackResponse(data: $data, requestedCount: $requestedCount);
	}//end settleAtomicBatch()

	/**
	 * The 422 answer of a rolled-back atomic batch.
	 *
	 * @param array $data           The batch outcome that was rolled back.
	 * @param int   $requestedCount The rows the caller sent.
	 *
	 * @return JSONResponse The 422 answer.
	 */
	private function atomicRollbackResponse(array $data, int $requestedCount): JSONResponse {
		return new JSONResponse(
			data: self::rollbackData(data: $data, requestedCount: $requestedCount),
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end atomicRollbackResponse()

	/**
	 * The body of a rolled-back atomic batch: nothing saved, the failures, the first one named.
	 *
	 * @param array $data           The batch outcome that was rolled back.
	 * @param int   $requestedCount The rows the caller sent.
	 *
	 * @return array<string, mixed> The body.
	 */
	private static function rollbackData(array $data, int $requestedCount): array {
		$failures = ($data['failures'] ?? []);

		return [
			'success' => false,
			'atomic' => true,
			'message' => self::rollbackMessage(first: ($failures[0] ?? [])),
			'saved_count' => 0,
			'failed_count' => (int)($data['failed_count'] ?? count($failures)),
			'requested_count' => $requestedCount,
			'failures' => $failures,
			'partial' => false,
		];
	}//end rollbackData()

	/**
	 * The message of a rolled-back atomic batch, naming the first refused row and why.
	 *
	 * @param array $first The first failure, or an empty array.
	 *
	 * @return string
	 */
	private static function rollbackMessage(array $first): string {
		$reason = (string)($first['error'] ?? 'no reason recorded');
		$where = 'a row';
		if (isset($first['index']) === true) {
			$where = 'row '.(int)$first['index'];
		}

		return sprintf('Atomic batch rolled back: %s was refused (%s). No row was written.', $where, $reason);
	}//end rollbackMessage()

	/**
	 * Write a batch row at a time, for administrators only.
	 *
	 * Streaming puts each row through saveObject(), which engages the
	 * reference-validation cache — repeated targets resolve from memory — and
	 * consumes the payload lazily. It also isolates failures per row rather than
	 * failing the whole call, which is why its `success` reflects the failed
	 * count instead of being a constant: a caller reading only the HTTP status
	 * would otherwise take a partial import for a complete one.
	 *
	 * @param BulkSaveBatch $batch The rows, register, schema and partial flag.
	 *
	 * @return JSONResponse The batch outcome, or 403 for a caller who is no administrator.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function writeStreamedBatch(BulkSaveBatch $batch): JSONResponse {
		// Each streamed row goes straight to the save handler, past the per-row
		// create, update, draft and organisation checks of the default path.
		if ($this->manageGate()->callerIsAdministrator() === false) {
			return self::forbidden(error: 'Streaming bulk saves are for administrators. Send the batch without "stream".');
		}

		$status  = $this->streamRows(batch: $batch);
		$summary = self::streamedSummary(status: $status, requestedCount: count($batch->objects));

		return $this->bulkSaveResponse(
			report: new BulkSaveReport(
				summary: $summary,
				outcome: $this->saveOutcome(result: $status, summary: $summary),
				partial: $batch->partial
			)
		);
	}//end writeStreamedBatch()

	/**
	 * Hand a streamed batch's rows straight to the save handler.
	 *
	 * @param BulkSaveBatch $batch The rows, register and schema.
	 *
	 * @return BatchOperationStatus The streaming save's status.
	 */
	private function streamRows(BulkSaveBatch $batch): BatchOperationStatus {
		return $this->store->objectService->saveObjectsStreaming(
			save: new StreamingSave(register: $batch->register, schema: $batch->schema, rows: $batch->objects)
		);
	}//end streamRows()

	/**
	 * Write a batch through the checked default path.
	 *
	 * The default uses MagicMapper's ultraFastBulkSave: fastest writes, but it
	 * never consults the reference-validation cache, so rows that reference each
	 * other cost N×M database round-trips resolving them.
	 *
	 * @param BulkSaveBatch $batch The rows, register, schema and partial flag.
	 *
	 * @return JSONResponse The batch outcome.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function writeCheckedBatch(BulkSaveBatch $batch): JSONResponse {
		$savedObjects = $this->saveChecked(batch: $batch);
		$summary = self::checkedSummary(savedObjects: $savedObjects, requestedCount: count($batch->objects));

		return $this->bulkSaveResponse(
			report: new BulkSaveReport(
				summary: $summary,
				outcome: $this->saveOutcome(result: $savedObjects, summary: $summary),
				partial: $batch->partial
			)
		);
	}//end writeCheckedBatch()

	/**
	 * Save a batch's rows through the bulk save, validated, with RBAC and multitenancy, without events.
	 *
	 * @param BulkSaveBatch $batch The rows, register and schema.
	 *
	 * @return array The bulk save result.
	 */
	private function saveChecked(BulkSaveBatch $batch): array {
		return $this->objectService->saveObjects(
			objects: $batch->objects,
			options: new BulkSaveOptions(
				defaults: new BulkBatchDefaults(register: $batch->register, schema: $batch->schema),
				validation: true,
				events: false
			),
			_rbac: true,
			_multitenancy: true
		);
	}//end saveChecked()

	/**
	 * The summary of a streamed batch: rows created or updated are saved, unchanged ones accounted for.
	 *
	 * @param BatchOperationStatus $status         The streaming status.
	 * @param int                           $requestedCount The rows the caller sent.
	 *
	 * @return BulkSaveSummary
	 */
	private static function streamedSummary(BatchOperationStatus $status, int $requestedCount): BulkSaveSummary {
		$savedCount = ($status->getCreatedCount() + $status->getUpdatedCount());
		$accounted = ($savedCount + $status->getUnchangedCount());

		return new BulkSaveSummary(
			successMessage: 'Bulk save operation completed (streaming)',
			counts: new BulkSaveCounts(requested: $requestedCount, saved: $savedCount, accounted: $accounted),
			extra: ['saved_objects' => $status->toArray()]
		);
	}//end streamedSummary()

	/**
	 * The summary of a checked batch, from the statistics the bulk save reports.
	 *
	 * @param array $savedObjects   The bulk save result.
	 * @param int   $requestedCount The rows the caller sent.
	 *
	 * @return BulkSaveSummary
	 */
	private static function checkedSummary(array $savedObjects, int $requestedCount): BulkSaveSummary {
		$statistics = ($savedObjects['statistics'] ?? []);
		$savedCount = ((int)($statistics['saved'] ?? 0) + (int)($statistics['updated'] ?? 0));
		$accounted = ($savedCount + (int)($statistics['unchanged'] ?? 0));

		return new BulkSaveSummary(
			successMessage: 'Bulk save operation completed successfully',
			counts: new BulkSaveCounts(requested: $requestedCount, saved: $savedCount, accounted: $accounted),
			extra: ['saved_objects' => $savedObjects]
		);
	}//end checkedSummary()

	/**
	 * What a save path lost, and why.
	 *
	 * @param BatchOperationStatusInterface|array $result  The streaming status, or the bulk result.
	 * @param BulkSaveSummary                     $summary The rows submitted and accounted for.
	 *
	 * @return BulkSaveOutcomeInterface
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) BulkSaveOutcomes::from*() are named
	 *   constructors on a value object, not calls into a collaborator — there is
	 *   nothing here a test would want to substitute.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function saveOutcome(BatchOperationStatusInterface|array $result, BulkSaveSummary $summary): BulkSaveOutcomeInterface {
		$requestedCount = $summary->requestedCount;
		$accountedCount = $summary->accountedCount;
		if ($result instanceof BatchOperationStatusInterface) {
			return BulkSaveOutcomes::fromBatchStatus(
				status: $result,
				rows: new StreamedRowCount(requested: $requestedCount, accounted: $accountedCount)
			);
		}

		return BulkSaveOutcomes::fromBulkResult(
			bulkResult: $result,
			rows: new BulkRowCount(requested: $requestedCount, accounted: $accountedCount)
		);
	}//end saveOutcome()

	/**
	 * Answer one bulk save; see BulkSaveReport for why a shortfall never reads as a success.
	 *
	 * @param BulkSaveReport $report What the path wrote and lost, and whether partial was asked.
	 *
	 * @return JSONResponse The batch outcome.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	private function bulkSaveResponse(BulkSaveReport $report): JSONResponse {
		return new JSONResponse(data: $report->body(), statusCode: $report->status());
	}//end bulkSaveResponse()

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
			// Resolve slugs to numeric IDs.
			$resolved = $this->resolveOrNotFound(register: $register, schema: $schema);
			if ($resolved instanceof JSONResponse) {
				return $resolved;
			}

			return $this->saveResolved(resolved: $resolved);
		} catch (UniqueConstraintViolationException $e) {
			return self::uuidConflict(exception: $e);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Bulk save operation failed');
		}//end try
	}//end save()

	/**
	 * The 422 answer for a batch whose client-supplied UUID or unique field collided with a stored row.
	 *
	 * WF3 (wave-11): the collision happens at a non-upsert boundary (e.g. a
	 * unique-slug constraint, or a concurrent insert race). It surfaces as a
	 * human-readable 422 instead of leaking a raw DBAL trace.
	 *
	 * @param UniqueConstraintViolationException $exception The collision.
	 *
	 * @return JSONResponse
	 */
	private static function uuidConflict(UniqueConstraintViolationException $exception): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'One or more objects contain a UUID or unique field that conflicts with an existing record.',
				'error_code' => 'uuid_conflict',
				'detail' => $exception->getMessage(),
			],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end uuidConflict()

	/**
	 * Gate and validate a bulk save into the resolved register and schema, then write it.
	 *
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return JSONResponse The refusal, the 400 on invalid input, or the batch outcome.
	 */
	private function saveResolved(array $resolved): JSONResponse {
		// AUTHORIZATION (wave-11 WF1 / wave-3 C4 pattern): bulk-writing objects is a
		// potentially high-impact write that any authenticated user could otherwise use
		// to spray validation work or flood the audit trail.  Gate on manage-permission
		// for the target schema (default-SECURE: admin-only when no manage rule exists).
		// Mixed-schema (schema=0) bulk operations name their schema per row, so the
		// same gate runs for every schema the rows name (firstUnmanageableRowSchema).
		$refused = $this->refusedSchemaGate(schemaId: (int)$resolved['schema']);
		if ($refused !== null) {
			return $refused;
		}

		$data = $this->scopedBatchData(resolved: $resolved);
		if ($data instanceof JSONResponse) {
			return $data;
		}

		return $this->writeRequestedBatch(data: $data, resolved: $resolved);
	}//end saveResolved()

	/**
	 * The request's bulk-save body with its rows scoped to the resolved register and schema.
	 *
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return array|JSONResponse The body, 400 without an `objects` array, or the refusal of a row's schema.
	 */
	private function scopedBatchData(array $resolved): array|JSONResponse {
		$data = $this->request->getParams();
		$objects = $data['objects'] ?? [];
		if (empty($objects) === true || is_array($objects) === false) {
			return self::arrayRequired(field: 'objects');
		}

		$data['objects'] = $this->scopedRows(objects: $objects, resolved: $resolved);
		$refused = $this->refusedRowSchemas(isMixedSchema: ($resolved['schema'] === 0), objects: $data['objects']);
		if ($refused !== null) {
			return $refused;
		}

		return $data;
	}//end scopedBatchData()

	/**
	 * The rows of a batch, a mixed-schema row's slug pinned to the register's own schema.
	 *
	 * Pinned once, so the rights check and the save read the same schema. A
	 * single-schema batch is returned as it is.
	 *
	 * @param array $objects  The rows.
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return array The rows.
	 */
	private function scopedRows(array $objects, array $resolved): array {
		if ($resolved['schema'] !== 0) {
			return $objects;
		}

		return $this->rowSchemaRefs()->scope(objects: $objects, register: $resolved['register']);
	}//end scopedRows()

	/**
	 * The 400 answer for a request without the array it needs.
	 *
	 * @param string $field The missing array's name.
	 *
	 * @return JSONResponse
	 */
	private static function arrayRequired(string $field): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Invalid input. "' . $field . '" array is required.'],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end arrayRequired()

	/**
	 * A 403 answer.
	 *
	 * @param string $error Why the caller is refused.
	 *
	 * @return JSONResponse
	 */
	private static function forbidden(string $error): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: Http::STATUS_FORBIDDEN);
	}//end forbidden()

	/**
	 * Whether the request data switches a flag on; a form or query request delivers the string "true".
	 *
	 * @param array  $data The request parameters.
	 * @param string $flag The flag's name.
	 *
	 * @return bool
	 */
	private static function flagOn(array $data, string $flag): bool {
		return filter_var(($data[$flag] ?? false), FILTER_VALIDATE_BOOLEAN) === true;
	}//end flagOn()

	/**
	 * Write an accepted batch through the path the request asked for.
	 *
	 * @param array $data     The request parameters: the validated `objects`, and atomic, stream, partial.
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return JSONResponse The batch outcome.
	 */
	private function writeRequestedBatch(array $data, array $resolved): JSONResponse {
		// `atomic` wins over `stream` and `partial`: see writeAtomicBatch().
		$batch = self::requestedBatch(data: $data, resolved: $resolved);
		if (self::flagOn(data: $data, flag: 'atomic') === true) {
			return $this->writeAtomicBatch(batch: $batch);
		}

		// `stream` is opt-in and defaults to the existing behaviour, because
		// neither path is universally better and the caller is the one who knows
		// the payload. Defaulting streaming on would silently slow down flat
		// payloads, and choosing automatically would need a threshold nobody has
		// measured. Both paths report a shortfall the same way — see
		// bulkSaveResponse() for what `partial` does and does not change.
		if (self::flagOn(data: $data, flag: 'stream') === true) {
			return $this->writeStreamedBatch(batch: $batch);
		}

		return $this->writeCheckedBatch(batch: $batch);
	}//end writeRequestedBatch()

	/**
	 * The batch a request asks to write; an atomic batch is never partial.
	 *
	 * @param array $data     The request parameters: the validated `objects`, and atomic, partial.
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return BulkSaveBatch The batch.
	 */
	private static function requestedBatch(array $data, array $resolved): BulkSaveBatch {
		// Determine schema to use (null for mixed-schema, resolved for single-schema).
		$schemaToUse = $resolved['schema'];
		if ($resolved['schema'] === 0) {
			$schemaToUse = null;
		}

		return new BulkSaveBatch(
			objects: $data['objects'],
			register: $resolved['register'],
			schema: $schemaToUse,
			partial: (self::flagOn(data: $data, flag: 'atomic') === false && self::flagOn(data: $data, flag: 'partial') === true)
		);
	}//end requestedBatch()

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
		$refusal = $this->wholeTableDeleteRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->deleteSchemaById(register: $register, schema: $schema);
		} catch (Exception $e) {
			return $this->tableDeleteFailure(exception: $e, prefix: 'Schema objects deletion failed: ');
		}
	}//end deleteSchema()

	/**
	 * Delete a schema's objects named by numeric register and schema ids.
	 *
	 * @param string $register The register id.
	 * @param string $schema   The schema id.
	 *
	 * @return JSONResponse 400 on a non-numeric id, 404 on an unknown schema, otherwise the outcome.
	 */
	private function deleteSchemaById(string $register, string $schema): JSONResponse {
		$refused = $this->schemaIdRefusal(schema: $schema);
		if ($refused !== null) {
			return $refused;
		}

		$hardDelete = $this->hardDeleteRequested();

		// Set register and schema context.
		$this->objectService->setRegister($register);
		$this->objectService->setSchema($schema);

		// Perform schema deletion operation.
		$result = $this->objectService->deleteObjectsOfTable(
			table: new RegisterSchemaRef(register: (int)$register, schema: (int)$schema),
			hardDelete: $hardDelete
		);

		return self::schemaDeleteResponse(result: $result, hardDelete: $hardDelete);
	}//end deleteSchemaById()

	/**
	 * Refuse a schema id that is not numeric or names no schema.
	 *
	 * @param string $schema The schema id.
	 *
	 * @return JSONResponse|null 400 on a non-numeric id, 404 on an unknown schema, or null.
	 */
	private function schemaIdRefusal(string $schema): ?JSONResponse {
		if (is_numeric($schema) === false) {
			return self::invalidId(what: 'schema');
		}

		return $this->schemaNotFound(schemaId: (int)$schema);
	}//end schemaIdRefusal()

	/**
	 * The 200 answer of a schema-wide delete.
	 *
	 * @param array $result     The service's delete outcome.
	 * @param bool  $hardDelete Whether the objects were hard-deleted.
	 *
	 * @return JSONResponse
	 */
	private static function schemaDeleteResponse(array $result, bool $hardDelete): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Schema objects deletion completed successfully',
				'deleted_count' => $result['deleted_count'],
				'deleted_uuids' => $result['deleted_uuids'],
				'schema_id' => $result['schema_id'],
				'hard_delete' => $hardDelete,
			]
		);
	}//end schemaDeleteResponse()

	/**
	 * Answer 404 when the schema does not load.
	 *
	 * @param mixed $schemaId The schema id.
	 *
	 * @return JSONResponse|null The 404 answer, or null when the schema exists.
	 */
	private function schemaNotFound(mixed $schemaId): ?JSONResponse {
		try {
			$this->schemaMapper->find($schemaId);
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
			$this->registerMapper->find($registerId);
		} catch (\Throwable $e) {
			return new JSONResponse(
				data: ['error' => 'Register not found'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return null;
	}//end registerNotFound()

	/**
	 * The 400 for an id that is not numeric.
	 *
	 * @param string $what What the id names: `schema` or `register`.
	 *
	 * @return JSONResponse
	 */
	private static function invalidId(string $what): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Invalid ' . $what . ' ID. Must be numeric.'],
			statusCode: Http::STATUS_BAD_REQUEST
		);
	}//end invalidId()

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
		if ($exception instanceof ObjectStateWriteException) {
			return new JSONResponse(data: $exception->toResponseBody(), statusCode: ObjectStateWriteException::HTTP_STATUS);
		}

		if ($exception instanceof LockedException) {
			return new JSONResponse(data: ['error' => $exception->getMessage()], statusCode: LockedException::HTTP_STATUS);
		}

		if ($exception instanceof ArchivalImmutableException) {
			return new JSONResponse(data: $exception->toResponseBody(), statusCode: Http::STATUS_FORBIDDEN);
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
		$refusal = $this->wholeTableDeleteRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			// Resolve register and schema slugs/IDs to numeric IDs.
			$resolved = $this->resolveOrNotFound(register: $register, schema: $schema);
			if ($resolved instanceof JSONResponse) {
				return $resolved;
			}

			return $this->deleteResolvedSchemaObjects(resolved: $resolved);
		} catch (Exception $e) {
			return $this->tableDeleteFailure(exception: $e, prefix: 'Objects deletion failed: ');
		}
	}//end deleteSchemaObjects()

	/**
	 * Delete every object of the resolved register and schema.
	 *
	 * @param array $resolved The resolved register and schema ids.
	 *
	 * @return JSONResponse 404 on an unknown schema, otherwise the outcome.
	 */
	private function deleteResolvedSchemaObjects(array $resolved): JSONResponse {
		$missing = $this->schemaNotFound(schemaId: $resolved['schema']);
		if ($missing !== null) {
			return $missing;
		}

		$hardDelete = $this->hardDeleteRequested();
		$result     = $this->deleteResolvedTable(resolved: $resolved, hardDelete: $hardDelete);

		return self::schemaObjectsDeleteResponse(
			result: array_merge($result, ['register_id' => $resolved['register']]),
			hardDelete: $hardDelete
		);
	}//end deleteResolvedSchemaObjects()

	/**
	 * Delete every object of the resolved register and schema table.
	 *
	 * @param array $resolved   The resolved register and schema ids.
	 * @param bool  $hardDelete Whether to delete permanently rather than soft-delete.
	 *
	 * @return array The service's delete outcome.
	 */
	private function deleteResolvedTable(array $resolved, bool $hardDelete): array {
		// Set register and schema context using resolved IDs.
		$this->objectService->setRegister((string)$resolved['register']);
		$this->objectService->setSchema((string)$resolved['schema']);

		// Perform optimized deletion operation for this register/schema combination.
		return $this->objectService->deleteObjectsOfTable(
			table: new RegisterSchemaRef(register: $resolved['register'], schema: $resolved['schema']),
			hardDelete: $hardDelete
		);
	}//end deleteResolvedTable()

	/**
	 * The 200 answer of a delete of every object of one register and schema.
	 *
	 * @param array $result     The service's delete outcome, with the resolved `register_id`.
	 * @param bool  $hardDelete Whether the objects were hard-deleted.
	 *
	 * @return JSONResponse
	 */
	private static function schemaObjectsDeleteResponse(array $result, bool $hardDelete): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Objects deletion completed successfully',
				'deleted_count' => $result['deleted_count'],
				'deleted_uuids' => $result['deleted_uuids'],
				'register_id' => $result['register_id'],
				'schema_id' => $result['schema_id'],
				'hard_delete' => $hardDelete,
			]
		);
	}//end schemaObjectsDeleteResponse()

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
		$refusal = $this->wholeTableDeleteRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->deleteRegisterById(register: $register);
		} catch (Exception $e) {
			return $this->tableDeleteFailure(exception: $e, prefix: 'Register objects deletion failed: ');
		}
	}//end deleteRegister()

	/**
	 * Delete every object of a register named by numeric id.
	 *
	 * @param string $register The register id.
	 *
	 * @return JSONResponse 400 on a non-numeric id, 404 on an unknown register, otherwise the outcome.
	 */
	private function deleteRegisterById(string $register): JSONResponse {
		if (is_numeric($register) === false) {
			return self::invalidId(what: 'register');
		}

		$missing = $this->registerNotFound(registerId: (int)$register);
		if ($missing !== null) {
			return $missing;
		}

		// Same normalisation as deleteSchemaObjects(): a form or query request
		// delivers the string "true".
		$hardDelete = $this->hardDeleteRequested();

		// Set register context.
		$this->objectService->setRegister($register);

		// Perform register deletion operation.
		$result = $this->objectService->deleteObjectsByRegister(registerId: (int)$register, hardDelete: $hardDelete);

		return self::registerDeleteResponse(result: $result, hardDelete: $hardDelete);
	}//end deleteRegisterById()

	/**
	 * The 200 answer of a register-wide delete.
	 *
	 * @param array $result     The service's delete outcome.
	 * @param bool  $hardDelete Whether the objects were hard-deleted.
	 *
	 * @return JSONResponse
	 */
	private static function registerDeleteResponse(array $result, bool $hardDelete): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Register objects deletion completed successfully',
				'deleted_count' => $result['deleted_count'],
				'deleted_uuids' => $result['deleted_uuids'],
				'register_id' => $result['register_id'],
				'hard_delete' => $hardDelete,
			]
		);
	}//end registerDeleteResponse()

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
		if ($this->manageGate()->callerIsAdministrator() === false) {
			return self::forbidden(error: 'Validating every object of a schema is for administrators.');
		}

		try {
			return $this->validateSchemaObjects(schema: $schema);
		} catch (Exception $e) {
			$errorMsg = 'Schema validation failed: ' . $e->getMessage();
			return new JSONResponse(
				data: ['error' => $errorMsg],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try
	}//end runSchemaValidation()

	/**
	 * Validate every object of a schema named by numeric id.
	 *
	 * @param string $schema The schema id.
	 *
	 * @return JSONResponse 400 on a non-numeric id, otherwise the service's result as it is.
	 */
	private function validateSchemaObjects(string $schema): JSONResponse {
		if (is_numeric($schema) === false) {
			return self::invalidId(what: 'schema');
		}

		return new JSONResponse(data: $this->objectService->validateObjectsBySchema((int)$schema));
	}//end validateSchemaObjects()
}//end class
