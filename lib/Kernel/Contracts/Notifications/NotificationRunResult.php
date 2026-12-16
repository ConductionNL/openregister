<?php
/**
 * NotificationRunResult: how one notification run ended.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Notifications
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/automation-run-records/design.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Notifications;

/**
 * The outcome of one notification run, why, and the per-channel counts. Recipients are counted, never named.
 *
 * @spec openspec/changes/automation-run-records/design.md
 */
final class NotificationRunResult {

	/**
	 * Constructor.
	 *
	 * @param string      $outcome  The run outcome.
	 * @param string|null $reason   Why the run had that outcome, when stated.
	 * @param string|null $message  The error that stopped the run, when any.
	 * @param string      $channels The per-channel counts, as JSON.
	 *
	 * @spec openspec/changes/automation-run-records/design.md
	 */
	public function __construct(
		public readonly string $outcome,
		public readonly ?string $reason,
		public readonly ?string $message,
		public readonly string $channels,
	) {
	}//end __construct()
}//end class
