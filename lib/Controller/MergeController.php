<?php

/**
 * OpenRegister MergeController
 *
 * HTTP entry point for the RBAC-scoped MDM merge surface: preview, execute,
 * and reverse. Every method delegates entirely to
 * {@see \OCA\OpenRegister\Service\Merge\MergeService} — no merge logic lives
 * here. RBAC/tenant scoping comes from `ObjectService` inside the service
 * (the same posture as {@see DuplicateController} / {@see QualityController}):
 * a caller who cannot read/write the target objects gets a forbidden/not-found
 * response rather than a successful merge.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/mdm-merge-engine/tasks.md#5.1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\MergeControllerServices;
use OCA\OpenRegister\Kernel\Contracts\MergeInstruction;
use OCA\OpenRegister\Exception\MergeDecisionException;
use OCA\OpenRegister\Exception\MergeNotFullyReadableException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use RuntimeException;

class MergeController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param IRequest                $request  The current request.
	 * @param MergeControllerServices $services The controller's collaborators.
	 */
	public function __construct(
		IRequest $request,
		private readonly MergeControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Side-effect-free preview of a merge: projected survivor golden record,
	 * provenance and reversal deadline. No object, mergeOperation, or event
	 * is written.
	 *
	 * @return JSONResponse JSON response with the preview payload.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#5.1
	 */
	public function preview(): JSONResponse {
		$from = (string)$this->request->getParam('from', '');
		$into = (string)$this->request->getParam('into', '');

		try {
			$result = $this->services->mergeService->previewMerge(from: $from, into: $into);
		} catch (MergeNotFullyReadableException | NotAuthorizedException | RuntimeException $e) {
			return $this->refused(error: $e);
		}

		return new JSONResponse($result);
	}//end preview()

	/**
	 * Execute a merge atomically: relink source records, recompute the
	 * survivor, persist a `mergeOperation` audit row, and dispatch
	 * `ObjectsMergedEvent`.
	 *
	 * @return JSONResponse JSON response with the persisted `mergeOperation`.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#5.1
	 */
	public function execute(): JSONResponse {
		$decisions = $this->decisionsParam();
		try {
			$result = $this->services->mergeService->merge(
				instruction: $this->instruction(),
				decisions: $decisions
			);
		} catch (MergeDecisionException $e) {
			return self::decisionRefused(error: $e);
		} catch (MergeNotFullyReadableException | NotAuthorizedException | RuntimeException $e) {
			return $this->refused(error: $e);
		}

		return new JSONResponse($result);
	}//end execute()

	/**
	 * The merge the request asks for: from which object into which, why, and by whom.
	 *
	 * @return MergeInstruction
	 */
	private function instruction(): MergeInstruction {
		return new MergeInstruction(
			from: (string)$this->request->getParam('from', ''),
			into: (string)$this->request->getParam('into', ''),
			reason: (string)$this->request->getParam('reason', ''),
			mergedBy: ((string)($this->services->userSession->getUser()?->getUID() ?? ''))
		);
	}//end instruction()

	/**
	 * The caller's per-property decisions, or null when the request carries none.
	 *
	 * Absent, the merge behaves exactly as it did before decisions existed: the
	 * resolver's proposal applies and no payload property is rewritten.
	 *
	 * @return array|null
	 */
	private function decisionsParam(): ?array {
		$decisions = $this->request->getParam('decisions');
		if (is_array($decisions) === false) {
			return null;
		}

		return $decisions;
	}//end decisionsParam()

	/**
	 * The 422 answer for a decision map that does not describe the merge.
	 *
	 * 422, not 404 and not 403: the objects exist and the caller may merge
	 * them, but the map they approved does not describe the merge they were
	 * shown. Naming the properties is the whole value of the refusal; "invalid
	 * decision map" would leave a reviewer guessing which of twenty fields they
	 * missed.
	 *
	 * @param MergeDecisionException $error The refusal.
	 *
	 * @return JSONResponse
	 */
	private static function decisionRefused(MergeDecisionException $error): JSONResponse {
		return new JSONResponse(
			['error' => $error->getMessage(), 'properties' => $error->getProperties()],
			Http::STATUS_UNPROCESSABLE_ENTITY
		);
	}//end decisionRefused()

	/**
	 * Reverse a merge within its reversal window, restoring both objects
	 * from the snapshot and flipping the operation to `reversible: false`.
	 *
	 * @param string $id The `mergeOperation` uuid.
	 *
	 * @return JSONResponse JSON response with the updated `mergeOperation`.
	 *
	 * @NoAdminRequired
	 *
	 * @spec openspec/changes/mdm-merge-engine/tasks.md#5.1
	 */
	public function reverse(string $id): JSONResponse {
		$reversedBy = ((string)($this->services->userSession->getUser()?->getUID() ?? ''));

		try {
			$result = $this->services->mergeService->reverseMerge(mergeOperationId: $id, reversedBy: $reversedBy);
		} catch (NotAuthorizedException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (RuntimeException | DoesNotExistException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($result);
	}//end reverse()

	/**
	 * The answer to a preview or merge the service refused.
	 *
	 * A merge refused because the caller cannot read a restricted property is
	 * a permissions answer (403), not "not found": a 404 would send a handler
	 * looking for a missing record instead of the group they are not in. The
	 * properties travel with it; their values never do.
	 *
	 * @param MergeNotFullyReadableException|NotAuthorizedException|RuntimeException $error The refusal.
	 *
	 * @return JSONResponse 403 with the properties, 403, or 404 for a missing object.
	 */
	private function refused(MergeNotFullyReadableException|NotAuthorizedException|RuntimeException $error): JSONResponse {
		if ($error instanceof MergeNotFullyReadableException) {
			return new JSONResponse(
				['error' => $error->getMessage(), 'properties' => $error->getProperties()],
				Http::STATUS_FORBIDDEN
			);
		}

		if ($error instanceof NotAuthorizedException) {
			return new JSONResponse(['error' => $error->getMessage()], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse(['error' => $error->getMessage()], Http::STATUS_NOT_FOUND);
	}//end refused()
}//end class
