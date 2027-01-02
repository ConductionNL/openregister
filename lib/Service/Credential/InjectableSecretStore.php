<?php

/**
 * InjectableSecretStore — the read and write halves of an inject-only secret, held together.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

/**
 * The two collaborators an inject-only path reads from and writes to.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class InjectableSecretStore {

	/**
	 * Constructor.
	 *
	 * @param InjectableSecretRead   $reads  Reads an inject-only secret or its fields.
	 * @param InjectableSecretWrites $writes Writes an inject-only secret or its fields.
	 */
	public function __construct(
		public readonly InjectableSecretRead $reads,
		public readonly InjectableSecretWrites $writes,
	) {
	}//end __construct()
}//end class
