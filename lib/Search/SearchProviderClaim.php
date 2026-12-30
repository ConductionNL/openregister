<?php

/**
 * Which app a search provider identity belongs to, and the pairs it claimed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

/**
 * The identity id and the (register, schema) pairs it claimed.
 *
 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
 */
final readonly class SearchProviderClaim {

	/**
	 * Constructor.
	 *
	 * @param string             $id    The identity id: the claiming app's id in lower case, or `openregister`.
	 * @param array<int, string> $pairs The claimed pairs as lower-case `register::schema` keys; empty for OpenRegister.
	 *
	 * @return void
	 */
	public function __construct(
		public string $id,
		public array $pairs=[],
	) {
	}//end __construct()
}//end class
