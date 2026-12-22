<?php

/**
 * OpenRegister Archival Controller
 *
 * Controller for managing archival destruction workflows including
 * destruction lists, legal holds, and destruction certificates.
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
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Controller\Trait\HandlesExceptionsTrait;
use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalListCreation;
use OCA\OpenRegister\Controller\Support\ArchivalListViews;
use OCA\OpenRegister\Controller\Support\ArchivalNominationDesk;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAssignments;
use OCA\OpenRegister\Controller\Support\ArchivalReviewDesk;
use OCA\OpenRegister\Controller\Support\ArchivalReviewQueue;
use OCA\OpenRegister\Controller\Support\ArchivalRepliesTrait;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\HoldOrder;
use OCA\OpenRegister\Service\Archival\ApprovalChoice;
use OCA\OpenRegister\Service\Archival\ApprovalRequest;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListCreatorInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;
use DateTimeImmutable;

/**
 * Controller for archival destruction workflows.
 *
 * Provides REST endpoints for destruction list management, legal hold
 * operations, and destruction certificate retrieval. All endpoints require
 * the archivist role.
 *
 * @psalm-suppress UnusedClass
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Controller requires many service dependencies
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)   REST endpoints for full destruction workflow
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) The destruction-list, legal-hold, review
 *              and certificate routes share one archivist check and one set of
 *              collaborators; the length is their docblocks, one per route.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The complexity is one refusal per rule,
 *              spread over the endpoints rather than piled into one: 401, 403, 404, 409 and
 *              400 each say a different thing to a reviewer who was turned away. Each endpoint
 *              on its own is well under the threshold.
 */
class ArchivalController extends Controller {
	use HandlesExceptionsTrait;
	use ArchivalRepliesTrait;


	/**
	 * Destruction service.
	 *
	 * @var DestructionServiceInterface
	 */
	private DestructionServiceInterface $destructionService;

	/**
	 * Legal hold service.
	 *
	 * @var LegalHoldServiceInterface
	 */
	private LegalHoldServiceInterface $legalHoldService;

	/**
	 * Logger instance.
	 *
	 * @var LoggerInterface
	 */
	private LoggerInterface $logger;

	/**
	 * Finds the destruction lists this instance holds.
	 *
	 * @var DestructionListRepositoryInterface
	 */
	private readonly DestructionListRepositoryInterface $lists;

	/**
	 * Who is calling, whether they are an archivist, and the audit line.
	 *
	 * @var ArchivalAccess
	 */
	private readonly ArchivalAccess $access;

	/**
	 * Object mapper.
	 *
	 * @var MagicMapperInterface
	 */
	private readonly MagicMapperInterface $objectMapper;

	/**
	 * Assigns reviewers and records their answers.
	 *
	 * @var ArchivalReviewDesk
	 */
	private readonly ArchivalReviewDesk $reviewDesk;

	/**
	 * Reads destruction lists.
	 *
	 * @var ArchivalListViews
	 */
	private readonly ArchivalListViews $views;

	/**
	 * Creates destruction lists.
	 *
	 * @var ArchivalListCreation
	 */
	private readonly ArchivalListCreation $creation;

	/**
	 * Assigns or unassigns the reviewer of one entry.
	 *
	 * @var ArchivalReviewAssignments
	 */
	private readonly ArchivalReviewAssignments $assignments;

	/**
	 * The entries waiting on a reviewer.
	 *
	 * @var ArchivalReviewQueue
	 */
	private readonly ArchivalReviewQueue $queue;

	/**
	 * Recomputes and reclassifies nominations.
	 *
	 * @var ArchivalNominationDesk
	 */
	private readonly ArchivalNominationDesk $nominationDesk;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request object.
	 * @param ArchivalControllerServices $services The archival controller services.
	 */
	public function __construct(
		IRequest $request,
		ArchivalControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->lists = $services->mappers->lists;
		$this->destructionService = $services->decisions->destructionService;
		$this->legalHoldService = $services->decisions->legalHoldService;
		$this->logger = $services->session->logger;
		$this->objectMapper = $services->mappers->objectMapper;
		$this->access = new ArchivalAccess(session: $services->session, mappers: $services->mappers);
		$this->views = new ArchivalListViews(access: $this->access, services: $services);
		$this->creation = new ArchivalListCreation(services: $services);
		$this->reviewDesk = new ArchivalReviewDesk(access: $this->access, services: $services);
		$this->assignments = new ArchivalReviewAssignments(access: $this->access, services: $services);
		$this->queue = new ArchivalReviewQueue(access: $this->access, services: $services);
		$this->nominationDesk = new ArchivalNominationDesk(access: $this->access, services: $services);
	}//end __construct()

	/**
	 * List destruction lists with optional status filter.
	 *
	 * @return JSONResponse The list of destruction lists.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function listDestructionLists(): JSONResponse {
		$refusal = $this->views->refuseListsRead(empty: ['results' => [], 'total' => 0]);
		if ($refusal !== null) {
			return $refusal;
		}

		$status = $this->request->getParam('status');

		return $this->views->listsOverview(results: $this->views->listSummaries(status: $status), status: $status);
	}//end listDestructionLists()

	/**
	 * Get a specific destruction list by ID.
	 *
	 * @param string $id The destruction list UUID.
	 *
	 * @return JSONResponse The destruction list detail.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-conflicts-are-current-when-a-reviewer-reads-them
	 */
	public function getDestructionList(string $id): JSONResponse {
		$authCheck = $this->access->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		try {
			$list = $this->lists->find(uuid: $id);
			if ($list === null) {
				return self::listNotFound();
			}

			return new JSONResponse(data: $this->views->listDetail(list: $list), statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->access->unreadableList(id: $id, e: $e);
		}//end try
	}//end getDestructionList()

	/**
	 * Approve a destruction list (full or partial).
	 *
	 * @param string $id The destruction list UUID.
	 *
	 * @return JSONResponse The updated destruction list.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function approveDestructionList(string $id): JSONResponse {
		$authCheck = $this->access->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		try {
			return $this->approveAndSave(id: $id, params: $this->request->getParams());
		} catch (\Exception $e) {
			return $this->failedWrite(action: 'approve destruction list', e: $e, context: ['id' => $id]);
		}//end try
	}//end approveDestructionList()

	/**
	 * Approve a destruction list and persist the approval.
	 *
	 * @param string               $id     The destruction list UUID.
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return JSONResponse The updated destruction list, or the refusal of a second approval by the same archivist.
	 *
	 * @throws \Exception When the list cannot be read, approved or saved.
	 */
	private function approveAndSave(string $id, array $params): JSONResponse {
		$object = $this->objectMapper->find($id);
		$destructionList = $object->getObject();

		// No schema config requires dual approval yet.
		$result = $this->destructionService->approveList(
			destructionList: $destructionList,
			request: new ApprovalRequest(choice: $this->approvalChoiceOf(params: $params), requiresDual: false, listUuid: $id)
		);

		if (self::isSecondApprovalBySameUser(result: $result, destructionList: $destructionList) === true) {
			return self::error(error: 'Second approval must be from a different archivist', status: Http::STATUS_CONFLICT);
		}

		// Persist the approval. Without this the recorded approval and the
			// `approved` status were returned to the caller but never written back,
			// so the list stayed `in_review` in storage and the execution job — which
			// reloads the list by uuid and requires status `approved` — refused to run
		// (openregister#393). RetentionController has always persisted here.
		$object->setObject($result);
		$this->objectMapper->update($object);

		return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
	}//end approveAndSave()

	/**
	 * Reject a destruction list.
	 *
	 * @param string $id The destruction list UUID.
	 *
	 * @return JSONResponse The updated destruction list.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function rejectDestructionList(string $id): JSONResponse {
		$params = $this->request->getParams();
		$reason = $params['reason'] ?? null;
		$refusal = $this->access->requireArchivistWithReason(reason: $reason, missing: 'A reason for the rejection is required');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$destructionList = $this->objectMapper->find($id)->getObject();

			return new JSONResponse(data: $this->destructionService->rejectList($destructionList, $reason), statusCode: Http::STATUS_OK);
		} catch (\Exception $e) {
			return $this->failedWrite(action: 'reject destruction list', e: $e, context: ['id' => $id]);
		}//end try
	}//end rejectDestructionList()

	/**
	 * Place a legal hold on one or more objects.
	 *
	 * @return JSONResponse The legal hold result.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function createLegalHold(): JSONResponse {
		$params = $this->request->getParams();
		$reason = $params['reason'] ?? null;
		$refusal = $this->access->requireArchivistWithReason(reason: $reason, missing: 'A reason for the legal hold is required');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->placeLegalHold(params: $params, reason: $reason);
		} catch (\Exception $e) {
			return $this->failedWrite(action: 'create legal hold', e: $e);
		}//end try
	}//end createLegalHold()

	/**
	 * Place the hold the request names: schema-wide when it names a schema, else on one object.
	 *
	 * @param array $params The request parameters.
	 * @param mixed $reason The reason for the hold, already checked non-blank.
	 *
	 * @return JSONResponse 202 for a queued schema-wide hold, 200 for a placed one, 400 when no target is named.
	 */
	private function placeLegalHold(array $params, mixed $reason): JSONResponse {
		// Bulk hold on schema.
		if (($params['schemaId'] ?? null) !== null) {
			return $this->placeSchemaHold(params: $params, reason: $reason);
		}

		// Single object hold.
		$objectId = $params['objectId'] ?? null;
		if ($objectId === null) {
			return self::error(error: 'objectId or schemaId is required', status: Http::STATUS_BAD_REQUEST);
		}

		$object = $this->objectMapper->find($objectId);
		$result = $this->legalHoldService->placeHold($object, new HoldOrder(reason: $reason, ownerKey: $this->ownerKeyParam(params: $params)));

		return self::holdAnswer(message: 'Bewaarplicht geplaatst', result: $result);
	}//end placeLegalHold()

	/**
	 * The answer to a placed or released hold on one object.
	 *
	 * @param string       $message What happened, as the user reads it.
	 * @param ObjectEntity $result  The object with its updated retention.
	 *
	 * @return JSONResponse The message, the object uuid and its legal holds.
	 */
	private static function holdAnswer(string $message, ObjectEntity $result): JSONResponse {
		return new JSONResponse(
			data: [
				'message' => $message,
				'objectId' => $result->getUuid(),
				'legalHold' => $result->getRetention()['legalHold'] ?? [],
			],
			statusCode: Http::STATUS_OK
		);
	}//end holdAnswer()

	/**
	 * Queue a hold on every object of a schema in a register.
	 *
	 * @param array $params The request parameters, naming the schema.
	 * @param mixed $reason The reason for the hold.
	 *
	 * @return JSONResponse 202 once queued, 400 when no register is named.
	 */
	private function placeSchemaHold(array $params, mixed $reason): JSONResponse {
		$registerId = $params['registerId'] ?? null;
		if ($registerId === null) {
			return self::error(error: 'registerId is required for a schema-wide legal hold', status: Http::STATUS_BAD_REQUEST);
		}

		$this->legalHoldService->bulkPlaceHold(
			new RegisterSchemaRef(register: (int)$registerId, schema: (int)$params['schemaId']),
			$reason
		);

		return new JSONResponse(
			data: ['message' => 'Bulk bewaarplicht is ingepland als achtergrondtaak'],
			statusCode: Http::STATUS_ACCEPTED
		);
	}//end placeSchemaHold()

	/**
	 * Release a legal hold on an object.
	 *
	 * @param string $id The object UUID to release the hold from.
	 *
	 * @return JSONResponse The release result.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function releaseLegalHold(string $id): JSONResponse {
		$params = $this->request->getParams();
		$reason = $params['reason'] ?? null;
		$refusal = $this->access->requireArchivistWithReason(reason: $reason, missing: 'A reason for releasing the legal hold is required');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$object = $this->objectMapper->find($id);
			$result = $this->legalHoldService->releaseHold($object, new HoldOrder(reason: $reason, ownerKey: $this->ownerKeyParam(params: $params)));

			return self::holdAnswer(message: 'Bewaarplicht opgeheven', result: $result);
		} catch (\Exception $e) {
			return $this->failedWrite(action: 'release legal hold', e: $e, context: ['id' => $id]);
		}
	}//end releaseLegalHold()

	/**
	 * The matter a hold request speaks for, when it names one (#4172)
	 *
	 * @param array $params The request parameters.
	 *
	 * @return string|null The owner key, or null for a manual hold.
	 */
	private function ownerKeyParam(array $params): ?string {
		$ownerKey = ($params['ownerKey'] ?? null);
		if (is_string($ownerKey) === false || trim($ownerKey) === '') {
			return null;
		}

		return trim($ownerKey);
	}//end ownerKeyParam()

	/**
	 * List active legal holds.
	 *
	 * @return JSONResponse The list of active legal holds.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	public function listLegalHolds(): JSONResponse {
		$authCheck = $this->access->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		return new JSONResponse(data: $this->legalHoldService->listActiveHolds(), statusCode: Http::STATUS_OK);
	}//end listLegalHolds()

	/**
	 * List the stored destruction certificates, newest first.
	 *
	 * GET /api/archival/certificates, optionally `?destructionList=<uuid>`.
	 * Executed lists whose certificate is not stored are named under `missing`.
	 *
	 * @return JSONResponse `{results, total, missing, configured}`.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[NoAdminRequired]
	public function listCertificates(): JSONResponse {
		$refusal = $this->views->refuseListsRead(empty: ['results' => [], 'total' => 0, 'missing' => []]);
		if ($refusal !== null) {
			return $refusal;
		}

		return self::certificatesAnswer(found: $this->lists->findCertificates(listUuid: $this->certificateListFilter()));
	}//end listCertificates()

	/**
	 * The certificates answer: what was found and the certificates that are missing.
	 *
	 * @param array{results: array, missing: array} $found The certificate lookup.
	 *
	 * @return JSONResponse The certificates.
	 */
	private static function certificatesAnswer(array $found): JSONResponse {
		return new JSONResponse(
			data: [
				'results' => $found['results'],
				'total' => count($found['results']),
				'missing' => $found['missing'],
				'configured' => true,
			],
			statusCode: Http::STATUS_OK
		);
	}//end certificatesAnswer()

	/**
	 * The destruction list a `destructionList` query parameter narrows the certificates to.
	 *
	 * @return string|null The list uuid, or null for every list.
	 */
	private function certificateListFilter(): ?string {
		$listUuid = $this->request->getParam('destructionList');
		if (is_string($listUuid) === false || trim($listUuid) === '') {
			return null;
		}

		return $listUuid;
	}//end certificateListFilter()

	/**
	 * Create a destruction list for the eligible objects among the uuids posted.
	 *
	 * POST /api/archival/destruction-lists with `{"objects": ["<uuid>", ...]}`.
	 * OpenRegister judges every uuid with the daily sweep's own rule; the list
	 * holds only the eligible ones and every other uuid comes back with its
	 * reason. 201 with the list, 422 when nothing was eligible, 400 for a body
	 * without uuids, 409 when no destruction-list register is configured.
	 *
	 * @return JSONResponse `{uuid, status, entryCount, refused}`, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[NoAdminRequired]
	public function createDestructionList(): JSONResponse {
		$authCheck = $this->access->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		return $this->creation->createFrom(uuids: $this->request->getParam('objects'));
	}//end createDestructionList()

	/**
	 * Make one person accountable for one entry on a destruction list.
	 *
	 * PUT /api/archival/destruction-lists/{id}/entries/{entryId}/reviewer
	 *
	 * @param string $id      The destruction list uuid.
	 * @param string $entryId The uuid of the record the entry is about.
	 *
	 * @return JSONResponse The entry, with its reviewer.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	#[NoAdminRequired]
	public function assignReviewer(string $id, string $entryId): JSONResponse {
		return $this->assignments->assignReviewerFor(id: $id, entryId: $entryId, request: $this->request);
	}//end assignReviewer()

	/**
	 * Answer one entry: destroy it, keep it, or hand it to an e-Depot.
	 *
	 * POST /api/archival/destruction-lists/{id}/entries/{entryId}/decision
	 *
	 * 🔴 ONLY THE NAMED REVIEWER MAY ANSWER. The guard is here in the body and
	 * again in {@see DestructionReviewService::recordAnswer()}, because this
	 * endpoint is `#[NoAdminRequired]`: without a per-entry check any
	 * authenticated user could sign off any record's destruction, which is the
	 * IDOR shape ADR-005 rule 3 names. An entry nobody is accountable for is
	 * refused rather than thrown open to the first archivist, which is exactly
	 * the group-addressed approval this change replaces.
	 *
	 * @param string $id      The destruction list uuid.
	 * @param string $entryId The uuid of the record the entry is about.
	 *
	 * @return JSONResponse The recorded decision.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	#[NoAdminRequired]
	public function decideEntry(string $id, string $entryId): JSONResponse {
		return $this->reviewDesk->decideEntryFor(id: $id, entryId: $entryId, request: $this->request);
	}//end decideEntry()

	/**
	 * What is waiting on the person asking, across every list.
	 *
	 * GET /api/archival/reviews/pending
	 *
	 * Scoped to the caller by construction: it reads the session user id and
	 * asks for that reviewer's entries, so there is no id to tamper with.
	 *
	 * @return JSONResponse The caller's pending entries.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-conflicts-are-current-when-a-reviewer-reads-them
	 */
	#[NoAdminRequired]
	public function myPendingReviews(): JSONResponse {
		return $this->queue->pendingFor();
	}//end myPendingReviews()

	/**
	 * Recompute one record's archival nomination, on the record.
	 *
	 * POST /api/archival/objects/{id}/nomination/recompute
	 *
	 * 🔴 RECOMPUTING IS AN EXPLICIT ACT AND IT IS RECORDED. The selectielijst
	 * moves, and a nomination silently rederived against a newer list is a
	 * disposal date nobody can account for. So this asks for a reason, writes
	 * the actor and the reason into the record's nomination history, and leaves
	 * the previous nomination in that history rather than over it.
	 *
	 * @param string $id The record uuid.
	 *
	 * @return JSONResponse The nomination that was written.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	#[NoAdminRequired]
	public function recomputeNomination(string $id): JSONResponse {
		return $this->nominationDesk->recomputeFor(id: $id, reason: (string) $this->request->getParam('reason', ''));
	}//end recomputeNomination()

	/**
	 * Give one record its own selectielijst category and derive its nomination again.
	 *
	 * PUT /api/archival/objects/{id}/classification with `classification` (the
	 * selectielijst category, or null to remove an earlier assignment) and a
	 * required `reason`. Archivists and admins only. The category must match a
	 * selectielijst row; it wins over the record's own override property and the
	 * schema's category, and the act is written to the audit trail
	 * (openregister#2030).
	 *
	 * @param string $id The record uuid.
	 *
	 * @return JSONResponse 200 with the classification and nomination; 400, 403, 404 or 409 otherwise.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	#[NoAdminRequired]
	public function classify(string $id): JSONResponse {
		$reason = $this->request->getParam('reason');
		$textReason = null;
		if (is_string($reason) === true) {
			$textReason = $reason;
		}

		return $this->nominationDesk->classifyFor(
			id: $id,
			classification: $this->request->getParam('classification'),
			reason: $textReason
		);
	}//end classify()

	/**
	 * Log a failed archival write and answer it.
	 *
	 * A typed failure (unknown object, refused access, validation) answers
	 * through handleApiException() with its own status. Anything else is a
	 * 500 naming the action; the exception message goes to the server log
	 * only, never into the response body.
	 *
	 * @param string               $action  What failed, after "Failed to ".
	 * @param \Exception           $e       The failure.
	 * @param array<string, mixed> $context Log context between the line and the exception.
	 *
	 * @return JSONResponse The error response.
	 *
	 * @spec openspec/changes/apphost-settings-plane/specs/apphost-settings-plane/spec.md#requirement-exception-to-http-translation-consumable
	 */
	private function failedWrite(string $action, \Exception $e, array $context = []): JSONResponse {
		if ($this->exceptionStatus(e: $e) !== null) {
			return $this->handleApiException(e: $e, context: 'Failed to ' . $action);
		}

		$this->logger->error(
			message: '[ArchivalController] Failed to ' . $action,
			context: array_merge(['file' => __FILE__, 'line' => __LINE__], $context, ['exception' => $e->getMessage()])
		);

		return new JSONResponse(
			data: ['error' => 'Failed to ' . $action],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end failedWrite()

	/**
	 * The approval choice an approve request states: an action (default `approve_all`), excluded records and why.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return ApprovalChoice
	 */
	private function approvalChoiceOf(array $params): ApprovalChoice {
		return $this->destructionService->approvalChoice(
			action: ($params['action'] ?? 'approve_all'),
			excludedIds: ($params['excluded'] ?? []),
			exclusionReasons: ($params['exclusionReasons'] ?? [])
		);
	}//end approvalChoiceOf()

	/**
	 * Whether an approval was refused as the second one by the same archivist: the list still awaits a second.
	 *
	 * @param array<string, mixed> $result          The list after the approval.
	 * @param array<string, mixed> $destructionList The list before it.
	 *
	 * @return bool
	 */
	private static function isSecondApprovalBySameUser(array $result, array $destructionList): bool {
		return $result['status'] === $destructionList['status']
			&& $result['status'] === DestructionServiceInterface::STATUS_AWAITING_SECOND;
	}//end isSecondApprovalBySameUser()

}//end class
