<?php

/**
 * OpenRegister Scopes Controller
 *
 * Discovery endpoint for the user's effective RBAC scopes.
 *
 * Closes the rbac-scopes spec requirement "Scope Documentation and
 * Discovery API" — clients (frontend feature gates, OAuth2 token
 * exchange, downstream apps) call `GET /api/scopes` to learn which
 * (register, schema, action) tuples the current user is permitted to
 * perform without having to probe every endpoint.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\ScopeCaller;
use OCA\OpenRegister\Controller\Support\ScopeReport;
use OCA\OpenRegister\Controller\Support\ScopesControllerParts;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Discovery endpoint for the current user's effective RBAC scopes.
 */
class ScopesController extends Controller {

	/**
	 * The five canonical RBAC actions the spec defines.
	 *
	 * Kept as a class constant so the discovery payload, OAS scope
	 * generation, and permission probes all share the same vocabulary.
	 *
	 * @var array<int, string>
	 */
	public const ACTIONS = ScopeReport::ACTIONS;

	/**
	 * Builds the scope entries.
	 *
	 * @var ScopeReport
	 */
	private readonly ScopeReport $report;

	/**
	 * Session, group manager and logger.
	 *
	 * @var ControllerSession
	 */
	private readonly ControllerSession $session;

	/**
	 * RBAC evaluator that
	 *
	 * @var PermissionHandlerInterface
	 */
	private readonly PermissionHandlerInterface $permissionHandler;

	/**
	 * Finds the user a matrix preview is for.
	 *
	 * @var IUserManager|null
	 */
	private readonly ?IUserManager $userManager;

	/**
	 * Constructor.
	 *
	 * @param IRequest              $request  The HTTP request.
	 * @param ScopesControllerParts $services The controller's services.
	 */
	public function __construct(IRequest $request, ScopesControllerParts $services) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->session           = $services->session;
		$this->permissionHandler = $services->permissionHandler;
		$this->userManager       = $services->userManager;
		$this->report = $services->services->scopeReport(permissionHandler: $services->permissionHandler);
	}//end __construct()

	/**
	 * Return the current user's effective scopes.
	 *
	 * Optional `register` (id|uuid|slug) and `schema` (id|uuid|slug)
	 * query parameters narrow the response — useful for clients that
	 * already know which surface they're rendering and don't need the
	 * full matrix.
	 *
	 * Response shape:
	 *
	 *   {
	 *     "user": "alice"|null,            // null for unauthenticated callers
	 *     "isAdmin": false,
	 *     "groups": ["users", "hr"],
	 *     "scopes": [
	 *       {
	 *         "register": "decidesk",
	 *         "schema": "meeting",
	 *         "actions": ["read", "list"],
	 *         "provenance": {
	 *           "read": {"granted": true, "source": "role", "role": "behandelaar",
	 *                    "principal": "behandelaars", "rule": ["behandelaars"]},
	 *           "update": {"granted": false, "source": "deny",
	 *                      "deny": {"principal": "waarnemers", "rule": "waarnemers"}}
	 *         }
	 *       },
	 *       ...
	 *     ]
	 *   }
	 *
	 * `actions` keeps its shape: a list of strings, unchanged, so every feature
	 * gate reading it keeps working. `provenance` sits beside it and names the
	 * rule behind each answer, including the deny behind an absence, because an
	 * absence with no reason is the hardest thing in this layer to debug.
	 *
	 * While the deny is staged (D15) an action carries `stagedDeny`: it is
	 * granted today, and that is the rule that removes it when the switch moves.
	 *
	 * Admin callers receive every (register, schema) pair with all five
	 * actions populated — this matches the admin-bypass semantics in
	 * `PermissionHandlerInterface::hasPermission`.
	 *
	 * @param string|null $register Optional register filter (id|uuid|slug).
	 * @param string|null $schema Optional schema filter (id|uuid|slug).
	 *
	 * @return JSONResponse The effective-scope envelope.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	public function index(?string $register = null, ?string $schema = null): JSONResponse {
		$user = $this->session->userSession->getUser();
		$userId = $user?->getUID();
		$groups = [];
		if ($user !== null) {
			$groups = $this->session->groupManager->getUserGroupIds($user);
		}

		$isAdmin = AdministratorCheck::isAdministrator(groupManager: $this->session->groupManager, user: $user);

		$scopes = $this->report->scopes(
			filters: ['register' => $register, 'schema' => $schema],
			caller: new ScopeCaller(userId: $userId, isAdmin: $isAdmin)
		);

		return new JSONResponse(['user' => $userId, 'isAdmin' => $isAdmin, 'groups' => array_values($groups), 'scopes' => $scopes]);

	}//end index()

	/**
	 * Preview the scopes a schema's department matrix compiles to for one user.
	 *
	 * Administrators only: the answer names another user's departments. It
	 * runs the matrix compiler for that user and reads no objects.
	 *
	 * 200 `{schema, user, values, scopes}`; 403 for a caller who is not an
	 * administrator; 404 for an unknown schema or user. A matrix row the
	 * compiler cannot use compiles to nothing, as it does on the authorization
	 * path, so the preview shows exactly what enforcement will do.
	 *
	 * @param string $id   The schema (id|uuid|slug).
	 * @param string $user The user previewed.
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/changes/archive/2026-11-30-rbac-department-role-matrix/tasks.md
	 */
	public function matrixPreview(string $id, string $user = ''): JSONResponse {
		if ($this->callerIsAdmin() === false) {
			return new JSONResponse(['error' => 'Only an administrator can preview a rights matrix'], Http::STATUS_FORBIDDEN);
		}

		$target = $this->previewedUser(user: $user);
		if ($target === null) {
			return new JSONResponse(['error' => 'User not found'], Http::STATUS_NOT_FOUND);
		}

		$schema = $this->report->schema(id: $id);
		if ($schema === null) {
			return new JSONResponse(['error' => 'Schema not found'], Http::STATUS_NOT_FOUND);
		}

		$preview = $this->permissionHandler->previewDepartmentMatrix($schema, $target);

		return new JSONResponse(['schema' => $schema->getId(), 'user' => $target->getUID()] + $preview);
	}//end matrixPreview()

	/**
	 * Whether the signed-in caller is an administrator.
	 *
	 * @return bool False for an anonymous caller or a non-administrator.
	 */
	private function callerIsAdmin(): bool {
		$caller = $this->session->userSession->getUser();

		return $caller !== null && $this->session->groupManager->isAdmin($caller->getUID()) === true;
	}//end callerIsAdmin()

	/**
	 * The user a matrix preview is for, or null for a blank or unknown name.
	 *
	 * @param string $user The user id the caller asked for.
	 *
	 * @return IUser|null The user.
	 */
	private function previewedUser(string $user): ?IUser {
		if (trim($user) === '') {
			return null;
		}

		return $this->userManager?->get(trim($user));
	}//end previewedUser()
}//end class
