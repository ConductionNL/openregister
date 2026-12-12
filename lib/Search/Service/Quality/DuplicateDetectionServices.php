<?php

/**
 * OpenRegister duplicate detection services
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Quality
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

namespace OCA\OpenRegister\Search\Service\Quality;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;

/**
 * The collaborators the duplicate detector reads candidates and groups through.
 *
 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
 */
final class DuplicateDetectionServices {
	/**
	 * Bundle the services.
	 *
	 * @param ObjectOperationsInterface $objectService Object query path (RBAC + tenant scoped).
	 * @param DismissedPairStore        $dismissals    Pairs a person has already ruled out.
	 * @param TextGroupFinder           $textGroups    Groups files by their text signatures.
	 * @param LoggerInterface           $logger        PSR logger.
	 *
	 * @spec openspec/changes/mdm-foundation/tasks.md#task-6
	 */
	public function __construct(
		public readonly ObjectOperationsInterface $objectService,
		public readonly DismissedPairStore $dismissals,
		public readonly TextGroupFinder $textGroups,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
