<?php

/**
 * OpenRegister Retention Controller
 *
 * Handles API endpoints for destruction list management, legal holds,
 * and archival workflow operations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/retention-management/spec.md
 * @spec openspec/specs/retention-management/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use DateTime;
use Exception;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\HoldOrder;
use OCA\OpenRegister\BackgroundJob\DestructionExecutionJobInterface;
use OCA\OpenRegister\Controller\Support\DestructionListApproval;
use OCA\OpenRegister\Controller\Support\DestructionListReview;
use OCA\OpenRegister\Controller\Support\RetentionControllerServices;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditEntry;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAuditRecorderInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ArchivalSettingsInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\JSONResponse;
use OCP\BackgroundJob\IJobList;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for retention management endpoints.
 *
 * Provides API endpoints for:
 * - Destruction list approval and rejection
 * - Legal hold placement and release
 * - Bulk legal hold operations
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class RetentionController extends Controller {
	use HandlesExceptionsTrait;

	/**
	 * Retention service
	 *
	 * @var RetentionServiceInterface
	 */
	private readonly RetentionServiceInterface $retentionService;

	/**
	 * Settings handler
	 *
	 * @var ArchivalSettingsInterface
	 */
	private readonly ArchivalSettingsInterface $settingsHandler;

	/**
	 * Object mapper
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $objectMapper;

	/**
	 * Audit trail mapper
	 *
	 * @var ObjectAuditRecorderInterface
	 */
	private readonly ObjectAuditRecorderInterface $auditMapper;

	/**
	 * Withholds entries a reviewer decided against
	 *
	 * @var DestructionServiceInterface
	 */
	private readonly DestructionServiceInterface $destructionService;

	/**
	 * Background job list
	 *
	 * @var IJobList
	 */
	private readonly IJobList $jobList;

	/**
	 * User session
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Rejection, archive date extension and the dual approval rule of a destruction list.
	 *
	 * @var DestructionListReview
	 */
	private readonly DestructionListReview $review;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Request
	 * @param RetentionControllerServices $services The retention controller services.
	 */
	public function __construct(
		IRequest $request,
		RetentionControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->retentionService = $services->domain->retentionService;
		$this->settingsHandler = $services->domain->settingsHandler;
		$this->objectMapper = $services->mappers->objectMapper;
		$this->auditMapper = $services->mappers->auditMapper;
		$this->destructionService = $services->domain->destructionService;
		$this->jobList = $services->platform->jobList;
		$this->userSession = $services->platform->userSession;
		$this->logger = $services->platform->logger;
		$this->review = new DestructionListReview(services: $services, extendDate: $this->extendObject(...));
	}//end __construct()

	/**
	 * Approve a destruction list (full or partial).
	 *
	 * POST /api/retention/destruction-lists/{id}/approve
	 *
	 * @param string $id Destruction list UUID
	 *
	 * @return JSONResponse Response with updated destruction list
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function approveDestructionList(string $id): JSONResponse {
		try {
			$listObject = $this->objectMapper->find($id, null, null, false, false, false);

			$approval = self::approvalOf(id: $id, listObject: $listObject);
			if (in_array($approval->status, DestructionListReview::REVIEWABLE_STATUSES, true) === false) {
				return new JSONResponse(['error' => 'Destruction list is not in reviewable status: ' . $approval->status], 409);
			}

			$approval->userId = $this->review->currentUserId();
			return $this->approveReviewable(listObject: $listObject, approval: $approval);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Destruction list approval failed');
		}
	}//end approveDestructionList()

	/**
	 * The approval being worked on: the list's id, its data and its current status.
	 *
	 * @param string       $id         Destruction list UUID
	 * @param ObjectEntity $listObject The destruction list object
	 *
	 * @return DestructionListApproval
	 */
	private static function approvalOf(string $id, ObjectEntity $listObject): DestructionListApproval {
		$approval = new DestructionListApproval();
		$approval->id = $id;
		$approval->listData = $listObject->getObject();
		$approval->status = $approval->listData['status'] ?? '';

		return $approval;
	}//end approvalOf()

	/**
	 * Record an approval on a reviewable list: exclusions, then the first or the final step.
	 *
	 * @param ObjectEntity            $listObject The stored destruction list
	 * @param DestructionListApproval $approval   The approval in progress
	 *
	 * @return JSONResponse The step's response
	 */
	private function approveReviewable(ObjectEntity $listObject, DestructionListApproval $approval): JSONResponse {
		$this->applyExclusions(approval: $approval);
		$requiresDualApproval = $this->review->requiresDualApproval(listData: $approval->listData);
		self::recordApproval(approval: $approval);
		if ($requiresDualApproval === true && $approval->status === 'in_review') {
			return $this->awaitSecondApproval(listObject: $listObject, listData: $approval->listData);
		}

		if ($approval->status === 'awaiting_second_approval' && $approval->repeatsFirstApprover() === true) {
			return new JSONResponse(['error' => 'Second approval must be from a different archivist'], 403);
		}

		// Withhold what a reviewer decided against before the counts are read: the audit
		// trail and the response are computed here, before DestructionExecutionJob runs.
		$approval->listData = $this->destructionService->withholdDecidedEntries($approval->listData);
		return $this->approveInFull(listObject: $listObject, approval: $approval);
	}//end approveReviewable()

	/**
	 * Append the current approver and the moment of approval to the list's approvals.
	 *
	 * @param DestructionListApproval $approval The approval being worked on
	 *
	 * @return void
	 */
	private static function recordApproval(DestructionListApproval $approval): void {
		$approval->listData['approvals'][] = [
			'userId' => $approval->userId,
			'timestamp' => (new DateTime())->format('c'),
		];
	}//end recordApproval()

	/**
	 * Move the request's excluded entries off the list, extending their archive action date.
	 *
	 * @param DestructionListApproval $approval The approval in progress
	 *
	 * @return void
	 */
	private function applyExclusions(DestructionListApproval $approval): void {
		$excluded = $this->request->getParam('excluded', []);
		if (empty($excluded) === true || is_array($excluded) === false) {
			return;
		}

		$excludeUuids = [];
		foreach ($excluded as $excl) {
			$exclUuid = $approval->exclude(excl: $excl);
			if ($exclUuid !== null) {
				$excludeUuids[] = $exclUuid;
				$this->review->extendArchiveDate(uuid: $exclUuid, kind: 'excluded');
			}
		}

		$approval->dropEntries(uuids: $excludeUuids);
	}//end applyExclusions()

	/**
	 * Store the first of two approvals and report that a second one is awaited.
	 *
	 * @param ObjectEntity $listObject The stored destruction list
	 * @param array        $listData   The list data with the first approval
	 *
	 * @return JSONResponse The awaiting response
	 */
	private function awaitSecondApproval(ObjectEntity $listObject, array $listData): JSONResponse {
		$listData['status'] = 'awaiting_second_approval';
		$listObject->setObject($listData);
		$this->objectMapper->update($listObject);

		return new JSONResponse(
			[
				'status' => 'awaiting_second_approval',
				'message' => 'First approval recorded. Awaiting second approval from different archivist.',
			]
		);
	}//end awaitSecondApproval()

	/**
	 * Store the approved list, queue its destruction and record the audit trail.
	 *
	 * @param ObjectEntity            $listObject The stored destruction list
	 * @param DestructionListApproval $approval   The approval with the withheld list data
	 *
	 * @return JSONResponse The approved response
	 */
	private function approveInFull(ObjectEntity $listObject, DestructionListApproval $approval): JSONResponse {
		$this->saveApproved(listObject: $listObject, approval: $approval);
		$objectCount = count($approval->listData['objects']);
		$excludedCount = count($approval->listData['excluded'] ?? []);
		$this->writeAudit(
			object: $listObject,
			event: [
				'action' => 'archival.destruction_approved',
				'context' => ['approvedBy' => $approval->userId, 'objectCount' => $objectCount, 'excluded' => $excludedCount],
			]
		);

		return new JSONResponse(['status' => 'approved', 'objectCount' => $objectCount, 'excludedCount' => $excludedCount]);
	}//end approveInFull()

	/**
	 * Mark the list approved, persist it and queue the job that executes the destruction.
	 *
	 * @param ObjectEntity            $listObject The destruction list object
	 * @param DestructionListApproval $approval   The approval being worked on
	 *
	 * @return void
	 */
	private function saveApproved(ObjectEntity $listObject, DestructionListApproval $approval): void {
		$approval->listData['status'] = 'approved';
		$listObject->setObject($approval->listData);
		$this->objectMapper->update($listObject);
		$this->jobList->add(DestructionExecutionJobInterface::JOB_CLASS, [DestructionExecutionJobInterface::ARGUMENT_LIST_UUID => $approval->id]);
	}//end saveApproved()

	/**
	 * Reject a destruction list.
	 *
	 * POST /api/retention/destruction-lists/{id}/reject
	 *
	 * @param string $id Destruction list UUID
	 *
	 * @return JSONResponse Response with updated status
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function rejectDestructionList(string $id): JSONResponse {
		try {
			$listObject = $this->objectMapper->find($id, null, null, false, false, false);

			$reason = $this->request->getParam('reason');
			$refusal = $this->review->rejectionRefusal(listObject: $listObject, reason: $reason);
			if ($refusal !== null) {
				return $refusal;
			}

			return $this->storeRejection(listObject: $listObject, reason: $reason);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Destruction list rejection failed');
		}
	}//end rejectDestructionList()

	/**
	 * Store the rejected list, with every entry's deadline extended.
	 *
	 * @param ObjectEntity $listObject The stored destruction list
	 * @param mixed        $reason     The rejection reason
	 *
	 * @return JSONResponse The rejected response
	 */
	private function storeRejection(ObjectEntity $listObject, mixed $reason): JSONResponse {
		$listObject->setObject($this->review->rejected(listObject: $listObject, reason: $reason));
		$this->objectMapper->update($listObject);

		return new JSONResponse(
			[
				'status' => 'rejected',
				'reason' => $reason,
				'message' => 'Destruction list rejected. All object deadlines extended.',
			]
		);
	}//end storeRejection()

	/**
	 * Extend one object's archive action date and store it.
	 *
	 * @param string $uuid The object uuid
	 *
	 * @return void
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException when the object is not stored
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException when the identifier matches more than one object
	 */
	private function extendObject(string $uuid): void {
		$object = $this->objectMapper->find($uuid, null, null, false, false, false);
		$this->retentionService->extendArchiveActionDate($object);
		$this->objectMapper->update($object);
	}//end extendObject()

	/**
	 * Place a legal hold on a single object.
	 *
	 * POST /api/retention/legal-holds
	 *
	 * @return JSONResponse Response with updated object
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function placeLegalHold(): JSONResponse {
		try {
			$objectId = $this->request->getParam('objectId');
			$reason = $this->request->getParam('reason');

			if (empty($objectId) === true || empty($reason) === true) {
				return new JSONResponse(['error' => 'objectId and reason are required'], 400);
			}

			// A missing object throws DoesNotExistException from find(); handleApiException answers 404.
			$object = $this->objectMapper->find($objectId, null, null, false, false, false);

			$legalHold = $this->placeHoldOn(object: $object, reason: $reason);

			return new JSONResponse(['status' => 'legal_hold_placed', 'objectId' => $objectId, 'legalHold' => $legalHold]);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Legal hold placement failed');
		}//end try
	}//end placeLegalHold()

	/**
	 * Place a legal hold on an object, persist it and record it in the audit trail.
	 *
	 * @param ObjectEntity $object The object to hold
	 * @param mixed        $reason The reason for the hold
	 *
	 * @return mixed The legal hold as the object now records it
	 */
	private function placeHoldOn(ObjectEntity $object, mixed $reason): mixed {
		$this->retentionService->placeHold($object, new HoldOrder(reason: $reason, ownerKey: $this->ownerKeyParam()));
		$this->saveHoldChange(object: $object, event: ['action' => 'archival.legal_hold_placed', 'context' => ['reason' => $reason]]);

		return $object->getRetention()['legalHold'] ?? null;
	}//end placeHoldOn()

	/**
	 * Release a legal hold on an object.
	 *
	 * DELETE /api/retention/legal-holds/{id}
	 *
	 * @param string $id Object UUID (the object the hold is on)
	 *
	 * @return JSONResponse Response with updated object
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function releaseLegalHold(string $id): JSONResponse {
		try {
			$reason = $this->request->getParam('reason');

			if (empty($reason) === true) {
				return new JSONResponse(['error' => 'Release reason is required'], 400);
			}

			// A missing object throws DoesNotExistException from find(); handleApiException answers 404.
			$object = $this->objectMapper->find($id, null, null, false, false, false);

			$this->retentionService->releaseHold($object, new HoldOrder(reason: $reason, ownerKey: $this->ownerKeyParam()));
			$this->saveHoldChange(object: $object, event: ['action' => 'archival.legal_hold_released', 'context' => ['reason' => $reason]]);

			return new JSONResponse(['status' => 'legal_hold_released', 'objectId' => $id]);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Legal hold release failed');
		}//end try
	}//end releaseLegalHold()

	/**
	 * Persist an object whose legal hold changed and record the change in its audit trail.
	 *
	 * @param ObjectEntity $object The object whose hold changed
	 * @param array        $event  The audit event: 'action' and 'context'
	 *
	 * @return void
	 */
	private function saveHoldChange(ObjectEntity $object, array $event): void {
		$this->objectMapper->update($object);
		$this->writeAudit(object: $object, event: $event);
	}//end saveHoldChange()

	/**
	 * Record an archival event in the audit trail of an object.
	 *
	 * @param ObjectEntity $object The object the event is about
	 * @param array        $event  The audit event: 'action' and 'context'
	 *
	 * @return void
	 */
	private function writeAudit(ObjectEntity $object, array $event): void {
		$this->auditMapper->writeObjectEvent(
			entry: new ObjectAuditEntry(object: $object, action: $event['action'], context: $event['context'])
		);
	}//end writeAudit()

	/**
	 * The matter a hold request speaks for, when it names one (#4172)
	 *
	 * @return string|null The owner key, or null for a manual hold.
	 */
	private function ownerKeyParam(): ?string {
		$ownerKey = $this->request->getParam('ownerKey');
		if (is_string($ownerKey) === false || trim($ownerKey) === '') {
			return null;
		}

		return trim($ownerKey);
	}//end ownerKeyParam()

	/**
	 * Place a bulk legal hold on all objects in a schema.
	 *
	 * POST /api/retention/legal-holds/bulk
	 *
	 * @return JSONResponse Response confirming the bulk operation
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function placeBulkLegalHold(): JSONResponse {
		try {
			$schemaId = $this->request->getParam('schemaId');
			$reason = $this->request->getParam('reason');

			if (empty($schemaId) === true || empty($reason) === true) {
				return new JSONResponse(['error' => 'schemaId and reason are required'], 400);
			}

			$this->queueBulkLegalHold(schemaId: $schemaId, reason: $reason);

			return new JSONResponse(
				['status' => 'queued', 'message' => 'Bulk legal hold queued for processing via background job']
			);
		} catch (Exception $e) {
			return $this->handleApiException(e: $e, context: 'Bulk legal hold placement failed');
		}//end try
	}//end placeBulkLegalHold()

	/**
	 * Queue a bulk legal hold as a background job, since a schema may hold a large dataset.
	 *
	 * @param mixed $schemaId The schema whose objects get the hold
	 * @param mixed $reason   The reason for the hold
	 *
	 * @return void
	 */
	private function queueBulkLegalHold(mixed $schemaId, mixed $reason): void {
		$this->jobList->add(
			\OCA\OpenRegister\BackgroundJob\ComplianceJobHandlesInterface::BULK_LEGAL_HOLD,
			[
				'schemaId' => $schemaId,
				'reason' => $reason,
				'userId' => $this->userSession->getUser()?->getUID() ?? 'system',
			]
		);
	}//end queueBulkLegalHold()
}//end class
