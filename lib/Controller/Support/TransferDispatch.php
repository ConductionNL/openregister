<?php

/**
 * OpenRegister transfer dispatch
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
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

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Edepot\TransferRecordServiceInterface;
use OCP\BackgroundJob\IJobList;

/**
 * The durable transfer records and the scheduler that runs them.
 *
 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
 */
final class TransferDispatch {
	/**
	 * Bundle the services.
	 *
	 * @param TransferRecordServiceInterface $transferRecords Durable transfer-record persistence.
	 * @param IJobList                       $jobList         Background-job scheduler (dispatch execution).
	 *
	 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
	 */
	public function __construct(
		public readonly TransferRecordServiceInterface $transferRecords,
		public readonly IJobList $jobList,
	) {
	}//end __construct()
}//end class
