<?php
/**
 * SchemaFacetsInterface: the facet configuration of a Schema.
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
 * The facet configuration of a Schema; split out of SchemaInterface so
 * callers depend on 3 methods, not 59.
 */
interface SchemaFacetsInterface {

	/**
	 * Get the pre-computed facet configuration
	 *
	 * @deprecated Since runtime facet computation was implemented, this method is no longer
	 *             used for faceting. Facets are now computed at runtime from property-level
	 *             `facetable: true` settings. This method is kept for backward compatibility
	 *             but the `facets` column can be considered deprecated.
	 *             Use schema properties with `facetable: true` instead.
	 *
	 * @return array|null The facet configuration or null if not computed
	 */
	public function getFacets(): ?array;

	/**
	 * Set the facet configuration
	 *
	 * **TYPE SAFETY**: Handle both array and JSON string inputs for database hydration.
	 * The database stores facets as JSON strings, but we want to work with arrays in PHP.
	 *
	 * @param array|string|null $facets The facet configuration array or JSON string.
	 *
	 * @return void
	 *
	 * @deprecated Since runtime facet computation was implemented, this method is no longer
	 *             needed. Facets are now computed at runtime from property-level `facetable: true`
	 *             settings. Set `facetable: true` on individual properties instead.
	 */
	public function setFacets(array|string|null $facets): void;

	/**
	 * Regenerate facets from current schema properties
	 *
	 * @deprecated This method is no longer needed since facets are now computed at runtime
	 *             from property-level `facetable: true` settings. The system automatically
	 *             reads facetable properties when processing facet requests.
	 *             This method is kept for backward compatibility only.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	public function regenerateFacetsFromProperties(): void;
}
