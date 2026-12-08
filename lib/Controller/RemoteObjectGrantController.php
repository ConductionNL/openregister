<?php

/**
 * Remote object grants: the origin serves the object, the receiving instance lists it.
 *
 * Both halves run on every instance. On the ORIGIN, `GET /api/federated/grants/object`
 * answers the instance a `remote` grant was made to, identified by the OCM share
 * token in the `X-OpenRegister-Share-Token` header. On the RECEIVING instance,
 * `GET /api/shared-with-me/remote-objects` lists what was granted to the signed-in
 * user elsewhere, asking each origin with that token.
 *
 * Every refusal on the origin is the same 404 (unknown, revoked, expired, not a
 * remote grant, no read, object gone), so a token that stopped working says
 * nothing about why, and each refusal counts against the brute-force throttle.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Rbac\RemoteGrantObjectReader;
use OCA\OpenRegister\Service\Rbac\RemoteSharedObjects;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Remote object grant controller.
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
 */
class RemoteObjectGrantController extends Controller {

	/**
	 * Brute-force throttler action for refused share tokens.
	 *
	 * @var string
	 */
	public const THROTTLE_ACTION = 'openregister_remote_grant';

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request  The request.
	 * @param RemoteGrantObjectReader $origin   Serves an object to the holder of a remote grant's token.
	 * @param RemoteSharedObjects     $incoming Lists what other instances granted to the caller.
	 * @param IUserSession            $session  The signed-in caller, on the receiving side.
	 */
	public function __construct(
		IRequest $request,
		private readonly RemoteGrantObjectReader $origin,
		private readonly RemoteSharedObjects $incoming,
		private readonly IUserSession $session,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * GET /api/federated/grants/object
	 *
	 * The object a remote grant opens, for the instance holding the grant's share token.
	 *
	 * @return JSONResponse `{ object, permissions, grantee }`, or 404 for every refusal.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 120, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function object(): JSONResponse {
		$token = trim((string) $this->request->getHeader(RemoteSharedObjects::TOKEN_HEADER));
		$body  = $this->origin->read(token: $token);
		if ($body === null) {
			$response = new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
			$response->throttle(['action' => self::THROTTLE_ACTION]);
			return $response;
		}

		$response = new JSONResponse($body);
		$response->addHeader('Cache-Control', 'private, no-store');

		return $response;
	}//end object()

	/**
	 * GET /api/shared-with-me/remote-objects
	 *
	 * The objects other instances granted to the caller, each read from its origin.
	 *
	 * @return JSONResponse `{ results, total }`, 401 without a session.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$uid = $this->session->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$rows = $this->incoming->forUser(userId: $uid);

		return new JSONResponse(['results' => $rows, 'total' => count($rows)]);
	}//end index()

	/**
	 * GET /api/shared-with-me/remote-objects/{shareId}
	 *
	 * One object another instance granted to the caller, read from its origin.
	 *
	 * @param int $shareId The incoming share's id on this instance.
	 *
	 * @return JSONResponse The row, 401 without a session, 404 when not theirs or not served.
	 *
	 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md#requirement-a-remote-principal-reads-the-object-it-was-granted
	 */
	#[NoAdminRequired]
	public function show(int $shareId): JSONResponse {
		$uid = $this->session->getUser()?->getUID();
		if ($uid === null) {
			return new JSONResponse(['message' => 'Unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		$row = $this->incoming->one(userId: $uid, shareId: $shareId);
		if ($row === null) {
			return new JSONResponse(['message' => 'Not found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($row);
	}//end show()
}//end class
