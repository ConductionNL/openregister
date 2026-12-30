<?php

/**
 * BrpFamilyReferenceKey: the opaque reference of one relative of a resident.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

/**
 * Keys the family references of {@see BrpPersonProvider::lookupFamily()} with the instance secret.
 *
 * A reference is HMAC-SHA256 over the resident's and the relative's BSN, truncated
 * (design D3), so it names the relative without disclosing the BSN.
 *
 * @spec openspec/specs/integration-person-lookup/spec.md
 */
final class BrpFamilyReferenceKey {

	/**
	 * The length of a reference, in hex characters.
	 */
	public const LENGTH = 32;

	/**
	 * Constructor.
	 *
	 * @param string $secret The instance secret.
	 */
	public function __construct(
		private readonly string $secret,
	) {
	}//end __construct()

	/**
	 * The reference of one relative of one resident.
	 *
	 * @param string $residentBsn The resident's BSN.
	 * @param string $relativeBsn The relative's BSN.
	 *
	 * @return string LENGTH hex characters.
	 *
	 * @spec openspec/specs/integration-person-lookup/spec.md
	 */
	public function referenceFor(string $residentBsn, string $relativeBsn): string {
		return substr(hash_hmac('sha256', $residentBsn . ':' . $relativeBsn, $this->secret), 0, self::LENGTH);
	}//end referenceFor()
}//end class
