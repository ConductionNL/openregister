<?php

/**
 * MagicHandlerSlots: the collaborators a MagicMapper builds on first use.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The lazily built handlers of a MagicMapper, each null until the mapper first needs it.
 *
 * Moved out of MagicMapper as one object (phpmd TooManyFields). The mapper still decides when
 * and how each handler is built; this only holds what it built.
 *
 * @spec openspec/specs/magic-table-reads/spec.md
 */
final class MagicHandlerSlots {

	/**
	 * The search handler: query building and cross-table search.
	 *
	 * @var MagicSearchHandler|null
	 */
	public ?MagicSearchHandler $searchHandler = null;

	/**
	 * The organisation boundary rules the search handler shares.
	 *
	 * @var OrganisationBoundaryRules|null
	 */
	public ?OrganisationBoundaryRules $organisationBoundary = null;

	/**
	 * The RBAC handler: who may read which rows.
	 *
	 * @var MagicRbacHandler|null
	 */
	public ?MagicRbacHandler $rbacHandler = null;

	/**
	 * The bulk handler: bulk saves and deletes.
	 *
	 * @var MagicBulkHandler|null
	 */
	public ?MagicBulkHandler $bulkHandler = null;

	/**
	 * The organisation handler: multi-tenancy filters.
	 *
	 * @var MagicOrganizationHandler|null
	 */
	public ?OrganisationScopeResolverInterface $organizationHandler = null;

	/**
	 * The facet handler: aggregations and facets.
	 *
	 * @var MagicFacetHandler|null
	 */
	public ?MagicFacetHandler $facetHandler = null;

	/**
	 * The table handler: table lifecycle operations.
	 *
	 * @var MagicTableHandler|null
	 */
	public ?MagicTableHandler $tableHandler = null;

	/**
	 * Finds and adds the metadata columns a magic table lacks; shared by the request path, the reconcile command and the repair step.
	 *
	 * @var MagicMetadataColumnHealer|null
	 */
	public ?MagicMetadataColumnHealer $metadataColumnHealer = null;

	/**
	 * Catalogue answers kept across requests (see MagicCatalogueCache).
	 *
	 * @var MagicCatalogueCache|null
	 */
	public ?MagicCatalogueCache $catalogue = null;

	/**
	 * The statistics handler: aggregations and chart data.
	 *
	 * @var MagicStatisticsHandler|null
	 */
	public ?MagicStatisticsHandler $statisticsHandler = null;

	/**
	 * Answers once whether pg_trgm is available.
	 *
	 * @var MagicPgTrgmProbe|null
	 */
	public ?MagicPgTrgmProbe $pgTrgmProbe = null;

	/**
	 * Remembers the undeclared properties reported as discarded, for one request (or one occ/cron run).
	 *
	 * @var MagicDroppedProperties|null
	 */
	public ?MagicDroppedProperties $droppedProperties = null;
}//end class
