<?php

/**
 * Where a schema change notice is queued, sent and recorded.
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
 * Bundles the changelog the notice is about and records its count on, the notification channel and the job queue.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
 */
final class SchemaNoticeDelivery {

	/**
	 * Bundle the services.
	 *
	 * @param SchemaChangelogMapperInterface $changelog     The changelog.
	 * @param IManager                       $notifications The notification channel.
	 * @param IJobList                       $jobs          The job queue.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md
	 */
	public function __construct(
		public readonly SchemaChangelogMapperInterface $changelog,
		public readonly IManager $notifications,
		public readonly IJobList $jobs,
	) {
	}//end __construct()
}//end class
