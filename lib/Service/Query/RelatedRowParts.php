<?php

/**
 * The collaborators RelatedRowQueryApplier hands its work to.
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
 * The collaborators RelatedRowQueryApplier hands its work to, built once from its own dependencies.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowParts {

	/**
	 * The property read refusal.
	 *
	 * @var RelatedRowReadRefusal
	 */
	public readonly RelatedRowReadRefusal $refusal;

	/**
	 * The filter blocks' application.
	 *
	 * @var RelatedRowFilterApplication
	 */
	public readonly RelatedRowFilterApplication $filters;

	/**
	 * The reference joins for a facet or an order.
	 *
	 * @var RelatedRowReferenceJoins
	 */
	public readonly RelatedRowReferenceJoins $references;

	/**
	 * Build the collaborators.
	 *
	 * @param RelatedRowLookups $lookups The schema lookup and the register/schema-to-table resolver.
	 * @param IDBConnection     $db      The connection, read for its platform.
	 * @param LoggerInterface   $logger  The logger.
	 * @param RelatedRowAccess  $access  The access rules for the related rows.
	 */
	public function __construct(RelatedRowLookups $lookups, IDBConnection $db, LoggerInterface $logger, RelatedRowAccess $access) {
		$names        = new RelatedRowNames(lookups: $lookups, logger: $logger);
		$sql          = new RelatedRowSqlParts(lookups: $lookups, db: $db, logger: $logger, subqueries: new RelatedRowSubqueries(access: $access));
		$following    = new RelatedRowReferenceFollowing(names: $names, access: $access);
		$this->refusal    = new RelatedRowReadRefusal(access: $access);
		$this->filters    = new RelatedRowFilterApplication(
			reading: new RelatedRowFilterReading(names: $names, following: $following),
			names: $names,
			sql: $sql,
			access: $access,
			lookups: $lookups
		);
		$this->references = new RelatedRowReferenceJoins(following: $following, names: $names, sql: $sql, lookups: $lookups);
	}//end __construct()
}//end class
