<?php

/**
 * OpenRegister transfer controller services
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

use OCA\OpenRegister\Service\Edepot\TransferListRunInterface;
use OCA\OpenRegister\Service\Edepot\TransferListServiceInterface;
use OCA\OpenRegister\Service\Edepot\TransferRecordServiceInterface;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;

/**
 * The services of the transfer API.
 *
 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
 */
final class TransferControllerServices {

	/**
	 * Durable transfer-record persistence.
	 *
	 * @var TransferRecordServiceInterface
	 */
	public readonly TransferRecordServiceInterface $transferRecords;

	/**
	 * Background-job scheduler (dispatch execution).
	 *
	 * @var IJobList
	 */
	public readonly IJobList $jobList;

	/**
	 * Logger.
	 *
	 * @var LoggerInterface
	 */
	public readonly LoggerInterface $logger;

	/**
	 * Approves and rejects transfer lists.
	 *
	 * @var TransferListServiceInterface
	 */
	public readonly TransferListServiceInterface $transferListService;

	/**
	 * Finds the records due for transfer.
	 *
	 * @var RetentionServiceInterface|null
	 */
	public readonly ?RetentionServiceInterface $retention;

	/**
	 * Names the records already on an active transfer list.
	 *
	 * @var TransferListRunInterface|null
	 */
	public readonly ?TransferListRunInterface $transferRun;

	/**
	 * Bundle the services.
	 *
	 * @param TransferExecution $execution The records, the scheduler and the logger.
	 * @param TransferLists     $lists     The transfer list services.
	 *
	 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-durable-retry/spec.md
	 */
	public function __construct(TransferExecution $execution, TransferLists $lists) {
		$this->transferRecords     = $execution->dispatch->transferRecords;
		$this->jobList             = $execution->dispatch->jobList;
		$this->logger              = $execution->logger;
		$this->transferListService = $lists->transferListService;
		$this->retention           = $lists->due->retention;
		$this->transferRun         = $lists->due->transferRun;
	}//end __construct()
}//end class
