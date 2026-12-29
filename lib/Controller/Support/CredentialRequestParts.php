<?php

/**
 * CredentialRequestParts — builds the credential controller's helpers for one request.
 *
 * The credential controller hands each endpoint's work to a helper in this namespace.
 * This class builds the ones bound to the request; CredentialServiceParts builds the
 * ones that read only the services. The controller then depends on two factories
 * instead of on every helper class.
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
 * Builds the credential controller's helpers, bound to the controller's services and request.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialRequestParts {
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
	 * The create-request helpers bound to this request.
	 *
	 * @return CredentialMints The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function mints(): CredentialMints {
		return new CredentialMints(services: $this->services, request: $this->request);
	}//end mints()

	/**
	 * The credential row and share-list write helpers bound to this request.
	 *
	 * @return CredentialDataWrites The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function dataWrites(): CredentialDataWrites {
		return new CredentialDataWrites(services: $this->services, request: $this->request);
	}//end dataWrites()

	/**
	 * The update helpers bound to this request.
	 *
	 * @return CredentialUpdates The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function updates(): CredentialUpdates {
		return new CredentialUpdates(services: $this->services, request: $this->request);
	}//end updates()

	/**
	 * The broker-call helpers bound to this request.
	 *
	 * @return CredentialBrokerCalls The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function brokerCalls(): CredentialBrokerCalls {
		return new CredentialBrokerCalls(services: $this->services, request: $this->request);
	}//end brokerCalls()

	/**
	 * The delete helpers bound to this request.
	 *
	 * @return CredentialDeletion The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function deletion(): CredentialDeletion {
		return new CredentialDeletion(services: $this->services, request: $this->request);
	}//end deletion()

	/**
	 * The share-request helpers bound to this request.
	 *
	 * @return CredentialShareRequest The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function shareRequest(): CredentialShareRequest {
		return new CredentialShareRequest(services: $this->services, request: $this->request);
	}//end shareRequest()

	/**
	 * The listing helpers bound to this request.
	 *
	 * @return CredentialListing The helpers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function listing(): CredentialListing {
		return new CredentialListing(services: $this->services, request: $this->request);
	}//end listing()
}//end class
