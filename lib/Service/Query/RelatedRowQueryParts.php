<?php

/**
 * The collaborators the related-row query applier works through.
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
 * Builds and holds the parts of the related-row query applier.
 *
 * The applier keeps its four-argument constructor, so every caller and the
 * container wiring stay as they are; the parts are made here once.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowQueryParts {

	/**
	 * Reads the filter blocks out of a query.
	 *
	 * @var RelatedRowQueryFilters
	 */
	public readonly RelatedRowQueryFilters $filters;

	/**
	 * Builds the run and the subquery every clause and join shares.
	 *
	 * @var RelatedRowSql
	 */
	public readonly RelatedRowSql $sql;

	/**
	 * Writes the filters onto the query.
	 *
	 * @var RelatedRowClauseWriter
	 */
	public readonly RelatedRowClauseWriter $writer;

	/**
	 * Joins referenced rows for facets and sorts.
	 *
	 * @var ReferencedRowJoiner
	 */
	public readonly ReferencedRowJoiner $joiner;

	/**
	 * Refuses a filter or sort on an unreadable property.
	 *
	 * @var PropertyReadRefusal
	 */
	public readonly PropertyReadRefusal $refusal;

	/**
	 * Build every part over the same lookups, connection, logger and access rules.
	 *
	 * @param RelatedRowLookups $lookups The schema lookup and the register/schema-to-table resolver.
	 * @param IDBConnection     $db      The connection, read for its platform.
	 * @param LoggerInterface   $logger  The logger.
	 * @param RelatedRowAccess  $access  The access rules for the related rows.
	 */
	public function __construct(
		RelatedRowLookups $lookups,
		IDBConnection $db,
		LoggerInterface $logger,
		RelatedRowAccess $access,
	) {
		$targets       = new RelatedRowTargets(lookups: $lookups, logger: $logger);
		$this->filters = new RelatedRowQueryFilters(targets: $targets);
		$this->sql     = new RelatedRowSql(db: $db, logger: $logger, access: $access);
		$this->writer  = new RelatedRowClauseWriter(lookups: $lookups, access: $access, targets: $targets, sql: $this->sql);
		$this->joiner  = new ReferencedRowJoiner(
			joinSql: new ReferencedRowJoinSql(lookups: $lookups, sql: $this->sql),
			targets: $targets,
			writer: $this->writer,
			follow: new ReferencedRowFollow(access: $access, targets: $targets, filters: $this->filters)
		);
		$this->refusal = new PropertyReadRefusal(access: $access);
	}//end __construct()
}//end class
