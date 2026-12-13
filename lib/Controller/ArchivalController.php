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
use OCA\OpenRegister\Controller\Support\ArchivalControllerServices;
use OCA\OpenRegister\Controller\Support\ArchivalNominationSubject;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewEntry;
use OCA\OpenRegister\Db\AuditTrail\ObjectAuditEvent;
use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef;
use OCA\OpenRegister\Service\HoldOrder;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Exception\ValidationException;
use OCA\OpenRegister\Service\Archival\ApprovalChoice;
use OCA\OpenRegister\Service\Archival\ApprovalRequest;
use OCA\OpenRegister\Service\Archival\ArchivalNominationServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionListConflictRefresh;
use OCA\OpenRegister\Service\Archival\DestructionListCreatorInterface;
use OCA\OpenRegister\Service\Archival\DestructionListRepositoryInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\Archival\DestructionServiceInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldServiceInterface;
use OCA\OpenRegister\Service\Archival\LinkConflictsNotAcknowledgedException;
use OCA\OpenRegister\Service\Archival\NominationRecompute;
use OCA\OpenRegister\Service\Archival\ReviewOutcomeServiceInterface;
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
use OCA\OpenRegister\Service\Archival\ReviewerAssignment;
use OCA\OpenRegister\Service\Archival\PendingReviewQuery;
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


	/**
	 * The archivist group name for authorization.
	 */
	private const ARCHIVIST_GROUP = 'archivaris';

	/**
	 * How many uuids one request to create a destruction list may carry.
	 */
	private const CREATE_LIST_LIMIT = 1000;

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
	 * Object mapper.
	 *
	 * @var MagicMapperInterface
	 */
	private MagicMapperInterface $objectMapper;

	/**
	 * User session.
	 *
	 * @var IUserSession
	 */
	private IUserSession $userSession;

	/**
	 * Group manager for role checking.
	 *
	 * @var IGroupManager
	 */
	private IGroupManager $groupManager;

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
	 * Assignment, sign-off and the decision history.
	 *
	 * @var DestructionReviewServiceInterface
	 */
	private readonly DestructionReviewServiceInterface $reviews;

	/**
	 * Carries an answer out against the record.
	 *
	 * @var ReviewOutcomeServiceInterface
	 */
	private readonly ReviewOutcomeServiceInterface $outcomes;

	/**
	 * Records who signed off what.
	 *
	 * @var AuditTrailMapperInterface
	 */
	private readonly AuditTrailMapperInterface $auditMapper;

	/**
	 * Derives and writes an archival nomination.
	 *
	 * @var ArchivalNominationServiceInterface
	 */
	private readonly ArchivalNominationServiceInterface $nominations;

	/**
	 * Loads the schema a nomination is derived from.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Creates a destruction list for the objects an app names.
	 *
	 * @var DestructionListCreatorInterface
	 */
	private readonly DestructionListCreatorInterface $creator;

	/**
	 * Recomputes the entries' link conflicts on a read; null when not wired.
	 *
	 * @var DestructionListConflictRefresh|null
	 */
	private readonly ?DestructionListConflictRefresh $conflictRefresh;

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
		$this->reviews = $services->decisions->reviews;
		$this->outcomes = $services->decisions->outcomes;
		$this->auditMapper = $services->mappers->auditMapper;
		$this->nominations = $services->nomination->nominations;
		$this->schemaMapper = $services->mappers->schemaMapper;
		$this->creator = $services->nomination->creator;
		$this->conflictRefresh = $services->decisions->conflictRefresh;
		$this->assignServices(services: $services);
	}//end __construct()

	/**
	 * Take the mutable collaborators from the services bundle.
	 *
	 * @param ArchivalControllerServices $services The archival controller services.
	 *
	 * @return void
	 */
	private function assignServices(ArchivalControllerServices $services): void {
		$this->destructionService = $services->decisions->destructionService;
		$this->legalHoldService = $services->decisions->legalHoldService;
		$this->objectMapper = $services->mappers->objectMapper;
		$this->userSession = $services->session->userSession;
		$this->groupManager = $services->session->groupManager;
		$this->logger = $services->session->logger;
	}//end assignServices()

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
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		// 🔴 THIS USED TO RETURN `results: []` AND A COMMENT SAYING A FULL
		// IMPLEMENTATION WOULD QUERY THE REGISTER. An empty list is what a
		// correctly configured instance with nothing to destroy also answers,
		// so a records officer had no way to tell the two apart, and neither
		// did anything built on top.
		if ($this->lists->isConfigured() === false) {
			return $this->notConfigured(empty: ['results' => [], 'total' => 0]);
		}

		return $this->listsAnswer(status: $this->request->getParam('status'));
	}//end listDestructionLists()

	/**
	 * The overview of the destruction lists in the status asked for, or in every status.
	 *
	 * @param mixed $status The `status` query parameter.
	 *
	 * @return JSONResponse
	 */
	private function listsAnswer(mixed $status): JSONResponse {
		$results = [];
		foreach ($this->lists->findLists(statuses: $this->statusFilter(status: $status)) as $list) {
			$results[] = $this->listSummary(list: $list);
		}

		return new JSONResponse(
			data: ['results' => $results, 'total' => count($results), 'configured' => true, 'filter' => $status],
			statusCode: Http::STATUS_OK
		);
	}//end listsAnswer()

	/**
	 * The statuses a `status` query parameter asks for.
	 *
	 * @param mixed $status The query parameter.
	 *
	 * @return array|null The one status, or null for every status.
	 */
	private function statusFilter(mixed $status): array|null {
		if (is_string($status) === true && $status !== '') {
			return [$status];
		}

		return null;
	}//end statusFilter()

	/**
	 * One destruction list as the overview lists it.
	 *
	 * @param ObjectEntity $list The destruction list object.
	 *
	 * @return array The summary row.
	 */
	private function listSummary(ObjectEntity $list): array {
		$listData = $list->getObject();
		$unassigned = $this->reviews->unassignedEntries(listData: $listData);

		return [
			'uuid' => $list->getUuid(),
			'status' => ($listData['status'] ?? null),
			'createdAt' => ($listData['createdAt'] ?? null),
			'createdBy' => ($listData['createdBy'] ?? null),
			'entryCount' => count($this->reviews->entries(listData: $listData)),
			'unassignedCount' => count($unassigned),
			'decisionCount' => count(($listData['decisions'] ?? [])),
		];
	}//end listSummary()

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
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		try {
			$list = $this->lists->find(uuid: $id);
			if ($list === null) {
				return $this->listNotFound();
			}

			return new JSONResponse(data: $this->listDetail(list: $list), statusCode: Http::STATUS_OK);
		} catch (Throwable $e) {
			return $this->unreadableList(id: $id, e: $e);
		}//end try
	}//end getDestructionList()

	/**
	 * One destruction list as its detail view reads it: serialised, with the unassigned
	 * entries named, the decisions and the entries' current link conflicts.
	 *
	 * @param ObjectEntity $list The destruction list object.
	 *
	 * @return array The detail.
	 */
	private function listDetail(ObjectEntity $list): array {
		$listData = $list->getObject();
		$serialised = $list->jsonSerialize();

		// The entries nobody is accountable for are NAMED, not counted. "3 of
		// 15 unassigned" says there is work to do and not which work, and the
		// whole point of a named reviewer is that the list can be chased.
		$serialised['unassignedEntries'] = $this->reviews->unassignedEntries(listData: $listData);
		$serialised['decisions'] = ($listData['decisions'] ?? []);

		return $this->withCurrentConflicts(serialised: $serialised, listData: $listData);
	}//end listDetail()

	/**
	 * The list as read, with its entries' link conflicts recomputed now.
	 *
	 * Not saved: the stored list keeps the conflicts it was made with, and the
	 * read says when it checked them (`linkConflictsCheckedAt`).
	 *
	 * @param array<string, mixed> $serialised The list as the response carries it.
	 * @param array<string, mixed> $listData   The list's stored data.
	 *
	 * @return array<string, mixed> The response data.
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-conflicts-are-current-when-a-reviewer-reads-them
	 */
	private function withCurrentConflicts(array $serialised, array $listData): array {
		if ($this->conflictRefresh === null) {
			return $serialised;
		}

		$fresh = $this->conflictRefresh->refresh(entries: $this->reviews->entries(listData: $listData));
		$serialised['objects'] = $fresh['entries'];
		$serialised['linkConflictCount'] = $fresh['count'];
		$serialised['linkConflictsCheckedAt'] = $fresh['checkedAt'];

		return $serialised;
	}//end withCurrentConflicts()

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
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		$params = $this->request->getParams();

		try {
			// No schema config requires dual approval yet.
			return $this->approveAndPersist(
				object: $this->objectMapper->find($id),
				request: new ApprovalRequest(choice: $this->approvalChoiceOf(params: $params), requiresDual: false, listUuid: $id)
			);
		} catch (\Exception $e) {
			return $this->failedWrite(action: 'approve destruction list', e: $e, context: ['id' => $id]);
		}//end try
	}//end approveDestructionList()

	/**
	 * Approve the list and write the approval back, unless it is a second approval by the same archivist.
	 *
	 * @param ObjectEntity    $object  The destruction list object.
	 * @param ApprovalRequest $request The approval choice, dual requirement and list uuid.
	 *
	 * @return JSONResponse The approved list, or 409 for a second approval by the same user.
	 */
	private function approveAndPersist(ObjectEntity $object, ApprovalRequest $request): JSONResponse {
		$destructionList = $object->getObject();
		$result = $this->destructionService->approveList(destructionList: $destructionList, request: $request);

		if (self::isSecondApprovalBySameUser(result: $result, destructionList: $destructionList) === true) {
			return self::errorAnswer(error: 'Second approval must be from a different archivist', status: Http::STATUS_CONFLICT);
		}

		// Persist the approval. Without this the recorded approval and the
		// `approved` status were returned to the caller but never written back,
		// so the list stayed `in_review` in storage and the execution job — which
		// reloads the list by uuid and requires status `approved` — refused to run
		// (openregister#393). RetentionController has always persisted here.
		$object->setObject($result);
		$this->objectMapper->update($object);

		return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
	}//end approveAndPersist()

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
		$refusal = $this->requireArchivistWithReason(reason: $reason, missing: 'A reason for the rejection is required');
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$destructionList = $this->objectMapper->find($id)->getObject();
			$result = $this->destructionService->rejectList($destructionList, $reason);

			return new JSONResponse(data: $result, statusCode: Http::STATUS_OK);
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
		$refusal = $this->requireArchivistWithReason(reason: $reason, missing: 'A reason for the legal hold is required');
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
			return self::errorAnswer(error: 'objectId or schemaId is required', status: Http::STATUS_BAD_REQUEST);
		}

		$object = $this->objectMapper->find($objectId);
		$result = $this->legalHoldService->placeHold($object, new HoldOrder(reason: $reason, ownerKey: $this->ownerKeyParam(params: $params)));

		return self::holdAnswer(message: 'Bewaarplicht geplaatst', result: $result);
	}//end placeLegalHold()

	/**
	 * The answer after a legal hold on one object was placed or released.
	 *
	 * @param string       $message The Dutch confirmation shown to the archivist.
	 * @param ObjectEntity $result  The object as saved.
	 *
	 * @return JSONResponse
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
			return self::errorAnswer(error: 'registerId is required for a schema-wide legal hold', status: Http::STATUS_BAD_REQUEST);
		}

		$this->legalHoldService->bulkPlaceHold(new RegisterSchemaRef(register: (int)$registerId, schema: (int)$params['schemaId']), $reason);

		return new JSONResponse(data: ['message' => 'Bulk bewaarplicht is ingepland als achtergrondtaak'], statusCode: Http::STATUS_ACCEPTED);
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
		$refusal = $this->requireArchivistWithReason(reason: $reason, missing: 'A reason for releasing the legal hold is required');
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
		$authCheck = $this->checkArchivistRole();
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
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		if ($this->lists->isConfigured() === false) {
			return $this->notConfigured(empty: ['results' => [], 'total' => 0, 'missing' => []]);
		}

		$found = $this->lists->findCertificates(listUuid: $this->listUuidParam());
		$data = ['results' => $found['results'], 'total' => count($found['results']), 'missing' => $found['missing'], 'configured' => true];

		return new JSONResponse(data: $data, statusCode: Http::STATUS_OK);
	}//end listCertificates()

	/**
	 * The `destructionList` query parameter, or null when it is absent or blank.
	 *
	 * @return string|null
	 */
	private function listUuidParam(): ?string {
		$listUuid = $this->request->getParam('destructionList');
		if (is_string($listUuid) === false || trim($listUuid) === '') {
			return null;
		}

		return $listUuid;
	}//end listUuidParam()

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
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		$uuids = $this->request->getParam('objects');
		if ($this->isCreateListBody(uuids: $uuids) === false) {
			$error = sprintf('Send "objects" as a list of 1 to %d object uuids.', self::CREATE_LIST_LIMIT);
			return self::errorAnswer(error: $error, status: Http::STATUS_BAD_REQUEST);
		}

		return $this->createListFor(uuids: array_values($uuids));
	}//end createDestructionList()

	/**
	 * Create the destruction list for the objects: 201, 422 when none may be destroyed, 409 when not configured.
	 *
	 * @param array<int, string> $uuids The object uuids.
	 *
	 * @return JSONResponse
	 */
	private function createListFor(array $uuids): JSONResponse {
		try {
			$created = $this->creator->createFor(uuids: $uuids);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage(), 'configured' => false], statusCode: Http::STATUS_CONFLICT);
		}

		return $this->createdListResponse(created: $created);
	}//end createListFor()

	/**
	 * Whether the posted `objects` is a list of 1 to CREATE_LIST_LIMIT non-blank uuids.
	 *
	 * @param mixed $uuids The posted `objects`.
	 *
	 * @return bool
	 */
	private function isCreateListBody(mixed $uuids): bool {
		if (is_array($uuids) === false || $uuids === [] || count($uuids) > self::CREATE_LIST_LIMIT) {
			return false;
		}

		return count(array_filter($uuids, static fn ($uuid): bool => is_string($uuid) === false || trim($uuid) === '')) === 0;
	}//end isCreateListBody()

	/**
	 * The answer to a list creation: 201 with the list, or 422 when nothing was eligible.
	 *
	 * @param array $created The creator's outcome: the list (or null) and the refusals.
	 *
	 * @return JSONResponse
	 */
	private function createdListResponse(array $created): JSONResponse {
		if ($created['list'] === null) {
			$error = 'None of the objects may be destroyed now, so no list was created.';
			return new JSONResponse(data: ['error' => $error, 'refused' => $created['refused']], statusCode: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse(
			data: [
				'uuid' => ($created['list']['uuid'] ?? null),
				'status' => ($created['list']['status'] ?? null),
				'entryCount' => count(($created['list']['objects'] ?? [])),
				'refused' => $created['refused'],
			],
			statusCode: Http::STATUS_CREATED
		);
	}//end createdListResponse()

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
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		$list = $this->lists->find(uuid: $id);
		if ($list === null) {
			return $this->listNotFound();
		}

		$reviewer = $this->request->getParam('reviewer');
		if ($reviewer !== null && is_string($reviewer) === false) {
			return new JSONResponse(
				data: ['error' => 'A reviewer is a user id, or null to unassign'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $this->assignReviewerOn(
			target: new ArchivalReviewEntry(list: $list, entryId: $entryId, listData: $list->getObject()),
			reviewer: $reviewer
		);
	}//end assignReviewer()

	/**
	 * Name the reviewer on the entry, save the list and record the act.
	 *
	 * @param ArchivalReviewEntry $target   The list and the entry to assign.
	 * @param string|null         $reviewer The reviewer's user id, or null to unassign.
	 *
	 * @return JSONResponse 200 with the entry, or 400 when the list holds no such entry.
	 */
	private function assignReviewerOn(ArchivalReviewEntry $target, string|null $reviewer): JSONResponse {
		$entryId = $target->entryId;

		try {
			$listData = $this->reviews->assignReviewer(
				listData: $target->listData,
				assignment: new ReviewerAssignment(entryUuid: $entryId, reviewer: $reviewer, assignedAt: new DateTimeImmutable())
			);
		} catch (InvalidArgumentException $e) {
			return self::errorAnswer(error: $e->getMessage(), status: Http::STATUS_BAD_REQUEST);
		}

		$this->lists->save(list: $target->list, listData: $listData);

		$this->auditMapper->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: $target->list,
				action: 'archival.review_assigned',
				context: ['entry' => $entryId, 'reviewer' => $reviewer]
			)
		);

		return new JSONResponse(
			data: [
				'entry' => $this->reviews->entry(listData: $listData, entryUuid: $entryId),
				'unassignedEntries' => $this->reviews->unassignedEntries(listData: $listData),
			],
			statusCode: Http::STATUS_OK
		);
	}//end assignReviewerOn()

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
		$userId = $this->currentUserId();
		if ($userId === null) {
			return $this->notAuthenticated();
		}

		$read = $this->readEntry(id: $id, entryId: $entryId);
		if ($read instanceof JSONResponse) {
			return $read;
		}

		$refusal = $this->refuseAnswer(entry: $read['entry'], userId: $userId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->recordDecision(
			target: new ArchivalReviewEntry(list: $read['list'], entryId: $entryId, listData: $read['listData']),
			userId: $userId
		);
	}//end decideEntry()

	/**
	 * Read the list and the entry an answer is about.
	 *
	 * @param string $id      The destruction list uuid.
	 * @param string $entryId The uuid of the record the entry is about.
	 *
	 * @return array|JSONResponse `{list, listData, entry}`, or 500 / 404.
	 */
	private function readEntry(string $id, string $entryId): array|JSONResponse {
		try {
			$list = $this->lists->find(uuid: $id);
			$listData = (($list?->getObject()) ?? []);
			$entry = $this->reviews->entry(listData: $listData, entryUuid: $entryId);
		} catch (Throwable $e) {
			return $this->unreadableList(id: $id, e: $e);
		}

		if ($list === null) {
			return $this->listNotFound();
		}

		if ($entry === null) {
			return new JSONResponse(
				data: ['error' => 'This destruction list has no entry for that record'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return ['list' => $list, 'listData' => $listData, 'entry' => $entry];
	}//end readEntry()

	/**
	 * Refuse an answer from anybody but the entry's named reviewer.
	 *
	 * An entry nobody is accountable for is refused rather than thrown open.
	 *
	 * @param array  $entry  The entry.
	 * @param string $userId The user answering.
	 *
	 * @return JSONResponse|null 409 / 403, or null when the answer is the reviewer's.
	 */
	private function refuseAnswer(array $entry, string $userId): JSONResponse|null {
		$assigned = ($entry['reviewer'] ?? null);
		if (is_string($assigned) === false || $assigned === '') {
			return new JSONResponse(
				data: ['error' => 'This entry has no reviewer; assign one before it can be answered'],
				statusCode: Http::STATUS_CONFLICT
			);
		}

		if ($assigned !== $userId) {
			return new JSONResponse(
				data: ['error' => 'This entry is somebody else\'s to answer'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end refuseAnswer()

	/**
	 * Apply the answer to the record, then write it into the decision history.
	 *
	 * In that order: a transfer whose list could not be made must not leave a
	 * history saying the record was handed over.
	 *
	 * @param ArchivalReviewEntry $target The list and the entry answered.
	 * @param string              $userId The reviewer answering.
	 *
	 * @return JSONResponse The recorded decision.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-destroying-over-a-conflict-needs-an-explicit-acknowledgement
	 */
	private function recordDecision(ArchivalReviewEntry $target, string $userId): JSONResponse {
		$answer = $this->readAnswer(userId: $userId);
		if ($answer instanceof JSONResponse) {
			return $answer;
		}

		// Before anything happens to the record: a destroy over a link
		// conflict is a stated decision, or it is refused.
		$overridden = $this->acknowledgedConflicts(target: $target, answer: $answer);
		if ($overridden instanceof JSONResponse) {
			return $overridden;
		}

		$listData = $this->carryOutAnswer(target: $target, answer: $answer, overridden: $overridden);
		if ($listData instanceof JSONResponse) {
			return $listData;
		}

		$this->lists->save(list: $target->list, listData: $listData);

		$decisions = ($listData['decisions'] ?? []);
		$decision = end($decisions);

		$this->auditMapper->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: $target->list,
				action: 'archival.review_decided',
				context: ['entry' => $target->entryId] + self::decisionContext(answer: $answer, overridden: $overridden)
			)
		);

		$entry = $this->reviews->entry(listData: $listData, entryUuid: $target->entryId);

		return new JSONResponse(data: ['decision' => $decision, 'entry' => $entry], statusCode: Http::STATUS_OK);
	}//end recordDecision()

	/**
	 * The link conflicts a destroy answer overrides, or 422 when they were not acknowledged.
	 *
	 * @param ArchivalReviewEntry  $target The list and the entry answered.
	 * @param ArchivalReviewAnswer $answer The reviewer's answer.
	 *
	 * @return array|JSONResponse The overridden conflicts (empty when none), or 422 listing them.
	 *
	 * @spec openspec/changes/retention-linked-destruction-conflict/specs/archival-destruction-workflow/spec.md#requirement-destroying-over-a-conflict-needs-an-explicit-acknowledgement
	 */
	private function acknowledgedConflicts(ArchivalReviewEntry $target, ArchivalReviewAnswer $answer): array|JSONResponse {
		$acknowledged = filter_var($this->request->getParam('acknowledgeConflicts', false), FILTER_VALIDATE_BOOLEAN);
		try {
			return $this->reviews->assertConflictsAcknowledged(
				entryUuid: $target->entryId,
				answer: $answer->answer,
				acknowledged: $acknowledged
			);
		} catch (LinkConflictsNotAcknowledgedException $e) {
			return new JSONResponse(
				data: [
					'error' => $e->getMessage(),
					'linkConflicts' => $e->getConflicts(),
					'linkConflictsTruncated' => $e->isTruncated(),
				],
				statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
			);
		}
	}//end acknowledgedConflicts()

	/**
	 * Read the reviewer's answer from the request and refuse one that is not an answer.
	 *
	 * @param string $userId The reviewer answering.
	 *
	 * @return ArchivalReviewAnswer|JSONResponse The answer, or 400 for an unknown answer.
	 */
	private function readAnswer(string $userId): ArchivalReviewAnswer|JSONResponse {
		$answer = (string)$this->request->getParam('answer', '');
		$reason = (string)$this->request->getParam('reason', '');
		$newDate = $this->request->getParam('newArchiefactiedatum');
		if ($newDate !== null) {
			$newDate = (string)$newDate;
		}

		if (in_array($answer, DestructionReviewServiceInterface::ANSWERS, true) === false) {
			return new JSONResponse(
				data: [
					'error' => sprintf(
						'"%s" is not a review answer; the answers are %s',
						$answer,
						implode(', ', DestructionReviewServiceInterface::ANSWERS)
					),
				],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return new ArchivalReviewAnswer(answer: $answer, reason: $reason, newDate: $newDate, reviewer: $userId);
	}//end readAnswer()

	/**
	 * Carry the answer out on the record, then write it into the list's data.
	 *
	 * @param ArchivalReviewEntry              $target     The list and the entry answered.
	 * @param ArchivalReviewAnswer             $answer     The reviewer's answer.
	 * @param array<int, array<string, mixed>> $overridden The link conflicts an acknowledged destroy overrides.
	 *
	 * @return array|JSONResponse The list data with the decision, or 400 / 500.
	 */
	private function carryOutAnswer(ArchivalReviewEntry $target, ArchivalReviewAnswer $answer, array $overridden = []): array|JSONResponse {
		try {
			$given = $this->reviews->reviewerAnswer(
				answer: $answer->answer,
				reason: $answer->reason,
				newDate: $answer->newDate,
				reviewer: $answer->reviewer
			);
			$transferRef = $this->outcomes->apply(entryUuid: $target->entryId, given: $given);

			return $this->reviews->recordAnswer(
				listData: $target->listData,
				entryUuid: $target->entryId,
				given: $given,
				transferRef: $transferRef,
				overriddenConflicts: $overridden
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(
				data: ['error' => $e->getMessage()],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		} catch (RuntimeException $e) {
			$this->logger->error('[ArchivalController] Review answer could not be carried out: ' . $e->getMessage());
			return new JSONResponse(
				data: ['error' => $e->getMessage()],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try
	}//end carryOutAnswer()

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
		$userId = $this->currentUserId();
		if ($userId === null) {
			return self::errorAnswer(error: 'Not authenticated', status: Http::STATUS_UNAUTHORIZED);
		}

		$pending = $this->pendingReviewsOf(userId: $userId);

		// Each row's link conflicts as they stand now, with the moment of the check.
		if ($this->conflictRefresh !== null && $pending !== []) {
			$pending = $this->conflictRefresh->refresh(entries: $pending)['entries'];
		}

		return new JSONResponse(
			data: [
				'reviewer' => $userId,
				'results' => $pending,
				'total' => count($pending),
			],
			statusCode: Http::STATUS_OK
		);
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
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		$reason = (string)$this->request->getParam('reason', '');
		if (trim($reason) === '') {
			return new JSONResponse(
				data: ['error' => 'Recomputing a nomination is recorded, so a reason is required'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		$subject = $this->nominationSubject(id: $id);
		if ($subject === null) {
			return new JSONResponse(
				data: ['error' => 'Record not found'],
				statusCode: Http::STATUS_NOT_FOUND
			);
		}

		return $this->recompute(subject: $subject, reason: $reason);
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
		$refusal = $this->requireArchivistWithReason(
			reason: $this->textParam(name: 'reason'),
			missing: 'Changing a record\'s classification is recorded, so a reason is required'
		);
		if ($refusal !== null) {
			return $refusal;
		}

		$classification = $this->request->getParam('classification');
		if ($classification !== null && is_string($classification) === false) {
			return new JSONResponse(
				data: ['error' => 'The classification must be a selectielijst category (text) or null'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		$subject = $this->nominationSubject(id: $id);
		if ($subject === null) {
			return new JSONResponse(data: ['error' => 'Record not found'], statusCode: Http::STATUS_NOT_FOUND);
		}

		$category = null;
		if ($classification !== null && trim($classification) !== '') {
			$category = trim($classification);
		}

		return $this->reclassify(subject: $subject, category: $category, reason: trim((string) $this->textParam(name: 'reason')));
	}//end classify()

	/**
	 * A request parameter as text, or null when it is absent or not text.
	 *
	 * @param string $name The parameter.
	 *
	 * @return string|null The value.
	 */
	private function textParam(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === false) {
			return null;
		}

		return $value;
	}//end textParam()

	/**
	 * Assign the category, persist the record and record the act.
	 *
	 * @param ArchivalNominationSubject $subject  The record and its schema.
	 * @param string|null               $category The category, or null to remove the assignment.
	 * @param string                    $reason   Why it changes.
	 *
	 * @return JSONResponse 200 with the classification and nomination, 400 for an unknown category, 409 for a schema that does not archive.
	 */
	private function reclassify(ArchivalNominationSubject $subject, ?string $category, string $reason): JSONResponse {
		$object = $subject->object;
		$before = $object->getRetention();
		$request = new NominationRecompute(object: $object, schema: $subject->schema, actor: $this->currentUserId(), reason: $reason);

		try {
			$nomination = $this->nominations->reclassify(request: $request, classification: $category);
		} catch (ValidationException $e) {
			return self::errorAnswer(error: $e->getMessage(), status: Http::STATUS_BAD_REQUEST);
		}

		if (self::isNotApplicable(nomination: $nomination) === true) {
			$object->setRetention($before);
			return self::errorAnswer(
				error: 'This schema declares no archiving, so the record has no classification to set',
				status: Http::STATUS_CONFLICT
			);
		}

		$failure = $this->saveReclassified(subject: $subject);
		if ($failure !== null) {
			return $failure;
		}

		$this->auditMapper->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: $object,
				action: 'archival.classification_changed',
				context: ['classification' => $category] + self::nominationAuditContext(nomination: $nomination, reason: $reason)
			)
		);

		return new JSONResponse(data: ['classification' => $category, 'nomination' => $nomination], statusCode: Http::STATUS_OK);
	}//end reclassify()

	/**
	 * Load the record and its schema, bypassing RBAC as the recompute always has.
	 *
	 * @param string $id The record uuid.
	 *
	 * @return ArchivalNominationSubject|null The record and its schema, or null when either does not load.
	 */
	private function nominationSubject(string $id): ArchivalNominationSubject|null {
		try {
			$object = $this->objectMapper->find($id, null, null, false, false, false);
			$schema = $this->schemaMapper->find(id: (string)$object->getSchema());
		} catch (Throwable $e) {
			return null;
		}

		return new ArchivalNominationSubject(id: $id, object: $object, schema: $schema);
	}//end nominationSubject()

	/**
	 * Rederive the nomination, persist the record and record the act.
	 *
	 * @param ArchivalNominationSubject $subject The record and its schema.
	 * @param string                    $reason  Why the nomination is recomputed.
	 *
	 * @return JSONResponse 200 with the nomination, 409 for a schema that does not archive, 500 on failure.
	 */
	private function recompute(ArchivalNominationSubject $subject, string $reason): JSONResponse {
		$nomination = $this->recomputedNomination(subject: $subject, reason: $reason);
		if ($nomination instanceof JSONResponse) {
			return $nomination;
		}

		$this->auditMapper->recordObjectEvent(
			event: new ObjectAuditEvent(
				object: $subject->object,
				action: 'archival.nomination_recomputed',
				context: self::nominationAuditContext(nomination: $nomination, reason: $reason)
			)
		);

		return new JSONResponse(data: ['nomination' => $nomination], statusCode: Http::STATUS_OK);
	}//end recompute()

	/**
	 * The 404 for a destruction list that does not exist.
	 *
	 * @return JSONResponse
	 */
	private function listNotFound(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Destruction list not found'],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end listNotFound()

	/**
	 * The 401 for a caller who is not signed in.
	 *
	 * @return JSONResponse
	 */
	private function notAuthenticated(): JSONResponse {
		return new JSONResponse(
			data: ['error' => 'Not authenticated'],
			statusCode: Http::STATUS_UNAUTHORIZED
		);
	}//end notAuthenticated()

	/**
	 * The answer of a listing while no destruction-list register and schema are configured.
	 *
	 * @param array<string,mixed> $empty The listing's empty fields, in the order the response lists them.
	 *
	 * @return JSONResponse A 200 saying the listing is not configured.
	 */
	private function notConfigured(array $empty): JSONResponse {
		return new JSONResponse(
			data: array_merge(
				$empty,
				[
					'configured' => false,
					'error' => 'No destruction list register and schema are configured',
				]
			),
			statusCode: Http::STATUS_OK
		);
	}//end notConfigured()

	/**
	 * The user id of whoever is asking, or null when nobody is signed in.
	 *
	 * @return string|null The user id.
	 */
	private function currentUserId(): ?string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end currentUserId()

	/**
	 * Check if the current user has the archivist role.
	 *
	 * @return JSONResponse|null Returns a 403 response if unauthorized, null if authorized.
	 *
	 * @spec openspec/specs/archival-destruction-workflow/spec.md
	 */
	private function checkArchivistRole(): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return $this->notAuthenticated();
		}

		// Check if user is in the archivaris group or is an admin.
		$isArchivist = $this->groupManager->isInGroup($user->getUID(), self::ARCHIVIST_GROUP);
		$isAdmin = $this->groupManager->isAdmin($user->getUID());

		if ($isArchivist === false && $isAdmin === false) {
			return new JSONResponse(
				data: ['error' => 'Insufficient rights: the archivist role is required'],
				statusCode: Http::STATUS_FORBIDDEN
			);
		}

		return null;
	}//end checkArchivistRole()

	/**
	 * Refuse a caller who is not an archivist, then a missing or blank reason.
	 *
	 * @param mixed  $reason  The reason as sent.
	 * @param string $missing The 400 message for a missing or blank reason.
	 *
	 * @return JSONResponse|null The refusal, or null when the request may proceed.
	 */
	private function requireArchivistWithReason(mixed $reason, string $missing): ?JSONResponse {
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		if ($reason === null || trim($reason) === '') {
			return new JSONResponse(data: ['error' => $missing], statusCode: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end requireArchivistWithReason()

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
	 * Log a destruction list that could not be read and answer 500.
	 *
	 * @param string    $id The destruction list uuid.
	 * @param Throwable $e  The failure.
	 *
	 * @return JSONResponse The 500 response.
	 */
	private function unreadableList(string $id, Throwable $e): JSONResponse {
		$this->logger->error('[ArchivalController] Could not read destruction list ' . $id . ': ' . $e->getMessage());

		return new JSONResponse(
			data: ['error' => 'Destruction list could not be read'],
			statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
		);
	}//end unreadableList()

	/**
	 * An error answer carrying one message.
	 *
	 * @param string $error  The message.
	 * @param int    $status The HTTP status.
	 *
	 * @return JSONResponse
	 */
	private static function errorAnswer(string $error, int $status): JSONResponse {
		return new JSONResponse(data: ['error' => $error], statusCode: $status);
	}//end errorAnswer()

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

	/**
	 * The audit context of a review answer; a destroy says how many link conflicts it overrode.
	 *
	 * @param ArchivalReviewAnswer $answer     The answer given.
	 * @param array<mixed>         $overridden The link conflicts a destroy overrides.
	 *
	 * @return array<string, mixed>
	 */
	private static function decisionContext(ArchivalReviewAnswer $answer, array $overridden): array {
		$context = [
			'answer' => $answer->answer,
			'reviewer' => $answer->reviewer,
		];
		// The other answers destroy nothing.
		if ($answer->answer === DestructionReviewServiceInterface::ANSWER_DESTROY) {
			$context['overriddenConflicts'] = count($overridden);
		}

		return $context;
	}//end decisionContext()

	/**
	 * The entries waiting for one reviewer, across every open destruction list.
	 *
	 * @param string $userId The reviewer.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function pendingReviewsOf(string $userId): array {
		$pending = [];
		foreach ($this->lists->findLists(statuses: DestructionListRepositoryInterface::OPEN_STATUSES) as $list) {
			$pending = array_merge(
				$pending,
				$this->reviews->pendingEntries(
					listData: ($list->getObject() ?? []),
					query: new PendingReviewQuery(listUuid: (string)$list->getUuid(), reviewer: $userId, waitingSince: null)
				)
			);
		}

		return $pending;
	}//end pendingReviewsOf()

	/**
	 * Whether a nomination says the schema declares no archiving.
	 *
	 * @param array<string, mixed> $nomination The nomination.
	 *
	 * @return bool
	 */
	private static function isNotApplicable(array $nomination): bool {
		return ($nomination['status'] ?? null) === ArchivalNominationServiceInterface::STATUS_NOT_APPLICABLE;
	}//end isNotApplicable()

	/**
	 * The audit context of a nomination change: its status, rule and the stated reason.
	 *
	 * @param array<string, mixed> $nomination The nomination.
	 * @param string               $reason     Why it changed.
	 *
	 * @return array<string, mixed>
	 */
	private static function nominationAuditContext(array $nomination, string $reason): array {
		return [
			'status' => ($nomination['status'] ?? null),
			'rule' => ($nomination['rule'] ?? null),
			'reason' => $reason,
		];
	}//end nominationAuditContext()

	/**
	 * Store a reclassified record; a 500 when it could not be stored.
	 *
	 * @param ArchivalNominationSubject $subject The record and its schema.
	 *
	 * @return JSONResponse|null
	 */
	private function saveReclassified(ArchivalNominationSubject $subject): ?JSONResponse {
		try {
			$this->objectMapper->update($subject->object);
		} catch (Throwable $e) {
			$this->logger->error('[ArchivalController] Could not change the classification of ' . $subject->id . ': ' . $e->getMessage());
			return self::errorAnswer(error: 'The classification could not be changed', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return null;
	}//end saveReclassified()

	/**
	 * Recompute and store a record's nomination; a 409 when the schema declares no archiving, a 500 on failure.
	 *
	 * @param ArchivalNominationSubject $subject The record and its schema.
	 * @param string                    $reason  Why it is recomputed.
	 *
	 * @return array<string, mixed>|JSONResponse
	 */
	private function recomputedNomination(ArchivalNominationSubject $subject, string $reason): array|JSONResponse {
		try {
			$nomination = $this->nominations->recompute(
				request: new NominationRecompute(object: $subject->object, schema: $subject->schema, actor: $this->currentUserId(), reason: $reason)
			);

			if (self::isNotApplicable(nomination: $nomination) === true) {
				// The reason names both places a declaration could have lived.
				// "Does not declare an archive block" was true of one of them
				// and sent readers to the schema editor while the answer sat in
				// the schema's `x-openregister-archival` annotation.
				return new JSONResponse(
					data: [
						'error' => 'This schema declares no archiving, so there is nothing to nominate',
						'reason' => ($nomination['unnominatableReason'] ?? null),
					],
					statusCode: Http::STATUS_CONFLICT
				);
			}

			$this->objectMapper->update($subject->object);
		} catch (Throwable $e) {
			$this->logger->error('[ArchivalController] Could not recompute the nomination for ' . $subject->id . ': ' . $e->getMessage());
			return self::errorAnswer(error: 'The nomination could not be recomputed', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

		return $nomination;
	}//end recomputedNomination()
}//end class
