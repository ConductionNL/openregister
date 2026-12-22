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
	 * The lookups, the connection (read for its platform), the logger and the access rules for the related rows.
	 *
	 * @param array{lookups: RelatedRowLookups, db: IDBConnection, logger: LoggerInterface, access: RelatedRowAccess} $deps The dependencies.
	 */
	public function __construct(array $deps) {
		$engine     = (new RelatedRowExistsClause())->engineFor(db: $deps['db'], logger: $deps['logger']);
		$sql        = new RelatedRowSqlParts(lookups: $deps['lookups'], subqueries: new RelatedRowSubqueries(access: $deps['access'], engine: $engine));
		$following  = new RelatedRowReferenceFollowing(
			names: new RelatedRowNames(lookups: $deps['lookups'], logger: $deps['logger']),
			access: $deps['access']
		);
		$this->refusal    = new RelatedRowReadRefusal(access: $deps['access']);
		$this->filters    = new RelatedRowFilterApplication(sql: $sql, following: $following);
		$this->references = new RelatedRowReferenceJoins(following: $following, sql: $sql);
	}//end __construct()
}//end class
