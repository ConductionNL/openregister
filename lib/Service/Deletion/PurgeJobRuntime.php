<?php

/**
 * What the daily purge job runs with
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use Psr\Log\LoggerInterface;

/**
 * The purge the job runs and the logger it reports to.
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md#scenario-automated-purge-of-expired-soft-deleted-objects
 */
final class PurgeJobRuntime {
	/**
	 * Constructor.
	 *
	 * @param ExpiredDeletionPurge $purge  The purge.
	 * @param LoggerInterface      $logger Where the run's outcome goes.
	 */
	public function __construct(
		public readonly ExpiredDeletionPurge $purge,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
