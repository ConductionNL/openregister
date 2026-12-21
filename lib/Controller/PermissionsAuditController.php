<?php

/**
 * PermissionsAuditController - reading the authorization model as written
 *
 * Split out of PermissionsController. That class held two different things: a
 * catalogue any signed-in caller may read, and three reports that disclose the
 * authorization model and are therefore admin-only. Two auth postures in one
 * controller is a shape that invites getting one of them wrong, and the split
 * also lets the admin gate live here rather than being paid for by an endpoint
 * that does not need it.
 *
 * These three report to admins only, which is what an authorization-model
 * auditor is. They used to carry `#[NoAdminRequired]` on the claim that they
 * "report only the rules of the registers and schemas the caller can already
 * resolve". They did not. Called without a filter they walk
 * `RegisterMapper::findAll()` / `SchemaMapper::findAll()` and report holders,
 * roles and deny principals for every register and schema in the organisation,
 * to any signed-in account.
 *
 * The scoping that sentence described cannot currently be honoured: entity RBAC
 * is opt-in (`rbac_entity_enforcement`, off by default and deliberately so),
 * and with it off `hasRbacPermission()` answers true for any authenticated
 * caller - so "the registers the caller can resolve" is every register in the
 * organisation. Rather than invent a per-caller policy the app cannot enforce,
 * these report to admins only. No UI calls them; the routes exist for operators.
 *
 * Admin-only is reached the way the rest of this app does it -
 * `#[NoAdminRequired]` plus an explicit gate - rather than by omitting the
 * attribute and letting SecurityMiddleware refuse. Both are admin-only; only
 * the framework path throws `NotAdminException` and hands back a differently
 * shaped 403 than every other route here, and these are documented operator
 * routes that somebody will eventually script against.
 *
 * If per-caller scoping is wanted later, the pattern is
 * `ScopesController::resolveRegisters()`: read with `_rbac: false`, keep
 * multitenancy ON, and compute the verdict per entity downstream.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Controller\Support\PermissionsAuditControllerServices;
use OCA\OpenRegister\Controller\Support\PermissionsAuditMatrixDownload;
use OCA\OpenRegister\Controller\Support\PermissionsDenyRuleReader;
use OCA\OpenRegister\Controller\Support\PermissionsRoleComparison;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Rbac\AdminGateInterface;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementModeInterface;
use OCA\OpenRegister\Service\Rbac\PermissionReportScopeInterface;
use OCA\OpenRegister\Service\Rbac\ScopeAuditInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;

/**
 * Admin-only reports over the authorization model.
 */
class PermissionsAuditController extends Controller {

	/**
	 * Compares the roles of one register.
	 *
	 * @var PermissionsRoleComparison
	 */
	private readonly PermissionsRoleComparison $roles;

	/**
	 * The staging switch, reported beside every rule.
	 *
	 * @var DenyEnforcementModeInterface
	 */
	private readonly DenyEnforcementModeInterface $enforcement;

	/**
	 * Reads the deny rules as written, for the preview.
	 *
	 * @var PermissionsDenyRuleReader
	 */
	private readonly PermissionsDenyRuleReader $denyRules;

	/**
	 * Resolves which registers and schemas a report covers.
	 *
	 * @var PermissionReportScopeInterface
	 */
	private readonly PermissionReportScopeInterface $scope;

	/**
	 * Assembles the per-rule audit.
	 *
	 * @var ScopeAuditInterface
	 */
	private readonly ScopeAuditInterface $audit;

	/**
	 * Answers whether the caller is an admin.
	 *
	 * @var AdminGateInterface
	 */
	private readonly AdminGateInterface $adminGate;

	/**
	 * Streams the authorisation matrix export.
	 *
	 * @var PermissionsAuditMatrixDownload
	 */
	private readonly PermissionsAuditMatrixDownload $matrixDownload;

	/**
	 * Constructor.
	 *
	 * @param IRequest       $request        Active HTTP request.
	 * @param PermissionsAuditControllerServices $services The permissions audit controller services.
	 */
	public function __construct(
		IRequest $request,
		PermissionsAuditControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->enforcement = $services->rules->enforcement;
		$this->scope = $services->rules->scope;
		$this->audit = $services->scope->audit;
		$this->adminGate = $services->scope->adminGate;
		$this->denyRules = new PermissionsDenyRuleReader(
			denyResolver: $services->rules->denyResolver,
			catalogue: $services->rules->catalogue,
			scope: $this->scope
		);
		$this->roles = new PermissionsRoleComparison(catalogue: $services->rules->catalogue);
		$this->matrixDownload = new PermissionsAuditMatrixDownload(
			matrix: $services->matrix,
			scope: $this->scope,
			enforcement: $this->enforcement
		);

	}//end __construct()

	/**
	 * What enforcement would refuse, read from the rules as written.
	 *
	 * Optional `register` and `schema` query parameters narrow the report the
	 * same way `GET /api/scopes` narrows its matrix.
	 *
	 * Each entry names where the rule lives, the verb it removes and the
	 * principal it names, which is exactly the triple an administrator needs to
	 * decide whether the rule says what they meant. A conditional rule is
	 * reported with its `match` clause, because "some rows" is a different
	 * promise from "every row" and the difference is invisible in a count.
	 *
	 * @param string|null $register Optional register filter (id|uuid|slug).
	 * @param string|null $schema   Optional schema filter (id|uuid|slug).
	 *
	 * @return JSONResponse The preview.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function denyPreview(?string $register = null, ?string $schema = null): JSONResponse {
		// Reading what enforcement would refuse is admin-only (see the class docblock).
		if ($this->adminGate->isAdmin() === false) {
			return $this->adminGate->refusal(doing: 'read the authorization model');
		}

		$rules = $this->denyRules->previewRules(register: $register, schema: $schema);

		return new JSONResponse(
			[
				'denyEnforcement' => $this->enforcement->current(),
				'enforcing' => $this->enforcement->enforces(),
				'ruleCount' => count($rules),
				'rules' => $rules,
			]
		);
	}//end denyPreview()

	/**
	 * The scope audit, per rule as well as per schema and per action.
	 *
	 * The audit answered per schema and per action before this: which groups
	 * hold `read` on `zaak`. That answer is a set of names with no rule behind
	 * it, so the reviewer who finds a group they did not expect has to go and
	 * discover WHERE it was granted, at four levels, and the finding is the
	 * expensive half of an access review.
	 *
	 * Each entry names the level the rule is written at, the role when it came
	 * through one, and whether the verb is in the catalogue at all. The denies
	 * are reported beside the grants rather than subtracted from them, with the
	 * enforcement mode, because below `enforcing` a deny has not started biting
	 * and a report that had already subtracted it would show a reviewer somebody
	 * as locked out while they are still working.
	 *
	 * @param string|null $register Optional register filter (id|uuid|slug).
	 * @param string|null $schema   Optional schema filter (id|uuid|slug).
	 *
	 * @return JSONResponse The audit.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function scopeAudit(?string $register = null, ?string $schema = null): JSONResponse {
		// The per-rule audit names holders and principals, so it is admin-only.
		if ($this->adminGate->isAdmin() === false) {
			return $this->adminGate->refusal(doing: 'read the authorization model');
		}

		$registers = $this->scope->registers(filter: $register);
		$rows = $this->audit->rows(
			registers: $registers,
			schemas: $this->scope->schemas(filter: $schema, within: $this->denyRules->narrowedTo(filter: $register, registers: $registers))
		);

		return new JSONResponse(
			['denyEnforcement' => $this->enforcement->current(), 'schemaCount' => count($rows), 'scopes' => $rows]
		);
	}//end scopeAudit()

	/**
	 * Two roles side by side against the catalogue.
	 *
	 * The auditor's small question, and the one a role editor cannot answer
	 * today: what can the senior behandelaar do that the behandelaar cannot.
	 * Reading two role definitions and diffing them by eye is how that gets
	 * answered now, and it is how a role quietly acquires a verb nobody meant it
	 * to have.
	 *
	 * Verbs are reported against the catalogue, so a role naming a verb no app
	 * declares shows up as undeclared rather than as a right.
	 *
	 * @param string      $register The register holding the role definitions.
	 * @param string|null $roles    Comma-separated role names; all of them when omitted.
	 *
	 * @return JSONResponse The comparison.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function compareRoles(string $register, ?string $roles = null): JSONResponse {
		// Comparing roles discloses the authorization model, so it is admin-only.
		if ($this->adminGate->isAdmin() === false) {
			return $this->adminGate->refusal(doing: 'read the authorization model');
		}

		$found = $this->scope->registers(filter: $register);
		if ($found === []) {
			return new JSONResponse(['error' => sprintf('No register named "%s".', $register)], 404);
		}

		return new JSONResponse(['register' => $register] + $this->roles->compare(register: $found[0], roles: $roles));
	}//end compareRoles()

	/**
	 * The full authorisation matrix, as CSV or JSON, with its provenance (REQ-RAH-001).
	 *
	 * Every group (`level=group`) or every user with their groups
	 * (`level=user`), against every register, schema and catalogue verb, with
	 * the rule that decided it. The rows are sealed with a count and a SHA-256
	 * before the first byte is sent, the seal is written as an administrative
	 * audit row, and the body is streamed.
	 *
	 * Administrator only twice over: the route carries no `#[NoAdminRequired]`,
	 * so the framework refuses everybody else first, and the gate below answers
	 * the same 403 shape as the other reports here should the attribute ever be
	 * added.
	 *
	 * @param string $format `csv` (default) or `json`.
	 * @param string $level  `group` (default) or `user`.
	 *
	 * @return Response The streamed export, or a JSON refusal.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	#[NoCSRFRequired]
	public function matrix(
		string $format = PermissionsAuditMatrixDownload::DEFAULT_FORMAT,
		string $level = PermissionsAuditMatrixDownload::DEFAULT_LEVEL
	): Response {
		if ($this->adminGate->isAdmin() === false) {
			return $this->adminGate->refusal(doing: 'export the authorisation matrix');
		}

		return $this->matrixDownload->respond(format: $format, level: $level);
	}//end matrix()

}//end class
