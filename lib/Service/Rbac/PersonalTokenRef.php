<?php

/**
 * A personal API token as its owner and id.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Names one personal token: a grant is only ever kept in the namespace of the user the token belongs to.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
final class PersonalTokenRef {

	/**
	 * Constructor.
	 *
	 * @param string $uid     The token's owner.
	 * @param string $tokenId The Nextcloud token id.
	 */
	public function __construct(
		public readonly string $uid,
		public readonly string $tokenId,
	) {
	}//end __construct()
}//end class
