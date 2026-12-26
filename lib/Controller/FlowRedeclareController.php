<?php

/**
 * FlowRedeclareController: take over the runAs declaration of flows, one or many.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-runas-redeclare/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowRedeclaration;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Lets a caller with a live grant take over the runAs declaration of the flows they name.
 *
 * @spec openspec/changes/flow-runas-redeclare/specs/delegation-grants/spec.md
 */
class FlowRedeclareController extends Controller {

	/**
	 * The right that editing a flow needs.
	 */
	private const UPDATE_RIGHT = 'flow.update';

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request       The request.
	 * @param FlowServiceInterface $flows         Finds flows through the organisation scope.
	 * @param FlowRedeclaration    $redeclaration Does the takeover.
	 * @param FlowAccessInterface  $access        Who the caller is and which flow rights they hold.
	 */
	public function __construct(
		IRequest $request,
		private readonly FlowServiceInterface $flows,
		private readonly FlowRedeclaration $redeclaration,
		private readonly FlowAccessInterface $access,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Take over the runAs declaration of the named flows.
	 *
	 * Body: `{ flows: [uuid, ...] }`. Answers 200 with one entry per flow:
	 * `ok`, or `refused` with a reason, so one refusal never hides the others.
	 *
	 * @return JSONResponse `{ results: [{ flow, status, reason, detail }] }`, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Guarded per flow: each uuid is found through the
	 * organisation-scoped `find()` and checked with `assertEditable()`, and the
	 * new declarer is always the signed-in caller, never a name from the body.
	 *
	 * @spec openspec/changes/flow-runas-redeclare/specs/delegation-grants/spec.md
	 */
	#[NoAdminRequired]
	public function redeclare(): JSONResponse {
		$user = $this->access->currentUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in.'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->access->may(user: $user, action: self::UPDATE_RIGHT) === false) {
			return new JSONResponse(['error' => sprintf('You do not have the "%s" right.', self::UPDATE_RIGHT)], Http::STATUS_FORBIDDEN);
		}

		$uuids = $this->request->getParam('flows');
		if (is_array($uuids) === false || $uuids === []) {
			return new JSONResponse(['error' => 'Send {"flows": [uuid, ...]}.'], Http::STATUS_BAD_REQUEST);
		}

		$results = [];
		foreach (array_values(array_unique(array_map('strval', $uuids))) as $uuid) {
			$results[] = ['flow' => $uuid] + $this->redeclareOne(uuid: $uuid, caller: $user->getUID());
		}

		return new JSONResponse(['results' => $results]);
	}//end redeclare()

	/**
	 * Take over one flow, answering a refusal instead of throwing.
	 *
	 * @param string $uuid   The flow uuid.
	 * @param string $caller The signed-in user.
	 *
	 * @return array{status: string, reason: string|null, detail: string|null} The result.
	 */
	private function redeclareOne(string $uuid, string $caller): array {
		try {
			$flow = $this->flows->find(uuid: $uuid);
			$this->flows->assertEditable(flow: $flow);
		} catch (DoesNotExistException $e) {
			return ['status' => 'refused', 'reason' => 'not-found', 'detail' => 'No such flow.'];
		} catch (FlowEditRefused $e) {
			return ['status' => 'refused', 'reason' => 'not-editable', 'detail' => $e->getMessage()];
		}

		return $this->redeclaration->redeclare(flow: $flow, caller: $caller);
	}//end redeclareOne()
}//end class
