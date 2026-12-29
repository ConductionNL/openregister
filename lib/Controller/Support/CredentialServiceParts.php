<?php

/**
 * CredentialServiceParts — builds the credential controller's helpers that need no request.
 *
 * The credential controller hands each endpoint's work to a helper in this namespace.
 * This class builds the ones that read only the controller's services (the guard,
 * the provider listings and the shared-with-me listing); CredentialRequestParts builds
 * the ones bound to the request.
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

/**
 * Builds the credential controller's helpers that read only the controller's services.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialServiceParts {
	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The credential controller services.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly CredentialControllerServices $services,
	) {
	}//end __construct()

	/**
	 * The scope-aware management guard (D4).
	 *
	 * @return CredentialManagementGuard The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function guard(): CredentialManagementGuard {
		return new CredentialManagementGuard(services: $this->services);
	}//end guard()

	/**
	 * The provider listings the providers endpoint returns.
	 *
	 * @return CredentialProviderListings The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function providerListings(): CredentialProviderListings {
		return new CredentialProviderListings(services: $this->services);
	}//end providerListings()

	/**
	 * The credentials other users shared with the caller.
	 *
	 * @return CredentialsSharedWithCaller The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function sharedWithCaller(): CredentialsSharedWithCaller {
		return new CredentialsSharedWithCaller(services: $this->services);
	}//end sharedWithCaller()
}//end class
