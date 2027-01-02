<?php

/**
 * What a dispatch notes about one run besides its deliveries.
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

/**
 * The two run notes of a dispatch: rules that reached nobody, and the
 * automation run record of each evaluation. Either may be absent.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final readonly class DispatchRunNotes {
	/**
	 * Constructor.
	 *
	 * @param ?RuleReachRecorder                $reachRecorder Notes rules that reached nobody; built from the logger when absent.
	 * @param ?NotificationRunRecorderInterface $runRecords    Writes one automation run record per evaluation.
	 */
	public function __construct(
		public ?RuleReachRecorder $reachRecorder = null,
		public ?NotificationRunRecorderInterface $runRecords = null,
	) {
	}//end __construct()
}//end class
