<?php

/**
 * Who a flow is shared with: read it, replace it, and list what is shared with me.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Exception\FlowEditRefused;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Flow\FlowAccessInterface;
use OCA\OpenRegister\Service\Flow\FlowServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * `GET|PUT /api/flows/{id}/shares` and `GET /api/flows/shared-with-me`.
 *
 * Managing a share is owner-only (administrators keep their global access,
 * no organisation-admin path, design D8). A share grants read or run, never
 * edit. Every read goes through `FlowService::find()`, so a flow the caller
 * cannot see answers 404 exactly like one that does not exist.
 *
 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
 */
class FlowShareController extends Controller {

	/**
	 * The right reading flows takes.
	 *
	 * @var string
	 */
	private const READ_RIGHT = 'flow.read';

	/**
	 * Constructor.
	 *
	 * @param IRequest             $request The request.
	 * @param FlowServiceInterface $flows   Flow reads, visibility and the share writes.
	 * @param FlowAccessInterface  $access  The session and the flow rights.
	 */
	public function __construct(
		IRequest $request,
		private readonly FlowServiceInterface $flows,
		private readonly FlowAccessInterface $access,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Who a flow is shared with. Owner or administrator only.
	 *
	 * @param string $id The flow uuid.
	 *
	 * @return JSONResponse `{ owner, sharedWith }`, 403 or 404.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function shares(string $id): JSONResponse {
		$denied = $this->denyUnlessReader();
		if ($denied !== null) {
			return $denied;
		}

		try {
			$flow = $this->flows->find(uuid: $id);
			$this->flows->assertEditable(flow: $flow);
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'No such flow'], Http::STATUS_NOT_FOUND);
		} catch (FlowEditRefused $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		}

		return new JSONResponse(self::shareBody(flow: $flow));
	}//end shares()

	/**
	 * Replace who a flow is shared with. Owner or administrator only.
	 *
	 * The body is `{ sharedWith: [{type, id, permission}] }`. A malformed
	 * entry refuses the whole list (400) rather than storing a shorter one.
	 * Revoking is a PUT without that principal.
	 *
	 * @param string $id The flow uuid.
	 *
	 * @return JSONResponse `{ owner, sharedWith }`, 400, 403 or 404.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	#[NoAdminRequired]
	public function updateShares(string $id): JSONResponse {
		$denied = $this->denyUnlessReader();
		if ($denied !== null) {
			return $denied;
		}

		return $this->sharesUpdated(id: $id);
	}//end updateShares()

	/**
	 * Store the posted share list on the flow.
	 *
	 * @param string $id The flow uuid.
	 *
	 * @return JSONResponse `{ owner, sharedWith }`, 400, 403 or 404.
	 */
	private function sharesUpdated(string $id): JSONResponse {
		try {
			$flow = $this->flows->updateShares(uuid: $id, entries: $this->request->getParam('sharedWith'));
		} catch (DoesNotExistException $e) {
			return new JSONResponse(['error' => 'No such flow'], Http::STATUS_NOT_FOUND);
		} catch (FlowEditRefused $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_FORBIDDEN);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new JSONResponse(self::shareBody(flow: $flow));
	}//end sharesUpdated()

	/**
	 * The flows other people shared with the caller, with the permission each grants.
	 *
	 * @return JSONResponse `{ results, limit, offset }`.
	 *
	 * @spec openspec/changes/shared-credentials-and-flows/specs/flow-sharing/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function sharedWithMe(): JSONResponse {
		$denied = $this->denyUnlessReader();
		if ($denied !== null) {
			return $denied;
		}

		$limit  = min(200, max(1, (int)$this->request->getParam('limit', 100)));
		$offset = max(0, (int)$this->request->getParam('offset', 0));
		$flows  = $this->flows->sharedWithCaller(query: new ListQuery(limit: $limit, offset: $offset));

		return new JSONResponse(['results' => self::asRecipientSees(flows: $flows), 'limit' => $limit, 'offset' => $offset]);
	}//end sharedWithMe()

	/**
	 * The flows as a recipient sees them: the flow, not who else it is shared with.
	 *
	 * @param iterable<Flow> $flows The flows shared with the caller.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function asRecipientSees(iterable $flows): array {
		$results = [];
		foreach ($flows as $flow) {
			$json = $flow->jsonSerialize();
			unset($json['sharedWith']);
			$results[] = $json;
		}

		return $results;
	}//end asRecipientSees()

	/**
	 * A 401 without a session, a 403 without `flow.read`, else null.
	 *
	 * @return JSONResponse|null
	 */
	private function denyUnlessReader(): ?JSONResponse {
		$user = $this->access->currentUser();
		if ($user === null) {
			return new JSONResponse(['error' => 'Not signed in.'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->access->may(user: $user, action: self::READ_RIGHT) === false) {
			return new JSONResponse(['error' => sprintf('You do not have the "%s" right.', self::READ_RIGHT)], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end denyUnlessReader()

	/**
	 * The share answer: the owner and the list.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array{id: string|null, owner: string|null, sharedWith: array}
	 */
	private static function shareBody(Flow $flow): array {
		return ['id' => $flow->getUuid(), 'owner' => $flow->getOwner(), 'sharedWith' => ($flow->getSharedWith() ?? [])];
	}//end shareBody()
}//end class
