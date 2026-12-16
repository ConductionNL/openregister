<?php

/**
 * The changelog, job queue and notification channel a schema change notice goes out through.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\SchemaChangelogMapperInterface;
use OCP\BackgroundJob\IJobList;
use OCP\Notification\IManager;

/**
 * Bundles where a notice is queued, sent and recorded.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
 */
final class SchemaNoticeDelivery {

	/**
	 * Bundle the channels.
	 *
	 * @param SchemaChangelogMapperInterface $changelog     The changelog, which records how many were told.
	 * @param IJobList                       $jobs          The job queue.
	 * @param IManager                       $notifications The notification channel.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
	 */
	public function __construct(
		public readonly SchemaChangelogMapperInterface $changelog,
		public readonly IJobList $jobs,
		public readonly IManager $notifications,
	) {
	}//end __construct()
}//end class
