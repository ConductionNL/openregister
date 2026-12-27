<?php

/**
 * Class DeletedDestructionController
 *
 * The trash's destruction routes: permanently delete one or many soft-deleted
 * objects, preview what a destruction would take, and read the destruction
 * record of an object that is already gone. Restoring and listing stay in
 * DeletedController.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\DeletedBatchReplies;
use OCA\OpenRegister\Controller\Support\DeletedControllerServices;
use OCA\OpenRegister\Controller\Support\DeletedDestructionSteps;
use OCA\OpenRegister\Controller\Support\PurgeRequest;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Deletion\DestructionRefusedException;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Class DeletedDestructionController
 *
 * Permanently deletes soft-deleted objects, every refusal in front of the act.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
class DeletedDestructionController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * The controller's injected services, shared with DeletedController.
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
	 * Constructor for the DeletedDestructionController
	 *
	 * @param IRequest                  $request  The request object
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
			return $this->replies->notAuthenticated();
		}

		try {
			return $this->destroyFound(object: $this->services->store->fullDeletedRow(uuid: $id));
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to permanently delete object');
		}//end try
	}//end destroy()

	/**
	 * Destroy one soft-deleted object, every refusal in front, and record it; `force` waives the open window.
	 *
	 * @param ObjectEntity $object The full stored row.
	 *
	 * @return JSONResponse The destruction record, or the refusal naming its rule.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function destroyFound(ObjectEntity $object): JSONResponse {
		// An archival record is refused BEFORE the trash check, so a caller
		// holding a live archival record is told the record is immutable
		// rather than "not deleted yet". Then a purge only empties the
		// trash, never a live object.
		$refusal = $this->refuseUndestroyable(object: $object);
		if ($refusal !== null) {
			return $refusal;
		}

		$purge = $this->purgeRequestFor(object: $object);

		// The right, both retention clocks and the open recovery window each
		// refuse in turn, naming the rule that refused.
		$refusal = $this->refuseDestruction(purge: $purge);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->performDestruction(purge: $purge);
	}//end destroyFound()

	/**
	 * The purge of one stored row: its schema, its recovery window and the caller's `force` waiver.
	 *
	 * @param ObjectEntity $object The full stored row.
	 *
	 * @return PurgeRequest The purge to judge and perform.
	 */
	private function purgeRequestFor(ObjectEntity $object): PurgeRequest {
		return $this->destructionSteps()->purgeRequestFor(
			object: $object,
			force: filter_var($this->request->getParam('force', false), FILTER_VALIDATE_BOOLEAN)
		);
	}//end purgeRequestFor()

	/**
	 * Refuse a purge of an object that is not a destroyable trash row.
	 *
	 * Two refusals, in order: an archival record is immutable, and a purge only
	 * empties the trash so a row that is not soft-deleted is never destroyed.
	 * `getDeleted() === null` never answered the trash question — the property
	 * defaults to `[]` and a live row keeps that default — so the check goes
	 * through ObjectEntity::isSoftDeleted().
	 *
	 * @param ObjectEntity $object The object being purged.
	 *
	 * @return JSONResponse|null The refusal, or null when the purge may proceed.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	private function refuseUndestroyable(ObjectEntity $object): ?JSONResponse {
		$refusal = $this->services->access->authorizer->archivalRefusal(object: $object);
		if ($refusal !== null) {
			return new JSONResponse(
				data: $refusal->toResponseBody(),
				statusCode: 403
			);
		}

		if ($object->isSoftDeleted() === false) {
			return self::notDeletedRefusal();
		}

		return null;
	}//end refuseUndestroyable()

	/**
	 * The 400 refusal of a purge of an object that is not in the trash.
	 *
	 * @return JSONResponse The refusal.
	 */
	private static function notDeletedRefusal(): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'Object is not deleted',
			],
			statusCode: 400
		);
	}//end notDeletedRefusal()

	/**
	 * Refuse a destruction that the right, the clocks or the window forbid.
	 *
	 * Three refusals, in order: DESTROYING IS A RIGHT, NOT AN ADMIN CHECK, so a
	 * caller lacking it is refused with the rule named; A HOLD OUTRANKS BOTH
	 * CLOCKS, and two clocks that disagree refuse rather than pick a winner in
	 * silence; and THE WINDOW IS A REFUSAL, NOT DECORATION — inside it the
	 * object can still come back, so destroying it needs the window waived
	 * explicitly and the refusal says how long is left.
	 *
	 * @param PurgeRequest $purge The object, its schema, its recovery window and the caller's waiver.
	 *
	 * @return JSONResponse|null The refusal, or null when the destruction may proceed.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function refuseDestruction(PurgeRequest $purge): ?JSONResponse {
		$object = $purge->object;
		$refusal = $this->services->store->deletion->destroyRight->refusalFor(object: $object, schema: $purge->schema);
		if ($refusal !== null) {
			return $this->destructionRefused(refusal: $refusal);
		}

		$clockRefusal = $this->services->store->deletion->clock->refusalFor(object: $object);
		if ($clockRefusal !== null) {
			return $this->destructionRefused(refusal: $clockRefusal);
		}

		if ($purge->windowRefuses() === true) {
			return self::windowOpenRefusal(purge: $purge);
		}

		return null;
	}//end refuseDestruction()

	/**
	 * The 409 refusal of a destruction inside the open recovery window, naming how long is left.
	 *
	 * @param PurgeRequest $purge The purge whose window refuses.
	 *
	 * @return JSONResponse The refusal with the window.
	 */
	private static function windowOpenRefusal(PurgeRequest $purge): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'DESTRUCTION_REFUSED',
				'rule' => 'recovery-window-open',
				'message' => 'This object can still be restored until '
					. $purge->window->destroyableFrom()->format('Y-m-d') . '. Destroying it before then '
					. 'requires the window to be waived explicitly.',
				'deletionWindow' => $purge->window->toArray(),
			],
			statusCode: 409
		);
	}//end windowOpenRefusal()

	/**
	 * Preview the scope, record the destruction, then carry it out.
	 *
	 * The record is written before the object is deleted, so a crash between
	 * them leaves an over-recorded destruction rather than an unrecorded one. A
	 * scope this instance cannot honour refuses before anything is touched.
	 *
	 * @param PurgeRequest $purge The object, its schema, its recovery window and the caller's waiver.
	 *
	 * @return JSONResponse The destruction record, or the scope refusal.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	private function performDestruction(PurgeRequest $purge): JSONResponse {
		try {
			$record = $this->destructionSteps()->scopeAndRecordDestruction(purge: $purge);
		} catch (DestructionRefusedException $e) {
			return $this->destructionRefused(refusal: $e);
		}

		// Permanently delete the object. The record above is already
		// written, so a crash here leaves an over-recorded destruction
		// rather than an unrecorded one.
		$this->services->store->objectEntityMapper->delete($purge->object);

		return new JSONResponse(
			data: [
				'success' => true,
				'message' => 'Object permanently deleted',
				'destruction' => $record,
			]
		);
	}//end performDestruction()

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
			return $this->replies->notAuthenticated();
		}

		try {
			$object = $this->services->store->objectEntityMapper->find(identifier: $id, register: null, schema: null, includeDeleted: true);

			return $this->destructionPreviewOf(object: $object);
		} catch (DoesNotExistException $e) {
			// The lookup is read-scoped: an unreadable object is absent, not a server error.
			return new JSONResponse(data: ['error' => 'Object not found'], statusCode: 404);
		} catch (\Exception $e) {
			return $this->handleApiException(e: $e, context: 'Failed to preview the destruction');
		}//end try
	}//end destructionPreview()

	/**
	 * The destruction preview of one stored row, or the refusal of the destroy right.
	 *
	 * @param ObjectEntity $object The stored row.
	 *
	 * @return JSONResponse The preview, the window and both clocks, or the refusal.
	 */
	private function destructionPreviewOf(ObjectEntity $object): JSONResponse {
		$schema = $this->services->access->authorizer->resolveSchema(object: $object);

		$refusal = $this->services->store->deletion->destroyRight->refusalFor(object: $object, schema: $schema);
		if ($refusal !== null) {
			return $this->destructionRefused(refusal: $refusal);
		}

		return $this->destructionSteps()->destructionPreviewResponse(object: $object, schema: $schema);
	}//end destructionPreviewOf()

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
			$steps = $this->destructionSteps();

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
			return $this->replies->notAuthenticated();
		}

		$ids = $this->request->getParam('ids', []);
		if (empty($ids) === true) {
			return $this->replies->noObjectIdsProvided();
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

		$deleted = $this->destroyEach(objects: $objects);

		return $this->replies->batchReply(ids: $ids, objects: $objects, done: $deleted, doneKey: 'deleted');
	}//end destroyFoundBatch()

	/**
	 * Permanently delete each found row of a bulk destroy.
	 *
	 * @param ObjectEntity[] $objects The slim rows the lookup found.
	 *
	 * @return integer How many were deleted; every other row failed.
	 */
	private function destroyEach(array $objects): int {
		$deleted = 0;
		foreach ($objects as $object) {
			if ($this->destroyedInBatch(object: $object) === true) {
				$deleted++;
			}
		}

		return $deleted;
	}//end destroyEach()

	/**
	 * Destroy one row of a bulk destroy: the delete right, then every refusal of the single route.
	 *
	 * The lookup's rows are slim: each is read in full first.
	 *
	 * @param ObjectEntity $object The slim row the lookup found.
	 *
	 * @return boolean Whether it was deleted; a refusal or failure of any kind counts as not.
	 */
	private function destroyedInBatch(ObjectEntity $object): bool {
		try {
			$full = $this->services->store->fullDeletedRow(uuid: (string)$object->getUuid());
			if ($this->services->access->authorizer->userMayActOnDeletedObject(object: $full, action: 'delete') === false) {
				return false;
			}

			return $this->destroyFound(object: $full)->getStatus() === 200;
		} catch (\Exception $e) {
			return false;
		}
	}//end destroyedInBatch()

	/**
	 * The answer to a destruction the rules refuse: the refusal's body under its status.
	 *
	 * @param DestructionRefusedException $refusal The refusal.
	 *
	 * @return JSONResponse
	 */
	private function destructionRefused(DestructionRefusedException $refusal): JSONResponse {
		return new JSONResponse(
			data: $refusal->toResponseBody(),
			statusCode: $refusal->getStatusCode()
		);
	}//end destructionRefused()

	/**
	 * The destruction record steps.
	 *
	 * @return DeletedDestructionSteps The steps.
	 */
	private function destructionSteps(): DeletedDestructionSteps {
		return new DeletedDestructionSteps(services: $this->services);
	}//end destructionSteps()

}//end class
