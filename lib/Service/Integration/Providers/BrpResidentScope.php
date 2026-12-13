<?php

/**
 * BrpResidentScope — the resident a family lookup answers for.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-person-lookup/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * The resident of a {@see BrpPersonProvider::lookupFamily()}: the BSN that keys the
 * opaque family references, the address object the relatives are compared with, and
 * whether a relative on another address is dropped.
 *
 * @spec openspec/specs/integration-person-lookup/spec.md
 */
final class BrpResidentScope {

	/**
	 * Constructor.
	 *
	 * @param string $bsn             The resident's BSN.
	 * @param string $address         The resident's address object id, or ''.
	 * @param bool   $sameAddressOnly Drop relatives on another address.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly string $bsn,
		public readonly string $address,
		public readonly bool $sameAddressOnly,
	) {
	}//end __construct()
}//end class
