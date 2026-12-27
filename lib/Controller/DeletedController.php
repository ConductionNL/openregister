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

use OCA\OpenRegister\Controller\Support\DeletedStatistics;
use OCA\OpenRegister\Controller\Support\DeletedRestoreSteps;
use OCA\OpenRegister\Controller\Support\DeletedListing;
use OCA\OpenRegister\Controller\Support\DeletedListParams;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Controller\Support\DeletedBatchReplies;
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
	 * The controller's injected services.
	 *
	 * @var DeletedControllerServices
	 */
	private readonly DeletedControllerServices $services;

	/**
	 * The replies shared by the trash's restore and destroy routes.
	 *
	 * @var DeletedBatchReplies
	 */
	private readonly DeletedBatchReplies $replies;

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
		$this->replies  = new DeletedBatchReplies();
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
			$data = (new DeletedListing(services: $this->services, request: $this->request))->listing(params: $params, filter: $filter, scoped: $scoped);

			return $watermark->stamp(response: new JSONResponse(data: $data));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to retrieve deleted objects');
		}
	}//end index()

	/**
	 * Get statistics for deleted objects
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with deletion statistics
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-object-data/tasks.md#task-16
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-a-window-only-when-the-wider-one-holds-rows
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-count-every-window-in-one-walk
	 */
	public function statistics(): JSONResponse {
		try {
			$statistics = new DeletedStatistics(services: $this->services);

			return new JSONResponse(data: $statistics->statisticsData(counts: $statistics->deletedCounts()));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to get statistics');
		}
	}//end statistics()

	/**
	 * Get top deleters statistics
	 *
	 * @NoAdminRequired
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with top deleters data
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-object-data/tasks.md#task-16
	 * @spec openspec/specs/deletion-audit-trail/spec.md#requirement-trash-statistics-name-the-top-deleters-and-the-oldest-deletion-from-the-same-walk
	 */
	public function topDeleters(): JSONResponse {
		// SEC-CTRL: admin-only — cross-user deletion analytics (usernames are
		// PII); a tenant-wide management surface, not per-user data.
		if ($this->services->access->authorizer->isCurrentUserAdmin() === false) {
			return new JSONResponse(data: ['error' => 'Admin privileges required'], statusCode: 403);
		}

		try {
			// The admin reads the whole trash: one walk over every table's
			// deleted markers, counted per deleting user.
			$counts = $this->services->store->objectEntityMapper->countDeletedSinceAcrossAllMagicTables(
				since: [],
				_rbac: false,
				_multitenancy: false
			);

			return new JSONResponse(data: (new DeletedStatistics(services: $this->services))->rankDeleters(byDeleter: $counts['byDeleter']));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to get top deleters');
		}
	}//end topDeleters()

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
			return $this->replies->notAuthenticated();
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
			return $this->replies->notAuthenticated();
		}

		$ids = $this->request->getParam('ids', []);
		if (empty($ids) === true) {
			return $this->replies->noObjectIdsProvided();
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

		$restored = $this->restoreEach(objects: $objects);

		return $this->replies->batchReply(ids: $ids, objects: $objects, done: $restored, doneKey: 'restored');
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
			return $this->restoreFound(object: $this->services->store->fullDeletedRow(uuid: (string)$object->getUuid()))->getStatus() === 200;
		} catch (\Exception $e) {
			return false;
		}
	}//end restoredInBatch()

	/**
	 * The restore steps bound to this request.
	 *
	 * @return DeletedRestoreSteps The steps.
	 */
	private function restoreSteps(): DeletedRestoreSteps {
		return new DeletedRestoreSteps(services: $this->services, request: $this->request);
	}//end restoreSteps()

}//end class
