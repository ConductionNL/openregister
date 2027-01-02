<?php

/**
 * What a dispatch writes down about itself.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRunRecorderInterface;
use OCA\OpenRegister\Notifications\Db\NotificationDispatchLogMapper;
use OCA\OpenRegister\Notifications\Db\NotificationHistoryMapper;
use Psr\Log\LoggerInterface;

/**
 * The dispatcher's own records: the idempotency claim, the delivery history,
 * rules that reached nobody, and the diagnostics log.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class DeliveryLedger {
	/**
	 * Notes rules that reached nobody; null when none was given.
	 *
	 * @var RuleReachRecorder|null
	 */
	public ?RuleReachRecorder $reachRecorder;

	/**
	 * Writes one automation run record per evaluation; null when none was given.
	 *
	 * @var NotificationRunRecorderInterface|null
	 */
	public ?NotificationRunRecorderInterface $runRecords;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface                $logger            Logger for dispatch diagnostics.
	 * @param ?NotificationHistoryMapper     $historyMapper     History mapper for delivery audit rows.
	 * @param ?NotificationDispatchLogMapper $dispatchLogMapper Dispatch-log mapper for idempotency dedup.
	 * @param ?DispatchRunNotes              $runNotes          The reach recorder and the run-record writer; neither when absent.
	 */
	public function __construct(
		public LoggerInterface $logger,
		public ?NotificationHistoryMapper $historyMapper = null,
		public ?NotificationDispatchLogMapper $dispatchLogMapper = null,
		?DispatchRunNotes $runNotes = null,
	) {
		$this->reachRecorder = $runNotes?->reachRecorder;
		$this->runRecords    = $runNotes?->runRecords;
	}//end __construct()
}//end class
