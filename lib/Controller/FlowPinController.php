<?php

/**
 * FlowPinController: the pinned step output an author keeps on a flow's draft.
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
 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Replaces a flow's draft pins; the dry run walks with them.
 *
 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
 */
class FlowPinController extends Controller {

	/**
	 * The right that trying and pinning a flow need, as for the dry run.
	 */
	private const UPDATE_RIGHT = 'flow.update';

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request The request.
	 * @param FlowServiceInterface $flows   Finds the flow and stores its pins.
	 * @param FlowAccessInterface  $access  Who the caller is and which flow rights they hold.
	 */
	public function __construct(
		IRequest $request,
		private readonly FlowServiceInterface $flows,
		private readonly FlowAccessInterface $access,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Replace the pinned step output on the flow's draft.
	 *
	 * Body: `{ pins: { <step id>: [items] } }`; an empty map clears every pin.
	 * Refused without a session (401), without the `flow.update` right or for
	 * a flow the caller may not edit (403), for a malformed map or a step the
	 * flow does not have (400), and for a flow out of the caller's reach (404).
	 *
	 * @param string $id The flow uuid.
	 *
	 * @return JSONResponse `{ id, pins }`, or the refusal.
	 *
	 * @NoAdminRequired
	 *
	 * @no-admin-idor-exempt Guarded in the service: the flow is found through
	 * `FlowService::find()`, which is organisation-scoped, and written only
	 * after `assertEditable()`, so a flow the caller cannot see answers 404 and
	 * one they may not edit 403.
	 *
	 * @spec openspec/specs/flow-pins/spec.md#requirement-an-author-keeps-pinned-step-output-on-the-draft-req-pin-003
	 */
	#[NoAdminRequired]
	public function update(string $id): JSONResponse {
		return $this->accessRefusal() ?? $this->updatePins(id: $id);
	}//end update()

	/**
	 * Store the request's pins on the flow and answer them, or the refusal the service gave.
	 *
	 * @param string $id The flow UUID.
	 *
	 * @return JSONResponse
	 */
	private function updatePins(string $id): JSONResponse {
		try {
			$flow = $this->flows->updatePins(uuid: $id, pins: $this->request->getParam('pins'));
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'No such flow'], Http::STATUS_NOT_FOUND);
		} catch (FlowEditRefused $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(['id' => $flow->getUuid(), 'pins' => (object)($flow->getPins() ?? [])]);
	}//end updatePins()

	/**
	 * The 401 for a caller who is not signed in, the 403 for one without the update right, else null.
	 *
	 * @return JSONResponse|null
	 */
	private function accessRefusal(): ?JSONResponse {
		$user = $this->access->currentUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in.'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->access->may(user: $user, action: self::UPDATE_RIGHT) === false) {
			return new JSONResponse(['error' => sprintf('You do not have the "%s" right.', self::UPDATE_RIGHT)], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end accessRefusal()
}//end class
