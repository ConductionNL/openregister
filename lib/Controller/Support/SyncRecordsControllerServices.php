<?php

/**
 * The services the sync record queue endpoint works with, in one readonly bundle.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SourceMapperInterface;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Service\Sync\SyncRecordResolver;

/**
 * Bundles the source and sync record mappers, the resolver and the caller's session: listing a source's queue and resolving its records.
 *
 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
 */
final class SyncRecordsControllerServices {

	/**
	 * Constructor.
	 *
	 * @param SourceMapperInterface<Source> $sources  The sources, scoped to the caller's organisation.
	 * @param SyncRecordMapperInterface     $records  The sync records.
	 * @param SyncRecordResolver            $resolver The queue and the resolutions.
	 * @param SyncRecordsCaller             $session  The caller, the admin check and the log of a failed resolution.
	 *
	 * @spec openspec/changes/app-harvest-fetchers-and-flow-node/specs/data-sync-harvesting/spec.md
	 */
	public function __construct(
		public readonly SourceMapperInterface $sources,
		public readonly SyncRecordMapperInterface $records,
		public readonly SyncRecordResolver $resolver,
		public readonly SyncRecordsCaller $session,
	) {
	}//end __construct()
}//end class
