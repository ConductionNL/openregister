<?php

/**
 * Cancel a flow run that has not finished.
 *
 * A backfill that runs in slices is suspended between them, for as long as
 * it needs. This is how an operator ends one: the run is stopped, is not
 * resumed, and its end is published like any other.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\FlowRunControllerServices;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * `POST /api/flow-runs/{uuid}/cancel`.
 *
 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
 */
class FlowRunCancelController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request  The request.
	 * @param FlowRunControllerServices $services The run rows, who may run a flow, and the session.
	 */
	public function __construct(
		IRequest $request,
		private readonly FlowRunControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Cancel a queued or suspended run, or a running run nothing has touched for the stale window.
	 * Who may run the flow may cancel its run, the same guard a resume passes.
	 *
	 * @param string $uuid The run.
	 *
	 * @return JSONResponse The stopped run, a 404, a refusal of the flow, or a 409 for a run that is running or finished.
	 *
	 * @spec openspec/changes/flow-iteration-slices/specs/flow-iteration/spec.md
	 */
	#[NoAdminRequired]
	public function cancel(string $uuid): JSONResponse {
		$run = $this->cancellableBy(uuid: $uuid);
		if ($run instanceof JSONResponse) {
			return $run;
		}

		$cancelled = $this->services->runs->runner->cancel(run: $run, cancelledBy: $this->callerUid());
		if ($cancelled === null) {
			return new JSONResponse(
				['error' => 'Only a queued or suspended run, or a running run whose process is gone, can be cancelled; this one is ' . $run->getStatus() . '.'],
				Http::STATUS_CONFLICT
			);
		}

		return new JSONResponse($cancelled->jsonSerialize());
	}//end cancel()

	/**
	 * The run, when it exists and the caller may run its flow; otherwise the refusal.
	 *
	 * @param string $uuid The run.
	 *
	 * @return FlowRun|JSONResponse The run, a 404, or the flow's refusal.
	 */
	private function cancellableBy(string $uuid): FlowRun|JSONResponse {
		try {
			$run = $this->services->runs->mapper->findByUuid($uuid);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'No such run'], Http::STATUS_NOT_FOUND);
		}

		return ($this->services->access->guard->refusalUnlessRunnable(flowId: (string)$run->getFlowId()) ?? $run);
	}//end cancellableBy()

	/**
	 * Who is cancelling: the signed-in user, or `system` without one.
	 *
	 * @return string The user id.
	 */
	private function callerUid(): string {
		return (string)($this->services->platform->userSession->getUser()?->getUID() ?? 'system');
	}//end callerUid()
}//end class
