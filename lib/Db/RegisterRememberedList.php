<?php

/**
 * OpenRegister Register Remembered List
 *
 * The register list this request already read, when a listing asks for it again.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db;

/**
 * Answers a listing that asks for every row from the request's identity map,
 * when that map already holds the full list for the same tenancy scope.
 * Built by RegisterMapper over its own find cache.
 *
 * No strict_types: moved out of RegisterMapper, which declares none, so every
 * value keeps the coercion it had there.
 *
 * @spec exclude register mapper plumbing moved out of the mapper, not a capability of its own
 */
final class RegisterRememberedList {

	/**
	 * Constructor.
	 *
	 * @param RequestIdentityMap $findCache The mapper's per-request identity map.
	 */
	public function __construct(
		private readonly RequestIdentityMap $findCache,
	) {
	}//end __construct()

	/**
	 * The remembered registers for this listing, or null when it must be read.
	 *
	 * Null when the listing does not ask for every row (a page or a filter), or
	 * when the map holds no full list for its tenancy scope.
	 *
	 * @param RegisterListing $listing The listing asked for.
	 *
	 * @return list<Register>|null
	 */
	public function forListing(RegisterListing $listing): ?array {
		if ($listing->asksEveryRow() === false) {
			return null;
		}

		$remembered = $this->findCache->all(multitenancy: $listing->multitenancy);
		if ($remembered === null) {
			return null;
		}

		return array_values(array_filter($remembered, static fn ($entity): bool => $entity instanceof Register));
	}//end forListing()
}//end class
