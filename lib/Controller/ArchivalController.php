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
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;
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
		$this->auditMapper = $services->mappers->auditMapper;
		$this->schemaMapper = $services->mappers->schemaMapper;
		$this->reviews = $services->decisions->reviews;
		$this->outcomes = $services->decisions->outcomes;
		$this->conflictRefresh = $services->decisions->conflictRefresh;
		$this->nominations = $services->nomination->nominations;
		$this->creator = $services->nomination->creator;
		$this->bindCollaborators(services: $services);
	}//end __construct()

	/**
	 * Take the object store, the decision services and the session collaborators.
	 *
	 * @param ArchivalControllerServices $services The archival controller services.
	 *
	 * @return void
	 */
	private function bindCollaborators(ArchivalControllerServices $services): void {
		$this->destructionService = $services->decisions->destructionService;
		$this->legalHoldService = $services->decisions->legalHoldService;
		$this->objectMapper = $services->mappers->objectMapper;
		$this->userSession = $services->session->userSession;
		$this->groupManager = $services->session->groupManager;
		$this->logger = $services->session->logger;
	}//end bindCollaborators()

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
		$refusal = $this->refuseListsRead(empty: ['results' => [], 'total' => 0]);
		if ($refusal !== null) {
			return $refusal;
		}

		// 🔴 THIS USED TO RETURN `results: []` AND A COMMENT SAYING A FULL
		// IMPLEMENTATION WOULD QUERY THE REGISTER. An empty list is what a
		// correctly configured instance with nothing to destroy also answers,
		// so a records officer had no way to tell the two apart, and neither
		// did anything built on top (refuseListsRead answers `configured: false`).
		$status = $this->request->getParam('status');

		return self::listsOverview(results: $this->listSummaries(status: $status), status: $status);
	}//end listDestructionLists()

	/**
	 * Why the destruction lists cannot be read: not an archivist, or no list register configured.
	 *
	 * @param array $empty The empty result an unconfigured instance answers.
	 *
	 * @return JSONResponse|null The refusal, or null when the lists can be read.
	 */
	private function refuseListsRead(array $empty): ?JSONResponse {
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		if ($this->lists->isConfigured() === false) {
			return $this->notConfigured(empty: $empty);
		}

		return null;
	}//end refuseListsRead()

	/**
	 * The overview answer: the summary rows and the filter they were read with.
	 *
	 * @param array<int, array> $results The summary rows.
	 * @param mixed             $status  The `status` query parameter.
	 *
	 * @return JSONResponse The overview.
	 */
	private static function listsOverview(array $results, mixed $status): JSONResponse {
		return new JSONResponse(
			data: [
				'results' => $results,
				'total' => count($results),
				'configured' => true,
				'filter' => $status,
			],
			statusCode: Http::STATUS_OK
		);
	}//end listsOverview()

	/**
	 * The overview rows of the lists a `status` query parameter asks for.
	 *
	 * @param mixed $status The query parameter.
	 *
	 * @return array<int, array> The summary rows.
	 */
	private function listSummaries(mixed $status): array {
		$results = [];
		foreach ($this->lists->findLists(statuses: $this->statusFilter(status: $status)) as $list) {
			$results[] = $this->listSummary(list: $list);
		}

		return $results;
	}//end listSummaries()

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
	 * One destruction list as its detail view reads it.
	 *
	 * @param ObjectEntity $list The destruction list object.
	 *
	 * @return array<string, mixed> The response data.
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
		$refusal = $this->requireArchivistWithReason(reason: $reason, missing: 'A reason for the rejection is required');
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
			return self::errorAnswer(error: 'registerId is required for a schema-wide legal hold', status: Http::STATUS_BAD_REQUEST);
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
		$refusal = $this->refuseListsRead(empty: ['results' => [], 'total' => 0, 'missing' => []]);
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
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		$uuids = $this->request->getParam('objects');
		if ($this->isCreateListBody(uuids: $uuids) === false) {
			return self::errorAnswer(
				error: sprintf('Send "objects" as a list of 1 to %d object uuids.', self::CREATE_LIST_LIMIT),
				status: Http::STATUS_BAD_REQUEST
			);
		}

		return $this->createListFor(uuids: array_values($uuids));
	}//end createDestructionList()

	/**
	 * Create a destruction list for the objects and answer what was made and refused.
	 *
	 * @param array<int, string> $uuids The object uuids.
	 *
	 * @return JSONResponse The created list, the refusal of every object, or 409 when nothing is configured.
	 */
	private function createListFor(array $uuids): JSONResponse {
		try {
			$created = $this->creator->createFor(uuids: $uuids);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(
				data: ['error' => $e->getMessage(), 'configured' => false],
				statusCode: Http::STATUS_CONFLICT
			);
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
			return self::noListCreated(refused: $created['refused']);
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
	 * The answer when every object was refused, so no list exists.
	 *
	 * @param array $refused The refused objects with their reasons.
	 *
	 * @return JSONResponse A 422 naming the refusals.
	 */
	private static function noListCreated(array $refused): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'None of the objects may be destroyed now, so no list was created.',
				'refused' => $refused,
			],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end noListCreated()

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
		$list = $this->archivistList(id: $id);
		if ($list instanceof JSONResponse) {
			return $list;
		}

		$reviewer = $this->request->getParam('reviewer');
		if ($reviewer !== null && is_string($reviewer) === false) {
			return self::errorAnswer(error: 'A reviewer is a user id, or null to unassign', status: Http::STATUS_BAD_REQUEST);
		}

		return $this->assignReviewerOn(
			target: new ArchivalReviewEntry(list: $list, entryId: $entryId, listData: $list->getObject()),
			reviewer: $reviewer
		);
	}//end assignReviewer()

	/**
	 * The destruction list an archivist asks for, or why it cannot be had.
	 *
	 * @param string $id The destruction list UUID.
	 *
	 * @return ObjectEntity|JSONResponse The list, or the refusal (not an archivist, or no such list).
	 */
	private function archivistList(string $id): ObjectEntity|JSONResponse {
		$authCheck = $this->checkArchivistRole();
		if ($authCheck !== null) {
			return $authCheck;
		}

		return ($this->lists->find(uuid: $id) ?? $this->listNotFound());
	}//end archivistList()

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
		$this->recordAudit(object: $target->list, action: 'archival.review_assigned', context: ['entry' => $entryId, 'reviewer' => $reviewer]);

		return $this->assignedAnswer(listData: $listData, entryId: $entryId);
	}//end assignReviewerOn()

	/**
	 * The answer to an assignment: the entry as it now stands and the entries still unassigned.
	 *
	 * @param array  $listData The list's data after the assignment.
	 * @param string $entryId  The record UUID the entry is about.
	 *
	 * @return JSONResponse The entry and the unassigned entries.
	 */
	private function assignedAnswer(array $listData, string $entryId): JSONResponse {
		return new JSONResponse(
			data: [
				'entry' => $this->reviews->entry(listData: $listData, entryUuid: $entryId),
				'unassignedEntries' => $this->reviews->unassignedEntries(listData: $listData),
			],
			statusCode: Http::STATUS_OK
		);
	}//end assignedAnswer()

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
		$refusal = $this->refusedEntry(read: $read, userId: $userId);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->recordDecision(
			target: new ArchivalReviewEntry(list: $read['list'], entryId: $entryId, listData: $read['listData']),
			userId: $userId
		);
	}//end decideEntry()

	/**
	 * Why a read entry cannot be answered by this user, if it cannot.
	 *
	 * @param array|JSONResponse $read   The entry as readEntry() returns it.
	 * @param string             $userId The answering user.
	 *
	 * @return JSONResponse|null The refusal, or null when the user may answer.
	 */
	private function refusedEntry(array|JSONResponse $read, string $userId): JSONResponse|null {
		if ($read instanceof JSONResponse) {
			return $read;
		}

		return $this->refuseAnswer(entry: $read['entry'], userId: $userId);
	}//end refusedEntry()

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
			[$list, $listData, $entry] = $this->loadEntry(id: $id, entryId: $entryId);
		} catch (Throwable $e) {
			return $this->unreadableList(id: $id, e: $e);
		}

		if ($list === null) {
			return $this->listNotFound();
		}

		if ($entry === null) {
			return self::errorAnswer(error: 'This destruction list has no entry for that record', status: Http::STATUS_NOT_FOUND);
		}

		return ['list' => $list, 'listData' => $listData, 'entry' => $entry];
	}//end readEntry()

	/**
	 * The list, its data and one entry, as stored; any of them may be missing.
	 *
	 * @param string $id      The destruction list UUID.
	 * @param string $entryId The record UUID the entry is about.
	 *
	 * @return array{0: ObjectEntity|null, 1: array, 2: array|null} The list, its data and the entry.
	 *
	 * @throws Throwable When the list cannot be read.
	 */
	private function loadEntry(string $id, string $entryId): array {
		$list = $this->lists->find(uuid: $id);
		$listData = (($list?->getObject()) ?? []);

		return [$list, $listData, $this->reviews->entry(listData: $listData, entryUuid: $entryId)];
	}//end loadEntry()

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
			return self::errorAnswer(error: 'This entry has no reviewer; assign one before it can be answered', status: Http::STATUS_CONFLICT);
		}

		if ($assigned !== $userId) {
			return self::errorAnswer(error: 'This entry is somebody else\'s to answer', status: Http::STATUS_FORBIDDEN);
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

		$answered = $this->answeredList(target: $target, answer: $answer);
		if ($answered instanceof JSONResponse) {
			return $answered;
		}

		$this->lists->save(list: $target->list, listData: $answered['listData']);
		$context = ['entry' => $target->entryId] + self::decisionContext(answer: $answer, overridden: $answered['overridden']);
		$this->recordAudit(object: $target->list, action: 'archival.review_decided', context: $context);

		return $this->decidedAnswer(listData: $answered['listData'], entryId: $target->entryId);
	}//end recordDecision()

	/**
	 * Carry out an answer once its link conflicts are settled.
	 *
	 * @param ArchivalReviewEntry  $target The list and the entry answered.
	 * @param ArchivalReviewAnswer $answer The reviewer's answer.
	 *
	 * @return array{listData: array, overridden: array}|JSONResponse The list's new data and the overridden conflicts, or the refusal.
	 */
	private function answeredList(ArchivalReviewEntry $target, ArchivalReviewAnswer $answer): array|JSONResponse {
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

		return ['listData' => $listData, 'overridden' => $overridden];
	}//end answeredList()

	/**
	 * The answer to a recorded decision: the decision just made and the entry as it now stands.
	 *
	 * @param array  $listData The list's data after the decision.
	 * @param string $entryId  The record UUID the entry is about.
	 *
	 * @return JSONResponse The decision and the entry.
	 */
	private function decidedAnswer(array $listData, string $entryId): JSONResponse {
		$decisions = ($listData['decisions'] ?? []);
		$decision = end($decisions);
		$entry = $this->reviews->entry(listData: $listData, entryUuid: $entryId);

		return new JSONResponse(data: ['decision' => $decision, 'entry' => $entry], statusCode: Http::STATUS_OK);
	}//end decidedAnswer()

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
			return self::unacknowledgedConflicts(e: $e);
		}
	}//end acknowledgedConflicts()

	/**
	 * The refusal of a destroy over link conflicts nobody acknowledged.
	 *
	 * @param LinkConflictsNotAcknowledgedException $e The refusal, with the conflicts.
	 *
	 * @return JSONResponse A 422 naming the conflicts.
	 */
	private static function unacknowledgedConflicts(LinkConflictsNotAcknowledgedException $e): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => $e->getMessage(),
				'linkConflicts' => $e->getConflicts(),
				'linkConflictsTruncated' => $e->isTruncated(),
			],
			statusCode: Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end unacknowledgedConflicts()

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
		$newDate = $this->newDateParam();

		if (in_array($answer, DestructionReviewServiceInterface::ANSWERS, true) === false) {
			$answers = implode(', ', DestructionReviewServiceInterface::ANSWERS);
			return self::errorAnswer(
				error: sprintf('"%s" is not a review answer; the answers are %s', $answer, $answers),
				status: Http::STATUS_BAD_REQUEST
			);
		}

		return new ArchivalReviewAnswer(answer: $answer, reason: $reason, newDate: $newDate, reviewer: $userId);
	}//end readAnswer()

	/**
	 * The new archiefactiedatum a postpone answer gives.
	 *
	 * @return string|null The date as sent, or null when none was sent.
	 */
	private function newDateParam(): ?string {
		$newDate = $this->request->getParam('newArchiefactiedatum');
		if ($newDate === null) {
			return null;
		}

		return (string)$newDate;
	}//end newDateParam()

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
			return $this->applyAnswer(target: $target, answer: $answer, overridden: $overridden);
		} catch (InvalidArgumentException $e) {
			return self::errorAnswer(error: $e->getMessage(), status: Http::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			$this->logger->error('[ArchivalController] Review answer could not be carried out: ' . $e->getMessage());
			return self::errorAnswer(error: $e->getMessage(), status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try
	}//end carryOutAnswer()

	/**
	 * Carry out a reviewer's answer and record it on the list.
	 *
	 * @param ArchivalReviewEntry  $target     The list and the entry answered.
	 * @param ArchivalReviewAnswer $answer     The reviewer's answer.
	 * @param array                $overridden The link conflicts a destroy overrides.
	 *
	 * @return array The list's data with the answer recorded.
	 *
	 * @throws InvalidArgumentException When the answer is not valid for the entry.
	 * @throws RuntimeException         When the outcome could not be carried out.
	 */
	private function applyAnswer(ArchivalReviewEntry $target, ArchivalReviewAnswer $answer, array $overridden): array {
		$given = $this->givenAnswer(answer: $answer);
		$transferRef = $this->outcomes->apply(entryUuid: $target->entryId, given: $given);

		return $this->reviews->recordAnswer(
			listData: $target->listData,
			entryUuid: $target->entryId,
			given: $given,
			transferRef: $transferRef,
			overriddenConflicts: $overridden
		);
	}//end applyAnswer()

	/**
	 * The review service's form of a reviewer's answer.
	 *
	 * @param ArchivalReviewAnswer $answer The answer as the request gave it.
	 *
	 * @return ReviewerAnswer The validated answer.
	 *
	 * @throws InvalidArgumentException When the answer is not valid.
	 */
	private function givenAnswer(ArchivalReviewAnswer $answer): ReviewerAnswer {
		return $this->reviews->reviewerAnswer(
			answer: $answer->answer,
			reason: $answer->reason,
			newDate: $answer->newDate,
			reviewer: $answer->reviewer
		);
	}//end givenAnswer()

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

		$pending = $this->withCurrentEntryConflicts(pending: $this->pendingReviewsOf(userId: $userId));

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
	 * Each pending row's link conflicts as they stand now, with the moment of the check.
	 *
	 * @param array<int, array> $pending The pending entries.
	 *
	 * @return array<int, array> The entries, refreshed when a refresh is wired.
	 */
	private function withCurrentEntryConflicts(array $pending): array {
		if ($this->conflictRefresh === null || $pending === []) {
			return $pending;
		}

		return $this->conflictRefresh->refresh(entries: $pending)['entries'];
	}//end withCurrentEntryConflicts()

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
			return self::errorAnswer(error: 'Recomputing a nomination is recorded, so a reason is required', status: Http::STATUS_BAD_REQUEST);
		}

		$subject = $this->nominationSubject(id: $id);
		if ($subject === null) {
			return self::errorAnswer(error: 'Record not found', status: Http::STATUS_NOT_FOUND);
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
		$classification = $this->request->getParam('classification');
		$refusal = $this->refuseClassification(classification: $classification);
		if ($refusal !== null) {
			return $refusal;
		}

		$subject = $this->nominationSubject(id: $id);
		if ($subject === null) {
			return self::errorAnswer(error: 'Record not found', status: Http::STATUS_NOT_FOUND);
		}

		$reason = trim((string) $this->textParam(name: 'reason'));
		return $this->reclassify(subject: $subject, category: self::categoryOf(classification: $classification), reason: $reason);
	}//end classify()

	/**
	 * Why a classification change is refused: not an archivist, no reason, or not a category.
	 *
	 * @param mixed $classification The `classification` parameter.
	 *
	 * @return JSONResponse|null The refusal, or null when the change may be made.
	 */
	private function refuseClassification(mixed $classification): ?JSONResponse {
		$refusal = $this->requireArchivistWithReason(
			reason: $this->textParam(name: 'reason'),
			missing: 'Changing a record\'s classification is recorded, so a reason is required'
		);
		if ($refusal !== null) {
			return $refusal;
		}

		if ($classification !== null && is_string($classification) === false) {
			return self::errorAnswer(error: 'The classification must be a selectielijst category (text) or null', status: Http::STATUS_BAD_REQUEST);
		}

		return null;
	}//end refuseClassification()

	/**
	 * The selectielijst category a `classification` parameter sets.
	 *
	 * @param string|null $classification The parameter.
	 *
	 * @return string|null The trimmed category, or null to clear it.
	 */
	private static function categoryOf(?string $classification): ?string {
		if ($classification === null || trim($classification) === '') {
			return null;
		}

		return trim($classification);
	}//end categoryOf()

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
		$request = new NominationRecompute(object: $subject->object, schema: $subject->schema, actor: $this->currentUserId(), reason: $reason);
		$nomination = $this->reclassifiedNomination(request: $request, category: $category);
		if ($nomination instanceof JSONResponse) {
			return $nomination;
		}

		$failure = $this->saveReclassified(subject: $subject);
		if ($failure !== null) {
			return $failure;
		}

		$context = ['classification' => $category] + self::nominationAuditContext(nomination: $nomination, reason: $reason);
		$this->recordAudit(object: $subject->object, action: 'archival.classification_changed', context: $context);

		return new JSONResponse(data: ['classification' => $category, 'nomination' => $nomination], statusCode: Http::STATUS_OK);
	}//end reclassify()

	/**
	 * The record's nomination under its new classification, or why it cannot be set.
	 *
	 * A schema that declares no archiving leaves the record's retention as it was.
	 *
	 * @param NominationRecompute $request  The record, its schema, the actor and the reason.
	 * @param string|null         $category The new category, or null to clear it.
	 *
	 * @return array|JSONResponse The nomination, or the refusal.
	 */
	private function reclassifiedNomination(NominationRecompute $request, ?string $category): array|JSONResponse {
		$before = $request->object->getRetention();
		try {
			$nomination = $this->nominations->reclassify(request: $request, classification: $category);
		} catch (ValidationException $e) {
			return self::errorAnswer(error: $e->getMessage(), status: Http::STATUS_BAD_REQUEST);
		}

		if (self::isNotApplicable(nomination: $nomination) === true) {
			$request->object->setRetention($before);
			return self::notClassifiable();
		}

		return $nomination;
	}//end reclassifiedNomination()

	/**
	 * The refusal to classify a record whose schema declares no archiving.
	 *
	 * @return JSONResponse A 409.
	 */
	private static function notClassifiable(): JSONResponse {
		return self::errorAnswer(
			error: 'This schema declares no archiving, so the record has no classification to set',
			status: Http::STATUS_CONFLICT
		);
	}//end notClassifiable()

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

		$this->recordAudit(
			object: $subject->object,
			action: 'archival.nomination_recomputed',
			context: self::nominationAuditContext(nomination: $nomination, reason: $reason)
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
	 * Record one archival event on an object's audit trail.
	 *
	 * @param ObjectEntity         $object  The list or record the event is about.
	 * @param string               $action  The audit action, e.g. `archival.review_assigned`.
	 * @param array<string, mixed> $context What the event carries.
	 *
	 * @return void
	 */
	private function recordAudit(ObjectEntity $object, string $action, array $context): void {
		$this->auditMapper->recordObjectEvent(event: new ObjectAuditEvent(object: $object, action: $action, context: $context));
	}//end recordAudit()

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
				return self::notNominatable(nomination: $nomination);
			}

			$this->objectMapper->update($subject->object);
		} catch (Throwable $e) {
			$this->logger->error('[ArchivalController] Could not recompute the nomination for ' . $subject->id . ': ' . $e->getMessage());
			return self::errorAnswer(error: 'The nomination could not be recomputed', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}//end try

		return $nomination;
	}//end recomputedNomination()

	/**
	 * The refusal to nominate a record whose schema declares no archiving, with the reason why.
	 *
	 * @param array $nomination The not-applicable nomination.
	 *
	 * @return JSONResponse A 409 naming the reason.
	 */
	private static function notNominatable(array $nomination): JSONResponse {
		return new JSONResponse(
			data: [
				'error' => 'This schema declares no archiving, so there is nothing to nominate',
				'reason' => ($nomination['unnominatableReason'] ?? null),
			],
			statusCode: Http::STATUS_CONFLICT
		);
	}//end notNominatable()
}//end class
