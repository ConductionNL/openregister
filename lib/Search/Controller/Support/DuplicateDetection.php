<?php

/**
 * OpenRegister duplicate detection bundle
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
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

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionServiceInterface;
use OCA\OpenRegister\Search\Service\Quality\NearDuplicateScope;

/**
 * What finds duplicates: the duplicate detection service and the near-duplicate file scope.
 *
 * Split out of DuplicateControllerServices (unit interfacing: its constructor took five parameters).
 *
 * @spec openspec/changes/mdm-surface-api/tasks.md#task-2
 */
final class DuplicateDetection {
	/**
	 * Bundle the services.
	 *
	 * @param DuplicateDetectionServiceInterface $duplicates     The duplicate detection service
	 * @param NearDuplicateScope|null            $nearDuplicates The readable files of a near-duplicate scope.
	 *
	 * @spec openspec/changes/mdm-surface-api/tasks.md#task-2
	 */
	public function __construct(
		public readonly DuplicateDetectionServiceInterface $duplicates,
		public readonly ?NearDuplicateScope $nearDuplicates = null,
	) {
	}//end __construct()
}//end class
