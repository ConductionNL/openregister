<?php

/**
 * MagicFacetQueryInterface: the filtered queries the facet handler builds on.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Db\MagicMapper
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
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;
use OCA\OpenRegister\Exception\UnknownMetadataFieldException;
use OCP\DB\QueryBuilder\IQueryBuilder;

/**
 * The part of {@see MagicSearchHandler} that MagicFacetHandler uses: the same
 * filtered query the list runs, as a query builder or as raw SQL conditions,
 * so a facet counts exactly the rows the list returns.
 */
interface MagicFacetQueryInterface
{
	/**
	 * Build a filtered query for one magic table with all WHERE conditions applied, and no SELECT.
	 *
	 * @param array          $query Search parameters including filters.
	 * @param MagicReadTable $table The table to query, with its schema and register.
	 *
	 * @return IQueryBuilder QueryBuilder with all filters applied.
	 */
	public function buildFilteredQuery(array $query, MagicReadTable $table): IQueryBuilder;

	/**
	 * Build WHERE conditions as raw SQL for one magic table.
	 *
	 * @param WhereClauseRequest $request The request query, the table and its known columns.
	 *
	 * @return string[] SQL WHERE conditions, without leading AND or WHERE.
	 *
	 * @throws UnknownMetadataFieldException When a `@self` key names no metadata column.
	 * @throws RelatedRowFilterNotSupportedException When the query carries `_related` or `_referenced`.
	 */
	public function buildWhereClause(WhereClauseRequest $request): array;

	/**
	 * The filtered query of a facet over a field of a referenced object, grouped per value.
	 *
	 * @param array          $query    The request query, without `_facets`.
	 * @param MagicReadTable $table    The queried table.
	 * @param string         $property The reference property.
	 * @param string         $field    The field of the referenced schema.
	 *
	 * @return IQueryBuilder|null The grouped query (`facet_value`, `doc_count`), or null to omit the facet.
	 *
	 * @throws InvalidArgumentException When the property or field is unusable, or the register is unknown.
	 */
	public function referenceFacetQuery(array $query, MagicReadTable $table, string $property, string $field): ?IQueryBuilder;

	/**
	 * Refuse a query carrying related-row filters where they cannot be honoured.
	 *
	 * @param array<mixed> $query The request query.
	 *
	 * @return void
	 *
	 * @throws RelatedRowFilterNotSupportedException When the query carries such a filter.
	 */
	public function refuseRelatedRowFilters(array $query): void;
}//end interface
