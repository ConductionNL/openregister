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

use Closure;
use OCA\OpenRegister\Controller\Support\ControllerSession;
use OCA\OpenRegister\Controller\Support\ScopeCaller;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Service\Schemas\SchemaRefInRegister;
use OCA\OpenRegister\Service\Object\PermissionHandlerInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserManager;
use OCP\IUserSession;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Controller\Support\ScopesControllerServices;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\OpenRegister\Service\Object\ProvenanceRequest;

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
	public const ACTIONS = ['read', 'create', 'update', 'delete', 'list'];

	/**
	 * What an administrator is told about each action: held by bypass, not by rule.
	 *
	 * @var array<string, mixed>
	 */
	private const ADMIN_PROVENANCE = ['granted' => true, 'source' => 'admin', 'rule' => null, 'principal' => 'admin', 'role' => null];

	/**
	 * The user session.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * The group manager.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Register lookup.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registerMapper;

	/**
	 * Schema lookup.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemaMapper;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request Active HTTP request.
	 * @param ControllerSession $session Session, group manager and logger.
	 * @param ScopesControllerServices $services Register and schema lookups.
	 * @param PermissionHandlerInterface $permissionHandler RBAC evaluator that
	 *                                             owns the rule chain.
	 * @param IUserManager|null $userManager Finds the user a matrix preview is for.
	 */
	public function __construct(
		IRequest $request,
		private readonly ControllerSession $session,
		ScopesControllerServices $services,
		private readonly PermissionHandlerInterface $permissionHandler,
		private readonly ?IUserManager $userManager = null,
	) {
		$this->registerMapper = $services->registerMapper;
		$this->schemaMapper = $services->schemaMapper;
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);

		$this->userSession = $session->userSession;
		$this->groupManager = $session->groupManager;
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
	 * @spec openspec/changes/platform-provided-capabilities/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	public function index(?string $register = null, ?string $schema = null): JSONResponse {
		$user = $this->userSession->getUser();
		$userId = $user?->getUID();
		$groups = $this->groupsOf(user: $user);
		$isAdmin = AdministratorCheck::isAdministrator(groupManager: $this->groupManager, user: $user);

		$registers = $this->resolveRegisters(filter: $register);
		$schemas = $this->resolveSchemas(filter: $schema, within: $this->narrowedTo(filter: $register, registers: $registers));
		$scopes = $this->scopesFor(
			catalogue: ['registers' => $registers, 'schemas' => $schemas],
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
		$caller = $this->userSession->getUser();
		if ($caller === null || $this->groupManager->isAdmin($caller->getUID()) === false) {
			return new JSONResponse(['error' => 'Only an administrator can preview a rights matrix'], Http::STATUS_FORBIDDEN);
		}

		$target = null;
		if (trim($user) !== '') {
			$target = $this->userManager?->get(trim($user));
		}

		if ($target === null) {
			return new JSONResponse(['error' => 'User not found'], Http::STATUS_NOT_FOUND);
		}

		try {
			// Stays global: the matrix preview route names only the schema and the user.
			$schema = $this->schemaMapper->find($id);
		} catch (DoesNotExistException | MultipleObjectsReturnedException) {
			return new JSONResponse(['error' => 'Schema not found'], Http::STATUS_NOT_FOUND);
		}

		$preview = $this->permissionHandler->previewDepartmentMatrix($schema, $target);

		return new JSONResponse(['schema' => $schema->getId(), 'user' => $target->getUID()] + $preview);
	}//end matrixPreview()

	/**
	 * The caller's group ids; none for an unauthenticated caller.
	 *
	 * @param IUser|null $user The session user.
	 *
	 * @return array<int|string, string> The group ids.
	 */
	private function groupsOf(?IUser $user): array {
		if ($user === null) {
			return [];
		}

		return $this->groupManager->getUserGroupIds($user);
	}//end groupsOf()

	/**
	 * Every (register, schema) pair the caller holds at least one action on.
	 *
	 * @param array{registers: Register[], schemas: Schema[]} $catalogue The registers and schemas reported on.
	 * @param ScopeCaller                                     $caller    The caller probed.
	 *
	 * @return array<int, array<string, mixed>> The scope entries.
	 */
	private function scopesFor(array $catalogue, ScopeCaller $caller): array {
		$scopes = [];
		foreach ($catalogue['registers'] as $reg) {
			foreach ($catalogue['schemas'] as $sch) {
				$scope = $this->scopeFor(pair: ['register' => $reg, 'schema' => $sch], caller: $caller);
				if ($scope !== null) {
					$scopes[] = $scope;
				}
			}
		}

		return $scopes;
	}//end scopesFor()

	/**
	 * The scope entry for one pair, or null when the schema is not in the register or nothing is held.
	 *
	 * `actions` keeps its shape, exactly. Every feature gate in the fleet reads
	 * it as a list of strings, and provenance is added BESIDE it rather than
	 * inside it so none of them has to change to keep working.
	 *
	 * @param array{register: Register, schema: Schema} $pair   The register and the schema.
	 * @param ScopeCaller                              $caller The caller probed.
	 *
	 * @return array<string, mixed>|null The scope entry, or null.
	 */
	private function scopeFor(array $pair, ScopeCaller $caller): ?array {
		$register = $pair['register'];
		$schema = $pair['schema'];
		if (in_array($schema->getId(), ($register->getSchemas() ?? []), false) === false) {
			return null;
		}

		$actions = $this->collectActionsForUser(schema: $schema, caller: $caller);
		if ($actions === []) {
			return null;
		}

		return [
			'register' => $register->getSlug(),
			'schema' => $schema->getSlug(),
			'actions' => $actions,
			'provenance' => $this->provenanceFor(schema: $schema, caller: $caller),
		];
	}//end scopeFor()

	/**
	 * Resolve the registers in scope for the response.
	 *
	 * SECURITY: the multitenancy filter stays on, so the discovery endpoint
	 * cannot enumerate registers across tenants; only RBAC is bypassed because
	 * the body computes the per-caller permission verdict downstream.
	 *
	 * @param string|null $filter Optional register filter (id|uuid|slug).
	 *
	 * @return Register[] Registers that should be reported on.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 */
	private function resolveRegisters(?string $filter): array {
		if ($this->isFilter(filter: $filter) === true) {
			return $this->orNothing(read: fn (): array => [$this->registerMapper->find($filter, _rbac: false)]);
		}

		return $this->orNothing(read: fn (): array => $this->registerMapper->findAll(_rbac: false));

	}//end resolveRegisters()

	/**
	 * Resolve the schemas in scope for the response.
	 *
	 * SECURITY: see resolveRegisters() — multitenancy stays on.
	 *
	 * @param string|null   $filter Optional schema filter (id|uuid|slug).
	 * @param Register|null $within The register a register filter narrowed to; a slug is looked up inside it first.
	 *
	 * @return Schema[] Schemas that should be reported on.
	 *
	 * @spec openspec/changes/retrofit-2026-05-24-b-ctrl-misc/tasks.md#task-5
	 * @spec openspec/changes/register-scoped-schema-slug-resolution/specs/schema-slug-resolution/spec.md
	 */
	private function resolveSchemas(?string $filter, ?Register $within = null): array {
		if ($this->isFilter(filter: $filter) === true) {
			return $this->orNothing(
				read: fn (): array => [(new SchemaRefInRegister(schemas: $this->schemaMapper))->find(schemaRef: $filter, register: $within, _rbac: false)]
			);
		}

		return $this->orNothing(read: fn (): array => $this->schemaMapper->findAll(_rbac: false));

	}//end resolveSchemas()

	/**
	 * The one register a register filter narrowed the scopes to, or null.
	 *
	 * @param string|null $filter    The register filter.
	 * @param array       $registers What the filter resolved to.
	 *
	 * @return Register|null The register, or null without a filter.
	 *
	 * @spec openspec/changes/register-scoped-schema-slug-resolution/specs/schema-slug-resolution/spec.md
	 */
	private function narrowedTo(?string $filter, array $registers): ?Register {
		if ($this->isFilter(filter: $filter) === false || count($registers) !== 1) {
			return null;
		}

		$only = reset($registers);
		if (($only instanceof Register) === false) {
			return null;
		}

		return $only;
	}//end narrowedTo()

	/**
	 * Whether a narrowing filter was given.
	 *
	 * @param string|null $filter The filter.
	 *
	 * @return bool True for a non-empty filter.
	 */
	private function isFilter(?string $filter): bool {
		return $filter !== null && $filter !== '';
	}//end isFilter()

	/**
	 * Run a lookup, answering nothing when it fails.
	 *
	 * @param Closure(): array<int, mixed> $read The lookup.
	 *
	 * @return array<int, mixed> What it found, or an empty list.
	 */
	private function orNothing(Closure $read): array {
		try {
			return $read();
		} catch (\Throwable $e) {
			return [];
		}
	}//end orNothing()

	/**
	 * The rule behind each of this caller's answers on one schema.
	 *
	 * The verdict above says WHAT the caller may do. This says WHY, per action:
	 * the register default, the schema rule, the named role, the per-object
	 * grant, or the deny that removed it. A security officer asking "why can
	 * this person update this dossier" got a yes before, which answers a
	 * different question.
	 *
	 * An administrator holds everything by bypass, not by rule, and saying
	 * so is more useful than naming a rule that did not decide. A report
	 * that invented a rule here would send somebody looking for it.
	 *
	 * @param Schema      $schema Schema being reported on.
	 * @param ScopeCaller $caller The caller probed: active user (null = unauthenticated probe) and admin fact.
	 *
	 * @return array<string, array<string, mixed>> The provenance, keyed by action.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function provenanceFor(Schema $schema, ScopeCaller $caller): array {
		if ($caller->isAdmin === true) {
			return array_fill_keys(self::ACTIONS, self::ADMIN_PROVENANCE);
		}

		try {
			return $this->permissionHandler->provenanceFor(
				request: new ProvenanceRequest(schema: $schema, actions: self::ACTIONS, userId: $caller->userId, object: null)
			);
		} catch (\Throwable $e) {
			// The verdict above already answered. A provenance that throws must
			// not take the scope list with it: a client that cannot read WHY is
			// inconvenienced, one that cannot read WHAT is broken.
			return [];
		}
	}//end provenanceFor()

	/**
	 * Probe the permission chain for every canonical action.
	 *
	 * Admin callers short-circuit to the full action vocabulary, mirroring the
	 * admin-bypass branch in `PermissionHandlerInterface::hasPermission`.
	 *
	 * @param Schema      $schema Schema being evaluated.
	 * @param ScopeCaller $caller The caller probed: active user (null = unauthenticated probe) and admin fact.
	 *
	 * @return array<int, string> Permitted action vocabulary.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function collectActionsForUser(Schema $schema, ScopeCaller $caller): array {
		if ($caller->isAdmin === true) {
			return self::ACTIONS;
		}

		return $this->grantedActions(schema: $schema, userId: $caller->userId);
	}//end collectActionsForUser()

	/**
	 * The actions the RBAC chain grants on a schema, in vocabulary order; a failing probe grants nothing.
	 *
	 * @param Schema      $schema Schema being evaluated.
	 * @param string|null $userId Active user (null = unauthenticated probe).
	 *
	 * @return array<int, string> The granted actions.
	 */
	private function grantedActions(Schema $schema, ?string $userId): array {
		$granted = [];
		foreach (self::ACTIONS as $action) {
			try {
				// The owner and object stay at their null defaults: this is a schema-level probe.
				$allowed = $this->permissionHandler->hasPermission(
					ask: (new PermissionAsk(schema: $schema, action: $action))
						->askedBy(userId: $userId, objectOwner: null),
					_rbac: true
				);
			} catch (\Throwable $e) {
				$allowed = false;
			}

			if ($allowed === true) {
				$granted[] = $action;
			}
		}

		return $granted;
	}//end grantedActions()
}//end class
