<?php

/**
 * OpenRegister credential domain
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use OCA\OpenRegister\Service\Credential\ProviderCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;

/**
 * The domain services of the credential API.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialVault {

	/**
	 * OR object CRUD for credential metadata.
	 *
	 * @var ObjectOperationsInterface
	 */
	public readonly ObjectOperationsInterface $objectService;

	/**
	 * Secret store leaf (vault).
	 *
	 * @var CredentialStore
	 */
	public readonly CredentialStore $credentialStore;

	/**
	 * Read-only provider catalogue (validation).
	 *
	 * @var ProviderCatalogueInterface
	 */
	public readonly ProviderCatalogueInterface $catalogue;

	/**
	 * The guarded outbound broker.
	 *
	 * @var CredentialBrokerService
	 */
	public readonly CredentialBrokerService $broker;

	/**
	 * Admission of app-declared providers; null admits none.
	 *
	 * @var DeclaredProviderResolver|null
	 */
	public readonly ?DeclaredProviderResolver $declared;

	/**
	 * Bundle the services.
	 *
	 * @param CredentialVaultStore     $store     The object service and the credential store.
	 * @param CredentialVaultProviders $providers The catalogue, the broker and the declared providers.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(CredentialVaultStore $store, CredentialVaultProviders $providers) {
		$this->objectService   = $store->objectService;
		$this->credentialStore = $store->credentialStore;
		$this->catalogue       = $providers->catalogue->catalogue;
		$this->broker          = $providers->catalogue->broker;
		$this->declared        = $providers->declared;
	}//end __construct()
}//end class
