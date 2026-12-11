<?php
/**
 * SearchSchemaNarrowingInterface: names the schemas a search term can hit.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Narrows a search to the schemas that may hold a hit for a term, using the per-object index.
 *
 * Implemented by \OCA\OpenRegister\Service\Search\SearchIndex\SearchIndexNarrowing (Core); the
 * unified search provider (Search) reaches it only through this contract (ADR-013 Rule 1).
 */
interface SearchSchemaNarrowingInterface {

	/**
	 * The schemas to search for the term, in their given order.
	 *
	 * @param array<int, int> $schemaIds The searchable schema ids.
	 * @param string|null     $term      The search term.
	 *
	 * @return array<int, int> The schemas that may hold a hit, plus every schema the index does not cover.
	 */
	public function narrow(array $schemaIds, ?string $term): array;
}//end interface
