<?php

/**
 * Class DeletedController
 *
 * Controller for managing soft deleted objects in the OpenRegister app.
 * Provides functionality for listing, filtering, restoring, and permanently deleting objects.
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
 * @spec openspec/specs/deletion-audit-trail/spec.md
 * @spec openspec/specs/deletion-audit-trail/spec.md
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\DeletedDestructionSteps;
use OCA\OpenRegister\Controller\Support\DeletedPurge;
use OCA\OpenRegister\Controller\Support\DeletedRestoreSteps;
use OCA\OpenRegister\Controller\Support\DeletedListing;
use OCA\OpenRegister\Controller\Support\DeletedListParams;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Controller\Support\BatchLookup;
use OCA\OpenRegister\Controller\Support\BatchOutcome;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\SyncWatermark;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreRefusedException;
use OCA\OpenRegister\Service\Deletion\CascadeRestoreResult;
use OCA\OpenRegister\Service\Deletion\DeletionServiceBundle;
use OCA\OpenRegister\Service\Deletion\DeletionWindowInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Service\Deletion\DeletionWindowQuery;

/**
 * Class DeletedController
 *
 * Controller for managing soft deleted objects
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) One over, from the archival
 * gate: refusing a retained record needs the Schema it is declared on and the
 * ArchivalImmutableException that carries the wire contract. Both come from the
 * sanctioned delete path, which is the point — the alternative to that coupling
 * is a second, quietly different rule.
 */

class DeletedController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * The verb a bulk outcome message uses, by the key its done count is reported under.
	 *
	 * @var array<string, string>
	 */
	private const BATCH_VERBS = [
		'restored' => 'Restored',
		'deleted'  => 'Permanently deleted',
	];

	/**
	 * The controller's injected services.
	 *
	 * @var DeletedControllerServices
	 */
	private readonly DeletedControllerServices $services;

	/**
	 * Logger, read by HandlesExceptionsTrait to log the detail of a failure.
	 *
	 * @var LoggerInterface|null
	 */
	protected readonly ?LoggerInterface $logger;

	/**
	 * Constructor for the DeletedController
	 *
	 * @param IRequest $request The request object
	 * @param DeletedControllerServices $services The deleted controller services.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		DeletedControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;
		$this->logger   = $services->access->logger;
	}//end __construct()

	/**
	 * Get all soft deleted objects
	 *
	 * @return JSONResponse JSON response containing deleted objects
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @psalm-return JSONResponse<200|400|404|500,
	 *     array{error?: string, parameter?: string,
	 *     results?: list<array<string, mixed>>, total?: int,
	 *     page?: int, pages?: 1|float, limit?: int|null, offset?: int|null,
	 *     destroyedCoverageFrom?: string|null},
	 *     array{}>
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-list-responses-carry-a-server-side-sync-watermark-req-sync-004
	 * @spec openspec/specs/incremental-sync/spec.md#requirement-destroyed-objects-are-reported-as-tombstones-req-sync-003
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-the-trash-list-reads-its-page-and-its-total-in-one-walk
	 */
	public function index(): JSONResponse {
		// REQ-SYNC-004: taken before the query, so a write during the read is in the next run.
		$watermark = new SyncWatermark();
		$params    = (new DeletedListParams(request: $this->request))->extractRequestParameters();

		// Read-scoped for a non-admin, as the object list is (openregister#4078).
		$scoped = ($this->services->access->authorizer->isCurrentUserAdmin() === false);

		$filter = (new DeletedListing(services: $this->services, request: $this->request))->listFilter(scoped: $scoped);
		if ($filter instanceof JSONResponse) {
			return $filter;
		}

		try {
			$listing = new DeletedListing(services: $this->services, request: $this->request);
			$data    = $listing->listing(params: $params, filter: $filter, scoped: $scoped);

			return $watermark->stamp(response: new JSONResponse(data: $data));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to retrieve deleted objects');
		}
	}//end index()

	/**
	 * Restore a deleted object
	 *
	 * @param string $id The ID or UUID of the object to restore
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with restore result
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restore(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return new JSONResponse(
				data: ['error' => 'Not authenticated'],
				statusCode: 401
			);
		}

		try {
			return $this->restoreFound(object: $this->services->store->objectEntityMapper->find($id, null, null, true));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to restore object');
		}//end try
	}//end restore()

	/**
	 * Restore one soft-deleted object, the caller's update right in front, and record it.
	 *
	 * @param ObjectEntity $object The full stored row.
	 *
	 * @return JSONResponse The outcome: 200, or 400 when not deleted, 403 without the right
	 *                      (on the object or on one of its cascade), 409 over the cascade cap.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function restoreFound(ObjectEntity $object): JSONResponse {
		$refusal = $this->restoreRefusal(object: $object);
		if ($refusal !== null) {
			return $refusal;
		}

		$window = $this->windowOfObject(object: $object);

		$result = $this->restoreSteps()->runRestore(object: $object);
		if ($result instanceof JSONResponse) {
			return $result;
		}

		// A restore is one act, and it is recorded with its actor. Without
		// this the trail shows an object deleted and then, without
		// explanation, present again.
		$this->restoreSteps()->recordRestore(object: $object, window: $window, extra: $this->restoreSteps()->restoreCounts(result: $result));
		$this->restoreSteps()->recordDependantRestores(object: $object, result: $result);

		return new JSONResponse(data: self::restoredData(window: $window, result: $result));
	}//end restoreFound()

	/**
	 * The recovery window of a stored row, under its own schema.
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return DeletionWindowInterface|null The window, or null when none applies.
	 */
	private function windowOfObject(ObjectEntity $object): ?DeletionWindowInterface {
		return $this->services->store->deletion->window->windowOf(
			query: new DeletionWindowQuery(object: $object, schema: $this->services->access->authorizer->resolveSchema(object: $object))
		);
	}//end windowOfObject()

	/**
	 * Why this object may not be restored by the caller, or null when it may:
	 * 400 when it is not deleted, 403 without the update right (restoring is a write).
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return JSONResponse|null The refusal, or null.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function restoreRefusal(ObjectEntity $object): ?JSONResponse {
		if ($object->isSoftDeleted() === false) {
			return new JSONResponse(data: ['error' => 'Object is not deleted'], statusCode: 400);
		}

		if ($this->services->access->authorizer->userMayActOnDeletedObject(object: $object, action: 'update') === false) {
			return new JSONResponse(data: ['error' => 'User does not have permission to restore this object'], statusCode: 403);
		}

		return null;
	}//end restoreRefusal()

	/**
	 * The body of a successful restore: the window it was restored within and the cascade outcome.
	 *
	 * @param DeletionWindowInterface|null $window The deletion window, when known.
	 * @param CascadeRestoreResult|null    $result The cascade outcome, null when restored alone.
	 *
	 * @return array<string, mixed> The body.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private static function restoredData(?DeletionWindowInterface $window, ?CascadeRestoreResult $result): array {
		$data = [
			'success' => true,
			'message' => 'Object restored successfully',
		];
		if ($window !== null) {
			$data['restoredWithin'] = $window->toArray();
		}

		if ($result !== null) {
			$data += $result->toArray();
		}

		return $data;
	}//end restoredData()

	/**
	 * Preview what restoring a deleted object with its cascade would bring back.
	 *
	 * Writes nothing. Lists the dependants that would be restored, the
	 * references that would be put back, and those that would not, each with
	 * its reason. Objects the caller may not restore are counted per schema,
	 * never named.
	 *
	 * @param string $id The ID or UUID of the deleted object.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The plan: 200, or 400 when not deleted, 403 without the right, 404, 409 over the cap.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restorePreview(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		try {
			$object = $this->services->store->objectEntityMapper->find(identifier: $id, register: null, schema: null, includeDeleted: true);

			return $this->previewFound(object: $object);
		} catch (CascadeRestoreRefusedException $refusal) {
			return new JSONResponse(data: ['error' => $refusal->getMessage()] + $refusal->details, statusCode: $refusal->status);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		} catch (\Exception $e) {
			return self::previewFailed(e: $e);
		}//end try
	}//end restorePreview()

	/**
	 * The 500 answer of a restore preview that failed unexpectedly.
	 *
	 * @param \Exception $e The failure.
	 *
	 * @return JSONResponse The error naming the failure.
	 */
	private static function previewFailed(\Exception $e): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Failed to preview the restore: ' . $e->getMessage()],
			statusCode: 500
		);
	}//end previewFailed()

	/**
	 * The restore preview of one stored row, or why the caller may not restore it.
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return JSONResponse The plan, `cascadeKnown: false` without the cascade service, or the refusal.
	 *
	 * @throws CascadeRestoreRefusedException Over the cascade cap.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function previewFound(ObjectEntity $object): JSONResponse {
		$refusal = $this->restoreRefusal(object: $object);
		if ($refusal !== null) {
			return $refusal;
		}

		$cascadeRestore = $this->services->store->deletion->cascadeRestore;
		if ($cascadeRestore === null) {
			return new JSONResponse(data: ['root' => (string)$object->getUuid(), 'cascadeKnown' => false]);
		}

		return new JSONResponse(data: $cascadeRestore->preview(root: $object)->toArray());
	}//end previewFound()

	/**
	 * Restore multiple deleted objects
	 *
	 * Each soft-deleted object is gated through PermissionHandlerInterface with the
	 * `update` action against the object's resolved schema. Admins bypass.
	 * Objects whose schema cannot be resolved or for which the caller lacks
	 * `update` permission are skipped (counted as `failed`) so a partial
	 * cross-tenant bulk restore cannot succeed silently. This closes the
	 * wave-3 C4 finding (no RBAC on `restoreMultiple`).
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with multiple restore result
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function restoreMultiple(): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		$ids = $this->request->getParam('ids', []);
		if (empty($ids) === true) {
			return $this->noObjectIdsProvided();
		}

		try {
			return $this->restoreFoundBatch(ids: $ids);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to restore objects');
		}
	}//end restoreMultiple()

	/**
	 * Restore every soft-deleted object among the requested uuids and report the counts.
	 *
	 * Resolve across ALL magic tables, including deleted rows. findAll()
	 * without register/schema context returns [] (it cannot know which
	 * magic table to query), so a UUID-keyed cross-table lookup is
	 * required to actually find the soft-deleted objects.
	 *
	 * @param array $ids The requested uuids.
	 *
	 * @return JSONResponse The restored, failed and not-found counts.
	 */
	private function restoreFoundBatch(array $ids): JSONResponse {
		$objects = $this->services->store->objectEntityMapper->findMultipleAcrossAllMagicTables(
			uuids: $ids,
			includeDeleted: true
		);

		$outcome = (new BatchLookup(ids: $ids, objects: $objects))->outcome(done: $this->restoreEach(objects: $objects));

		return $this->batchResponse(outcome: $outcome, doneKey: 'restored');
	}//end restoreFoundBatch()

	/**
	 * Restore each found row of a bulk restore.
	 *
	 * @param ObjectEntity[] $objects The slim rows the lookup found.
	 *
	 * @return integer How many were restored; every other row failed.
	 */
	private function restoreEach(array $objects): int {
		$restored = 0;
		foreach ($objects as $object) {
			if ($this->restoredInBatch(object: $object) === true) {
				$restored++;
			}
		}

		return $restored;
	}//end restoreEach()

	/**
	 * Restore one row of a bulk restore, the way the single route does.
	 *
	 * The lookup's rows are slim: each is read in full and restored as the single route does.
	 *
	 * @param ObjectEntity $object The slim row the lookup found.
	 *
	 * @return boolean Whether it was restored; a failure of any kind counts as not.
	 */
	private function restoredInBatch(ObjectEntity $object): bool {
		try {
			return $this->restoreFound(object: $this->purge()->fullDeletedRow(uuid: (string)$object->getUuid()))->getStatus() === 200;
		} catch (\Exception $e) {
			return false;
		}
	}//end restoredInBatch()

	/**
	 * Permanently delete an object
	 *
	 * Gated through PermissionHandlerInterface with the `delete` action against the
	 * resolved schema (admins bypass). When register/schema context cannot
	 * be derived the call is refused fail-closed. This closes the wave-3 C4
	 * finding (no RBAC on `destroy`).
	 *
	 * @param string $id The ID or UUID of the object to permanently delete
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with deletion result
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destroy(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		try {
			$purge = $this->purge();

			return $purge->destroyFound(object: $purge->fullDeletedRow(uuid: $id));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to permanently delete object');
		}//end try
	}//end destroy()

	/**
	 * Preview what a destruction would take with the object.
	 *
	 * Answers before the act, with a count per declared scope member, so
	 * nobody has to infer destruction from a foreign key. A scope naming a
	 * member this instance cannot honour comes back `destroyable: false` with
	 * the member named, which is the same answer the act itself gives.
	 *
	 * @param string $id The ID or UUID of the soft-deleted object.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The preview, the window and both clocks.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destructionPreview(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		try {
			$object = $this->services->store->objectEntityMapper->find(identifier: $id, register: null, schema: null, includeDeleted: true);

			return $this->purge()->destructionPreviewOf(object: $object);
		} catch (DoesNotExistException $e) {
			// The lookup is read-scoped: an unreadable object is absent, not a server error.
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to preview the destruction');
		}//end try
	}//end destructionPreview()

	/**
	 * Read the destruction records of an object, including one whose object is
	 * already gone.
	 *
	 * Keyed on the UUID rather than the register/schema path the audit-trail
	 * endpoint uses, because that path resolves through the object row and a
	 * destroyed object has none. A destruction record with no object is the
	 * point, so it needs a door that does not go through the object.
	 *
	 * @param string $id The UUID of the destroyed object.
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The destruction records, newest first.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destructionRecord(string $id): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return new JSONResponse(
				data: ['error' => 'Not authenticated'],
				statusCode: 401
			);
		}

		try {
			$steps = new DeletedDestructionSteps(services: $this->services);

			return new JSONResponse(data: $steps->destructionListing(id: $id, records: $steps->destructionRecords(id: $id)));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to read the destruction record');
		}
	}//end destructionRecord()

	/**
	 * Permanently delete multiple objects
	 *
	 * Each soft-deleted object is gated through PermissionHandlerInterface with the
	 * `delete` action against the object's resolved schema. Admins bypass.
	 * Objects whose schema cannot be resolved or for which the caller lacks
	 * `delete` permission are skipped (counted as `failed`) so a partial
	 * cross-tenant bulk wipe cannot succeed silently. This closes the
	 * wave-3 C4 finding (no RBAC on `destroyMultiple`).
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse JSON response with multiple deletion result
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function destroyMultiple(): JSONResponse {
		if ($this->services->access->userSession->getUser() === null) {
			return $this->notAuthenticated();
		}

		$ids = $this->request->getParam('ids', []);
		if (empty($ids) === true) {
			return $this->noObjectIdsProvided();
		}

		try {
			return $this->destroyFoundBatch(ids: $ids);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to permanently delete objects');
		}
	}//end destroyMultiple()

	/**
	 * Permanently delete every destroyable object among the requested uuids and report the counts.
	 *
	 * Resolve across ALL magic tables, including deleted rows. findAll()
	 * without register/schema context returns [], so a UUID-keyed
	 * cross-table lookup is required to find the soft-deleted objects.
	 *
	 * @param array $ids The requested uuids.
	 *
	 * @return JSONResponse The deleted, failed and not-found counts.
	 */
	private function destroyFoundBatch(array $ids): JSONResponse {
		$objects = $this->services->store->objectEntityMapper->findMultipleAcrossAllMagicTables(
			uuids: $ids,
			includeDeleted: true
		);

		$outcome = (new BatchLookup(ids: $ids, objects: $objects))->outcome(done: $this->purge()->destroyEach(objects: $objects));

		return $this->batchResponse(outcome: $outcome, doneKey: 'deleted');
	}//end destroyFoundBatch()

	/**
	 * The response of a finished bulk restore or destroy.
	 *
	 * @param BatchOutcome $outcome The counts.
	 * @param string       $doneKey The key the done count is reported under (`restored`, `deleted`).
	 *
	 * @return JSONResponse The counts and their message.
	 */
	private function batchResponse(BatchOutcome $outcome, string $doneKey): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => true,
				$doneKey => $outcome->done,
				'failed' => $outcome->failed,
				'notFound' => $outcome->notFound,
				'message' => $outcome->message(verb: self::BATCH_VERBS[$doneKey]),
			]
		);
	}//end batchResponse()

	/**
	 * The purge steps bound to this request.
	 *
	 * @return DeletedPurge The steps.
	 */
	private function purge(): DeletedPurge {
		return new DeletedPurge(services: $this->services, request: $this->request);
	}//end purge()

	/**
	 * The restore steps bound to this request.
	 *
	 * @return DeletedRestoreSteps The steps.
	 */
	private function restoreSteps(): DeletedRestoreSteps {
		return new DeletedRestoreSteps(services: $this->services, request: $this->request);
	}//end restoreSteps()

	/**
	 * The 401 of a bulk request without a signed-in user.
	 *
	 * @return JSONResponse The error response.
	 */
	private function notAuthenticated(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Not authenticated'],
			statusCode: 401
		);
	}//end notAuthenticated()

	/**
	 * The 400 of a bulk request without object ids.
	 *
	 * @return JSONResponse The error response.
	 */
	private function noObjectIdsProvided(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'No object IDs provided',
			],
			statusCode: 400
		);
	}//end noObjectIdsProvided()

}//end class
