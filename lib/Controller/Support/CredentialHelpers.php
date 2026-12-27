<?php

/**
 * OpenRegister Credential Helpers
 *
 * Builds the per-request helpers CredentialController delegates its endpoints to.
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

use OCP\IRequest;

/**
 * Builds the helpers of the credential endpoints for one request.
 *
 * Every accessor returns a fresh helper bound to the controller's services
 * and the current request, exactly as the controller built them itself before.
 * Keeping the construction here keeps the controller's coupling to the HTTP
 * surface and this one collaborator.
 *
 * @spec openspec/specs/credential-broker/spec.md
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) One accessor per helper the controller's endpoints use; splitting
 *                                               them would move the coupling back into the controller.
 */
final class CredentialHelpers {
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
	 * The scope-aware guard for managing one credential.
	 *
	 * @return CredentialManagementGuard The guard.
	 */
	public function guard(): CredentialManagementGuard {
		return new CredentialManagementGuard(services: $this->services);
	}//end guard()

	/**
	 * The helper that creates credentials and reads the requested scope.
	 *
	 * @return CredentialMints The mint helper.
	 */
	public function mints(): CredentialMints {
		return new CredentialMints(services: $this->services, request: $this->request);
	}//end mints()

	/**
	 * The helper that writes credential data, such as its shares.
	 *
	 * @return CredentialDataWrites The data-write helper.
	 */
	public function dataWrites(): CredentialDataWrites {
		return new CredentialDataWrites(services: $this->services, request: $this->request);
	}//end dataWrites()

	/**
	 * The helper that updates a credential's metadata and secret.
	 *
	 * @return CredentialUpdates The update helper.
	 */
	public function updates(): CredentialUpdates {
		return new CredentialUpdates(services: $this->services, request: $this->request);
	}//end updates()

	/**
	 * The helper that performs brokered calls.
	 *
	 * @return CredentialBrokerCalls The broker-call helper.
	 */
	public function brokerCalls(): CredentialBrokerCalls {
		return new CredentialBrokerCalls(services: $this->services, request: $this->request);
	}//end brokerCalls()

	/**
	 * The helper that deletes a credential.
	 *
	 * @return CredentialDeletion The deletion helper.
	 */
	public function deletion(): CredentialDeletion {
		return new CredentialDeletion(services: $this->services, request: $this->request);
	}//end deletion()

	/**
	 * The helper that reads share requests and builds share payloads.
	 *
	 * @return CredentialShareRequest The share-request helper.
	 */
	public function shareRequest(): CredentialShareRequest {
		return new CredentialShareRequest(services: $this->services, request: $this->request);
	}//end shareRequest()

	/**
	 * The helper that lists credentials.
	 *
	 * @return CredentialListing The listing helper.
	 */
	public function listing(): CredentialListing {
		return new CredentialListing(services: $this->services, request: $this->request);
	}//end listing()

	/**
	 * The listing of the credential providers.
	 *
	 * @return CredentialProviderListings The provider listings.
	 */
	public function providerListings(): CredentialProviderListings {
		return new CredentialProviderListings(services: $this->services);
	}//end providerListings()

	/**
	 * The listing of the credentials shared with the caller.
	 *
	 * @return CredentialsSharedWithCaller The shared-with-caller listing.
	 */
	public function sharedWithCaller(): CredentialsSharedWithCaller {
		return new CredentialsSharedWithCaller(services: $this->services);
	}//end sharedWithCaller()
}//end class
