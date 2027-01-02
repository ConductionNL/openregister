<?php

/**
 * OpenRegister credential vault store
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialStore;

/**
 * The object service and the credential store of the credential vault API.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class CredentialVaultStore {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectOperationsInterface $objectService   OR object CRUD for credential metadata.
	 * @param CredentialStore           $credentialStore Secret store leaf (vault).
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objectService,
		public readonly CredentialStore $credentialStore,
	) {
	}//end __construct()
}//end class
