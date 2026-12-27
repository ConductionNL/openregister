<?php

/**
 * Starts one pass of the related-row applier over a query.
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
 * Starts a pass with the SQL engine the connection's platform needs.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowRuns {

	/**
	 * The connection and the logger.
	 *
	 * @param IDBConnection   $db     The connection, read for its platform.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Start one pass over a query.
	 *
	 * @param RelatedRowFilterTarget $target The query and the register it lists.
	 *
	 * @return RelatedRowApplyRun
	 */
	public function run(RelatedRowFilterTarget $target): RelatedRowApplyRun {
		return new RelatedRowApplyRun(
			qb: $target->qb,
			register: $target->register,
			organisationScopeFor: $target->organisationScopeFor,
			engine: (new RelatedRowExistsClause())->engineFor(db: $this->db, logger: $this->logger)
		);
	}//end run()
}//end class
