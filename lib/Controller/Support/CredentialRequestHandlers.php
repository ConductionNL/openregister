<?php

/**
 * CredentialRequestHandlers
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IRequest;

/**
 * Builds the helpers CredentialController hands a request to, from its
 * services and the request, so the controller names only this one class
 * for them.
 * Every call builds a fresh helper, as the controller did before.
 *
 * @category Controller
 * @package  OCA\OpenRegister
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialRequestHandlers {

	/**
	 * Constructor.
	 *
	 * @param CredentialControllerServices $services The controller's services.
	 * @param IRequest                     $request  The current request.
	 */
	public function __construct(
		private readonly CredentialControllerServices $services,
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The guard that checks the caller may manage a credential.
	 *
	 * @return CredentialManagementGuard
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function guard(): CredentialManagementGuard {
		return new CredentialManagementGuard(services: $this->services);
	}//end guard()

	/**
	 * Mints a new credential from the request.
	 *
	 * @return CredentialMints
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function mints(): CredentialMints {
		return new CredentialMints(services: $this->services, request: $this->request);
	}//end mints()

	/**
	 * Writes a credential's data, its shares included.
	 *
	 * @return CredentialDataWrites
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function dataWrites(): CredentialDataWrites {
		return new CredentialDataWrites(services: $this->services, request: $this->request);
	}//end dataWrites()

	/**
	 * Applies an update from the request.
	 *
	 * @return CredentialUpdates
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function updates(): CredentialUpdates {
		return new CredentialUpdates(services: $this->services, request: $this->request);
	}//end updates()

	/**
	 * Runs a broker request from the request.
	 *
	 * @return CredentialBrokerCalls
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function brokerCalls(): CredentialBrokerCalls {
		return new CredentialBrokerCalls(services: $this->services, request: $this->request);
	}//end brokerCalls()

	/**
	 * Deletes a credential that nothing references any more.
	 *
	 * @return CredentialDeletion
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function deletion(): CredentialDeletion {
		return new CredentialDeletion(services: $this->services, request: $this->request);
	}//end deletion()

	/**
	 * Reads and answers the share entries of the request.
	 *
	 * @return CredentialShareRequest
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function shareRequest(): CredentialShareRequest {
		return new CredentialShareRequest(services: $this->services, request: $this->request);
	}//end shareRequest()

	/**
	 * Lists the caller's credentials.
	 *
	 * @return CredentialListing
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function listing(): CredentialListing {
		return new CredentialListing(services: $this->services, request: $this->request);
	}//end listing()
}//end class
