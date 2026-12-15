<?php

/**
 * MagicFacetsInterface: Computes the facets of a search and the facetable fields of schemas.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;

/**
 * Computes the facets of a search and the facetable fields of schemas.
 *
 * One role of MagicObjectSearchInterface: a caller that needs only this role types against it.
 */
interface MagicFacetsInterface {
	/**
	 * Get simple facets.
	 *
	 * Routes to the correct faceting method based on query parameters.
	 *
	 * @param array $query Search query containing register, schema, and _facets configuration.
	 *
	 * @return array Facets data.
	 */
	public function getSimpleFacets(array $query = []): array;

	/**
	 * Get facetable fields from schemas.
	 *
	 * Collects facetable fields from all schemas referenced in the query.
	 *
	 * @param array $baseQuery Base query
	 *
	 * @return array[] Facetable fields
	 *
	 * @psalm-return array<string, array>
	 */
	public function getFacetableFieldsFromSchemas(array $baseQuery = []): array;

	/**
	 * Get simple facets for a register+schema specific table.
	 *
	 * This method retrieves facet data (aggregations) from a dedicated magic mapper table
	 * based on register+schema combination. It supports both metadata facets (@self fields)
	 * and schema property facets.
	 *
	 * @param RegisterSchema $table The register and schema whose table to use.
	 * @param array          $query Search parameters including _facets configuration.
	 *
	 * @return array Facet results with buckets.
	 */
	public function getSimpleFacetsFromRegisterSchemaTable(RegisterSchema $table, array $query): array;

	/**
	 * Get facets using UNION ALL across multiple register+schema tables.
	 *
	 * This method is optimized for multi-schema faceting by executing ONE query
	 * per facet field using UNION ALL, instead of separate queries per table.
	 * Benchmarks show 2-2.5x speedup for large datasets.
	 *
	 * @param array $query Search parameters including _facets configuration.
	 * @param Register $register The register context.
	 * @param array $schemas Array of Schema objects to include.
	 * @param array $registerSchemaPairs Register/schema pairs.
	 *
	 * @return array Merged facet results.
	 */
	public function getSimpleFacetsUnion(array $query, ?Register $register = null, array $schemas = [], array $registerSchemaPairs = []): array;
}//end interface
