<?php

/**
 * OpenRegister Transfer Controller
 *
 * Handles e-Depot transfer list operations. Serves the durable transfer
 * records persisted in the `edepot-transfers` system register (index/show)
 * and really dispatches an approved transfer to the queued execution path
 * (create) — the former placeholder responses + never-dispatched
 * `TransferExecutionJob` are the pre-existing stubs closed by
 * archival-transfer-hardening (OR-AD-2).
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/edepot-durable-retry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ComplianceJobHandlesInterface;
use OCA\OpenRegister\Controller\Support\TransferArchivist;
use OCA\OpenRegister\Controller\Support\TransferControllerServices;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Edepot\TransferListServiceInterface;
use OCA\OpenRegister\Service\Edepot\TransferRejection;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http;
use OCP\IRequest;

/**
 * Controller for e-Depot transfer operations.
 *
 * Provides endpoints for transfer list management: list, show, and initiate
 * (dispatch to the queued execution path) reading persisted transfer records.
 *
 * @psalm-suppress UnusedClass
 *
 * @spec openspec/specs/edepot-durable-retry/spec.md
 */
class TransferController extends Controller {
	/**
	 * The group whose members may approve a transfer list.
	 */
	public const ARCHIVIST_GROUP = TransferArchivist::GROUP;

	/**
	 * The services bundle, for the reads only some actions need.
	 *
	 * @var TransferControllerServices
	 */
	private readonly TransferControllerServices $services;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param TransferControllerServices $services The transfer controller services.
	 * @param TransferArchivist $archivist Names the caller, and tells an archivist or administrator from other users.
	 */
	public function __construct(
		IRequest $request,
		TransferControllerServices $services,
		private readonly TransferArchivist $archivist,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->services = $services;

	}//end __construct()

	/**
	 * List all durable transfer lists.
	 *
	 * @return JSONResponse The list of transfer lists.
	 *
	 * @spec openspec/specs/edepot-proof-of-transfer/spec.md
	 *   (Scenario: Index returns persisted transfer lists)
	 */
	#[NoCSRFRequired]
	public function index(): JSONResponse {
		$lists = $this->services->transferRecords->listTransferLists();

		return new JSONResponse(data: ['results' => $lists, 'total' => count($lists)]);
	}//end index()

	/**
	 * List the records that are due for transfer to the e-Depot today.
	 *
	 * GET /api/transfers/eligible. The records the daily transfer check would
	 * put on a new transfer list: appraised to keep permanently, archiefactiedatum
	 * passed, not transferred or destroyed, no active legal hold, and not on an
	 * active transfer list already. A read only; it creates no list. Each row
	 * names the record and its retention block, so an archivist can see what
	 * is waiting before the check runs.
	 *
	 * @return JSONResponse `{results: [{uuid, name, register, schema, retention}], total, available}`.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	#[NoCSRFRequired]
	public function eligible(): JSONResponse {
		$retention = $this->services->retention;
		$transferRun = $this->services->transferRun;
		if ($retention === null || $transferRun === null) {
			return new JSONResponse(data: ['results' => [], 'total' => 0, 'available' => false]);
		}

		$onActiveLists = $transferRun->getObjectsOnActiveTransferLists(
			activeTransferLists: $this->services->transferRecords->listTransferLists()
		);

		$results = [];
		foreach ($retention->findEligibleForTransfer(excludeUuids: $onActiveLists) as $object) {
			$results[] = self::eligibleRow(object: $object);
		}

		return new JSONResponse(data: ['results' => $results, 'total' => count($results), 'available' => true]);
	}//end eligible()

	/**
	 * One object eligible for transfer, as the list answers it.
	 *
	 * @param ObjectEntity $object The eligible object.
	 *
	 * @return array<string, mixed> Its uuid, name, register, schema and retention.
	 */
	private static function eligibleRow(ObjectEntity $object): array {
		return [
			'uuid'      => $object->getUuid(),
			'name'      => $object->getName(),
			'register'  => $object->getRegister(),
			'schema'    => $object->getSchema(),
			'retention' => ($object->getRetention() ?? []),
		];
	}//end eligibleRow()

	/**
	 * Get a specific durable transfer list.
	 *
	 * @param string $id The transfer list UUID.
	 *
	 * @return JSONResponse The transfer list data, or a 404.
	 *
	 * @spec openspec/specs/edepot-proof-of-transfer/spec.md
	 *   (Scenario: Show returns a persisted transfer list)
	 */
	#[NoCSRFRequired]
	public function show(string $id): JSONResponse {
		$list = $this->services->transferRecords->loadTransferList($id);
		if ($list === null) {
			return $this->notFound(id: $id);
		}

		return new JSONResponse(data: $list);
	}//end show()

	/**
	 * Approve a transfer list, and start its transfer.
	 *
	 * Open to an archivist (a member of the `archivaris` group) or an
	 * administrator; any other signed-in user gets 403. On approval three
	 * things happen together: the list is saved as `approved`, a
	 * `TransferExecutionJob` is queued to build the SIP and transmit it, and the
	 * audit trail gets an `archival.transfer_approved` entry on the list. An
	 * approved list therefore does not wait for a second action.
	 *
	 * @param string $id The transfer list uuid.
	 *
	 * @return JSONResponse The approved list, 403, 404, or 409 when it is not in review.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 *
	 * @auth any-user Guarded in this body: refuseNonArchivist()
	 *   answers 403 unless the caller is in the archivaris group or an administrator.
	 */
	#[NoAdminRequired]
	public function approve(string $id): JSONResponse {
		$refusal = $this->refuseNonArchivist();
		if ($refusal !== null) {
			return $refusal;
		}

		$response = $this->decide(id: $id, decision: ['approve' => true, 'reason' => '']);
		$list     = $response->getData();
		if ($response->getStatus() === Http::STATUS_OK && is_array($list) === true) {
			$this->startApprovedTransfer(list: $list);
		}

		return $response;
	}//end approve()

	/**
	 * Refuse a caller who is neither an archivist nor an administrator.
	 *
	 * Fails closed: without a group manager nobody passes.
	 *
	 * @return JSONResponse|null The 401 or 403, or null when the caller may approve.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	private function refuseNonArchivist(): ?JSONResponse {
		$uid = $this->archivist->uid();
		if ($uid === null) {
			return new JSONResponse(data: ['error' => 'Not signed in'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		if ($this->archivist->mayApprove(uid: $uid) === true) {
			return null;
		}

		return new JSONResponse(
			data: ['error' => 'Insufficient rights: the archivist role is required'],
			statusCode: Http::STATUS_FORBIDDEN
		);
	}//end refuseNonArchivist()

	/**
	 * Queue the execution of a list that was just approved, and audit the approval.
	 *
	 * @param array<string, mixed> $list The approved list as the service returned it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	private function startApprovedTransfer(array $list): void {
		$uuid = self::approvedUuid(list: $list);
		if ($uuid === '') {
			return;
		}

		$this->queueExecution(transferListUuid: $uuid);
		$this->services->transferRecords->recordApproval(
			uuid: $uuid,
			context: ['approvedBy' => ($list['approvalMetadata']['approvedBy'] ?? null), 'objectCount' => ($list['objectCount'] ?? null)]
		);
	}//end startApprovedTransfer()

	/**
	 * The uuid of a list that is approved, or an empty string for any other list.
	 *
	 * @param array<string, mixed> $list The list as the service returned it.
	 *
	 * @return string The uuid, or ''.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	private static function approvedUuid(array $list): string {
		if (($list['status'] ?? '') !== TransferListServiceInterface::STATUS_APPROVED) {
			return '';
		}

		return (string)($list['uuid'] ?? '');
	}//end approvedUuid()

	/**
	 * Reject a transfer list, with the reason the archivist gave.
	 *
	 * Unreachable for the same reason approve() was. A review that can only
	 * ever end in approval is not a review.
	 *
	 * @param string $id The transfer list uuid.
	 *
	 * @return JSONResponse The rejected list, 404, 400 without a reason, or 409.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function reject(string $id): JSONResponse {
		$reason = trim((string)($this->request->getParam('reason', '')));
		if ($reason === '') {
			return new JSONResponse(
				data: ['error' => 'A rejection needs a reason.'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return $this->decide(id: $id, decision: ['approve' => false, 'reason' => $reason]);
	}//end reject()

	/**
	 * Record an archivist's decision on a transfer list.
	 *
	 * Both decisions share their whole shape — load, refuse if absent, refuse
	 * if the status forbids it, stamp who decided — so they share an
	 * implementation rather than two that drift.
	 *
	 * The `InvalidArgumentException` the service raises is a REFUSAL, not a
	 * fault: it means the list is not in review, which is a state the caller
	 * can see and act on. It answers 409, never 500.
	 *
	 * @param string                                $id       The transfer list uuid.
	 * @param array{approve: bool, reason: string} $decision Whether this is an approval, and the rejection reason
	 *                                                       (ignored for an approval).
	 *
	 * @return JSONResponse The updated list, or the refusal.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	private function decide(string $id, array $decision): JSONResponse {
		$list = $this->services->transferRecords->loadTransferList($id);
		if ($list === null) {
			return $this->notFound(id: $id);
		}

		$decision['archivist'] = (string)($this->archivist->uid() ?? '');

		try {
			return new JSONResponse(data: $this->applyDecision(list: $list, decision: $decision));
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(data: ['error' => $e->getMessage(), 'reason' => 'wrong-status'], statusCode: Http::STATUS_CONFLICT);
		}
	}//end decide()

	/**
	 * Hand the decision to the transfer-list service.
	 *
	 * @param array<string, mixed>                                     $list     The transfer list.
	 * @param array{approve: bool, reason: string, archivist: string} $decision Whether this is an approval, the rejection
	 *                                                                          reason (ignored for an approval) and the uid deciding.
	 *
	 * @return array<string, mixed> The updated list.
	 *
	 * @throws InvalidArgumentException When the list is not in review.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-support-transfer-list-management
	 */
	private function applyDecision(array $list, array $decision): array {
		if ($decision['approve'] === true) {
			return $this->services->transferListService->approveTransferList(
				transferList: $list,
				archivistId: $decision['archivist']
			);
		}

		return $this->services->transferListService->reject(
			transferList: $list,
			rejection: new TransferRejection(archivistId: $decision['archivist'], reason: $decision['reason'])
		);
	}//end applyDecision()

	/**
	 * The 404 for a transfer list that does not exist.
	 *
	 * @param string $id The transfer list uuid.
	 *
	 * @return JSONResponse The 404 response.
	 */
	private function notFound(string $id): JSONResponse {
		return new JSONResponse(
			data: ['error' => "Transfer list '{$id}' not found"],
			statusCode: Http::STATUS_NOT_FOUND
		);
	}//end notFound()


	/**
	 * Initiate a transfer from an approved transfer list.
	 *
	 * Loads the persisted list, verifies it is `approved` (client error
	 * otherwise — no enqueue), and dispatches `TransferExecutionJob` with
	 * `{transferListId, attempt: 1}` (the WebhookDeliveryJob argument
	 * convention). Retry / backoff / escalation are the job's concern.
	 *
	 * @return JSONResponse The transfer initiation result.
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 *   (Scenario: Create dispatches an approved transfer)
	 *
	 * @auth admin-only Nextcloud's default posture: this method carries no NoAdminRequired, PublicPage or
	 *   AuthorizedAdminSetting attribute, so the security middleware refuses every non-administrator (403).
	 */
	public function create(): JSONResponse {
		try {
			return $this->dispatchTransfer();
		} catch (\Throwable $e) {
			$this->services->logger->error(
				message: '[TransferController] Failed to initiate transfer: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__]
			);
			return new JSONResponse(
				data: ['error' => 'Failed to initiate transfer.'],
				statusCode: Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try

	}//end create()

	/**
	 * Validate the requested list and queue its execution.
	 *
	 * @return JSONResponse 202 when queued, or the 400/404/409 refusal.
	 *
	 * @spec openspec/specs/edepot-durable-retry/spec.md
	 */
	private function dispatchTransfer(): JSONResponse {
		$params = $this->request->getParams();
		$transferListUuid = (string)($params['transferListUuid'] ?? '');

		if ($transferListUuid === '') {
			return new JSONResponse(
				data: ['error' => 'transferListUuid is required'],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		$list = $this->services->transferRecords->loadTransferList($transferListUuid);
		if ($list === null) {
			return $this->notFound(id: $transferListUuid);
		}

		return ($this->refuseUnapproved(list: $list) ?? $this->queueExecution(transferListUuid: $transferListUuid));
	}//end dispatchTransfer()

	/**
	 * Refuse a list that is not `approved`; nothing is queued for it.
	 *
	 * @param array<string, mixed> $list The transfer list.
	 *
	 * @return JSONResponse|null The 409, or null when the list is approved.
	 */
	private function refuseUnapproved(array $list): ?JSONResponse {
		$status = (string)($list['status'] ?? '');
		if ($status === TransferListServiceInterface::STATUS_APPROVED) {
			return null;
		}

		return new JSONResponse(
			data: [
				'error' => "Transfer list must be 'approved' to initiate; current status '{$status}'",
				'status' => $status,
			],
			statusCode: Http::STATUS_CONFLICT
		);
	}//end refuseUnapproved()

	/**
	 * Queue the execution job for an approved list, unless it is queued already.
	 *
	 * Approving a list queues its execution, and the row action that hands an
	 * approved list over still calls create(), so an execution already in the
	 * job list is not added again.
	 *
	 * @param string $transferListUuid The approved list.
	 *
	 * @return JSONResponse The 202 response.
	 *
	 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
	 */
	private function queueExecution(string $transferListUuid): JSONResponse {
		$argument = ['transferListId' => $transferListUuid, 'attempt' => 1];
		$message  = 'Transfer already queued for execution';
		if ($this->services->jobList->has(ComplianceJobHandlesInterface::TRANSFER_EXECUTION, $argument) === false) {
			$this->addExecution(argument: $argument);
			$message = 'Transfer queued for execution';
		}

		return new JSONResponse(
			data: ['message' => $message, 'transferListUuid' => $transferListUuid, 'status' => 'queued'],
			statusCode: Http::STATUS_ACCEPTED
		);
	}//end queueExecution()

	/**
	 * Add the execution job, and log it.
	 *
	 * @param array{transferListId: string, attempt: int} $argument The job argument.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
	 */
	private function addExecution(array $argument): void {
		$this->services->jobList->add(ComplianceJobHandlesInterface::TRANSFER_EXECUTION, $argument);
		$this->services->logger->info(
			message: '[TransferController] Dispatched transfer execution',
			context: ['file' => __FILE__, 'line' => __LINE__, 'transferListUuid' => $argument['transferListId']]
		);
	}//end addExecution()
}//end class
