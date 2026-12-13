<?php

/**
 * OpenRegister AvgRetentionSources
 *
 * Where the AVG retention pass reads what is overdue: the activity catalogue and the audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCP\IDBConnection;

/**
 * The processing-activity catalogue and the database the audit trail is aggregated in, as one readonly bundle.
 *
 * @spec openspec/specs/retention-management/spec.md
 */
final class AvgRetentionSources {
	/**
	 * Bundle the services.
	 *
	 * @param IDBConnection                        $db        DB for audit-trail aggregation.
	 * @param VerwerkingsactiviteitMapperInterface $vrwMapper Catalog reader.
	 *
	 * @spec openspec/specs/retention-management/spec.md
	 */
	public function __construct(
		public readonly IDBConnection $db,
		public readonly VerwerkingsactiviteitMapperInterface $vrwMapper,
	) {
	}//end __construct()
}//end class
