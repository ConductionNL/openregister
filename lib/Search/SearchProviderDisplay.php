<?php

/**
 * How a search provider identity shows in the search bar.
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
 * What the search bar calls an identity, and where it sorts among the providers.
 *
 * @spec openspec/changes/archive/2026-12-05-platform-search-provider/specs/unified-search-provider/spec.md#requirement-a-claiming-app-has-its-own-search-provider-identity-req-psp-001
 */
final readonly class SearchProviderDisplay {

	/**
	 * Constructor.
	 *
	 * @param string $name  What the search bar calls it.
	 * @param int    $order Where it sorts among the providers; lower first.
	 *
	 * @return void
	 */
	public function __construct(
		public string $name,
		public int $order,
	) {
	}//end __construct()
}//end class
