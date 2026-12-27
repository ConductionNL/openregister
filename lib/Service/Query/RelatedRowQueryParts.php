<?php

/**
 * Wires the parts of the related-row query applier.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Builds the filter applier and the reference joins from the applier's four inputs.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowQueryParts {

	/**
	 * The filter applier.
	 *
	 * @var RelatedRowFilterApply
	 */
	public readonly RelatedRowFilterApply $filters;

	/**
	 * The facet and order joins.
	 *
	 * @var RelatedRowReferenceJoins
	 */
	public readonly RelatedRowReferenceJoins $joins;

	/**
	 * Build the parts.
	 *
	 * @param RelatedRowLookups $lookups The schema lookup and the register/schema-to-table resolver.
	 * @param IDBConnection     $db      The connection, read for its platform.
	 * @param LoggerInterface   $logger  The logger.
	 * @param RelatedRowAccess  $access  The access rules for the related rows.
	 */
	public function __construct(RelatedRowLookups $lookups, IDBConnection $db, LoggerInterface $logger, RelatedRowAccess $access) {
		$resolver      = new RelatedRowSchemaResolver(lookups: $lookups, logger: $logger);
		$subqueries    = new RelatedRowSubqueries(lookups: $lookups, access: $access);
		$runs          = new RelatedRowRuns(db: $db, logger: $logger);
		$this->filters = new RelatedRowFilterApply(
			reading: new RelatedRowFilterReading(resolver: $resolver),
			resolver: $resolver,
			subqueries: $subqueries,
			runs: $runs,
			access: $access
		);
		$this->joins   = new RelatedRowReferenceJoins(
			follow: new RelatedRowReferenceFollow(resolver: $resolver, access: $access),
			resolver: $resolver,
			subqueries: $subqueries,
			writer: new RelatedRowJoinWriter(subqueries: $subqueries, runs: $runs)
		);
	}//end __construct()
}//end class
