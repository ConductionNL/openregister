<?php

/**
 * OpenRegister related retention rules
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\BackgroundJob\Support;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Archival\ArchiveReferenceReaderInterface;
use OCA\OpenRegister\Service\Archival\DependantRetentionIndexInterface;
use OCA\OpenRegister\Service\RetentionServiceInterface;

/**
 * What knows which schemas depend on a source record and recalculates their retention,
 * and the system scope the recalculation runs in.
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
 */
final class RelatedRetentionRules {
	/**
	 * Bundle the services.
	 *
	 * @param DependantRetentionIndexInterface $index      Knows the dependant schemas.
	 * @param ArchiveReferenceReaderInterface  $calculator Reads the reference a dependant holds.
	 * @param RetentionServiceInterface        $retention  Recalculates one record.
	 * @param ObjectOperationsInterface        $objects    The object port, whose system scope the recalculation runs in.
	 *
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function __construct(
		public readonly DependantRetentionIndexInterface $index,
		public readonly ArchiveReferenceReaderInterface $calculator,
		public readonly RetentionServiceInterface $retention,
		public readonly ObjectOperationsInterface $objects,
	) {
	}//end __construct()
}//end class
