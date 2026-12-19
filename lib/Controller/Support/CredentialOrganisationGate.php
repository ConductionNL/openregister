<?php

/**
 * CredentialOrganisationGate — the organisation-administrator gate on creating an organisation credential.
 *
 * An organisation-scoped credential names its organisation (or defaults to the caller's
 * active one) and may only be created by an administrator of it (design D4).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Resolves and gates the organisation an organisation credential belongs to.
 */
final class CredentialOrganisationGate {
	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The credential controller services.
	 * @param IRequest                     $request  The current request.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * Resolve + admin-gate the owning organisation for an organisation-scoped create.
	 *
	 * The `organisation` defaults to the caller's active organisation when omitted;
	 * the caller MUST be an administrator of it (or a Nextcloud admin) — design D4.
	 * This is the authz half of an organisation create and deliberately stays in the
	 * controller: the broker's mint takes the ALREADY-GATED organisation and trusts it.
	 *
	 * @param string $uid The current user's UID.
	 *
	 * @return string|JSONResponse The gated organisation UUID, or a static error response.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function gatedOrganisation(string $uid): string|JSONResponse {
		$organisation = $this->resolveOrganisation(requested: (string)$this->request->getParam('organisation', ''));
		if ($organisation === '') {
			return new JSONResponse(['message' => 'Invalid credential request'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->services->tokens->organisationService->isOrganisationAdmin($organisation, $uid) === false) {
			return new JSONResponse(['message' => 'Forbidden'], Http::STATUS_FORBIDDEN);
		}

		return $organisation;
	}//end gatedOrganisation()

	/**
	 * Resolve the owning organisation for a create, defaulting to the active one.
	 *
	 * @param string $requested The `organisation` body param (may be empty).
	 *
	 * @return string The organisation UUID, or '' when none can be resolved.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function resolveOrganisation(string $requested): string {
		$organisation = trim($requested);
		if ($organisation !== '') {
			return $organisation;
		}

		return (string)($this->services->tokens->organisationService->getActiveOrganisation()?->getUuid() ?? '');
	}//end resolveOrganisation()
}//end class
