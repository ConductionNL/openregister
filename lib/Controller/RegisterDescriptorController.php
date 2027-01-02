<?php

/**
 * RegisterDescriptorController — the register inventory over HTTP.
 *
 * Backs the admin panel that reports which app-declared registers landed on this
 * instance and re-imports one on demand. Both endpoints are administrator-only:
 * the inventory names every installed app and the state of its data model, and
 * the import rewrites schema definitions instance-wide.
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
 * @spec openspec/specs/register-descriptor-admin/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use OCA\OpenRegister\Service\ShippedRegister;
use OCA\OpenRegister\Controller\Support\AdministratorOnlyGate;
use OCA\OpenRegister\Kernel\Contracts\AdminSettingDelegation;
use OCA\OpenRegister\Kernel\Contracts\Configuration\RegisterDescriptorServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use OCA\OpenRegister\Controller\Support\RegisterDescriptorControllerServices;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;

/**
 * Serves the register-descriptor inventory and the forced re-import.
 */
class RegisterDescriptorController extends Controller {
	/**
	 * The inventory and importer.
	 *
	 * @var RegisterDescriptorServiceInterface
	 */
	private readonly RegisterDescriptorServiceInterface $descriptors;

	/**
	 * Resolves the caller.
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Answers whether they are an administrator.
	 *
	 * @var IGroupManager
	 */
	private readonly IGroupManager $groupManager;

	/**
	 * Constructor.
	 *
	 * @param IRequest                  $request     The current request.
	 * @param RegisterDescriptorControllerServices $services The services, bundled.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		RegisterDescriptorControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->descriptors = $services->descriptors;
		$this->userSession = $services->userSession;
		$this->groupManager = $services->groupManager;
	}//end __construct()

	/**
	 * Every register any installed app declares, and whether it landed.
	 *
	 * @return JSONResponse The inventory, or a refusal.
	 *
	 * 🔴 THE no-admin-required ANNOTATION IS DELIBERATELY ABSENT, and is not
	 * spelled here either — a docblock that writes the literal tag DECLARES it,
	 * so a comment explaining its absence would restore exactly the mismatch it
	 * describes. (Learned the hard way: a comment about removing `@covers` was
	 * parsed as `@covers` and reddened six CI cells.)
	 *
	 * The body calls requireAdmin(), and an annotation saying the opposite is not
	 * a harmless disagreement: it is how an endpoint comes to be reachable by
	 * everyone while its code reads as guarded. With the tag absent, Nextcloud's
	 * middleware requires an administrator before the controller runs, and
	 * requireAdmin() then answers a proper JSON 403 rather than a middleware
	 * redirect. Two agreeing layers, not one cancelling the other.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	public function index(): JSONResponse {
		return ($this->requireAdmin() ?? new JSONResponse(data: $this->inventoryPayload()));
	}//end index()

	/**
	 * The inventory rows with their total and how many are absent, behind or incomplete.
	 *
	 * @return array{results: array<int, array<string, string|null>>, total: int, absent: int, behind: int, incomplete: int} The payload.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	private function inventoryPayload(): array {
		$rows   = $this->descriptors->inventory();
		$states = array_column($rows, 'state');

		return [
			'results' => $rows,
			'total'   => count($rows),
			'absent'  => count(array_keys($states, RegisterDescriptorServiceInterface::STATE_ABSENT, true)),
			'behind'  => count(array_keys($states, RegisterDescriptorServiceInterface::STATE_BEHIND, true)),
			'incomplete' => count(array_keys($states, RegisterDescriptorServiceInterface::STATE_INCOMPLETE, true)),
		];
	}//end inventoryPayload()

	/**
	 * Force a re-import of one app's descriptor for one register slug.
	 *
	 * The outcome is the response body, not a log line. An operation an
	 * administrator just triggered that reports nothing is indistinguishable
	 * from one that did nothing.
	 *
	 * @param string $appId The app that ships the descriptor.
	 * @param string $slug  The register slug within it.
	 *
	 * @return JSONResponse The outcome, or a refusal.
	 *
	 * The no-admin-required tag is absent here too — see index() for why it is
	 * not spelled out. This endpoint rewrites schema definitions instance-wide,
	 * so the mismatch would have cost more here.
	 *
	 * 🔴 AND CSRF STAYS ON. The obvious way to satisfy gate-5's "declare an auth
	 * posture" is a no-CSRF tag, which index() already carries as a GET. Reaching
	 * for it here would disable CSRF protection on a state-changing POST to buy a
	 * green gate — the panel posts through axios with Nextcloud's request token,
	 * so it needs nothing of the sort. `AuthorizedAdminSetting` declares the
	 * posture the body actually enforces, which is what both gates are asking
	 * for. Bound to the OpenRegisterAdmin panel this endpoint serves, by its
	 * delegation id.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	#[AuthorizedAdminSetting(settings: AdminSettingDelegation::OPEN_REGISTER_ADMIN)]
	public function import(string $appId, string $slug): JSONResponse {
		return ($this->requireAdmin() ?? $this->reimport(appId: $appId, slug: $slug));
	}//end import()

	/**
	 * Re-import one descriptor and answer its outcome; 422 when it failed.
	 *
	 * @param string $appId The app that ships the descriptor.
	 * @param string $slug  The register slug within it.
	 *
	 * @return JSONResponse The outcome.
	 *
	 * @spec openspec/specs/register-descriptor-admin/spec.md
	 */
	private function reimport(string $appId, string $slug): JSONResponse {
		$result = $this->descriptors->reimportShipped(
			register: new ShippedRegister(appId: $appId, slug: $slug),
			via: 'admin settings: Register descriptors'
		);
		if ($result['outcome'] === 'failed') {
			return new JSONResponse(data: $result, statusCode: 422);
		}

		return new JSONResponse(data: $result);
	}//end reimport()

	/**
	 * Refuse a caller who is not an administrator.
	 *
	 * @return JSONResponse|null A refusal, or null when the caller may proceed.
	 */
	private function requireAdmin(): ?JSONResponse {
		$gate = new AdministratorOnlyGate(userSession: $this->userSession, groupManager: $this->groupManager);

		return $gate->refusal(forbidden: 'Forbidden: register descriptors are admin-only');
	}//end requireAdmin()
}//end class
