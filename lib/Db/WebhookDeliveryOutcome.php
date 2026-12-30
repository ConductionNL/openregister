<?php

/**
 * The outcome of one webhook delivery: what it counts on the webhook and which columns it writes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;

/**
 * One delivery's outcome, success or failure, as the webhook's counters record it.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class WebhookDeliveryOutcome {

	/**
	 * Constructor.
	 *
	 * @param bool $success Whether the delivery succeeded.
	 */
	public function __construct(
		private readonly bool $success,
	) {
	}//end __construct()

	/**
	 * Count the delivery on the webhook: one more in total and one more of its
	 * outcome, with the moment it was triggered and the moment of its outcome.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function count(Webhook $webhook): void {
		$webhook->setTotalDeliveries($webhook->getTotalDeliveries() + 1);
		$webhook->setLastTriggeredAt(new DateTime());
		if ($this->success === true) {
			$webhook->setSuccessfulDeliveries($webhook->getSuccessfulDeliveries() + 1);
			$webhook->setLastSuccessAt(new DateTime());
			return;
		}

		$webhook->setFailedDeliveries($webhook->getFailedDeliveries() + 1);
		$webhook->setLastFailureAt(new DateTime());
	}//end count()

	/**
	 * The counter column, the moment column and the moment of this outcome.
	 *
	 * @param Webhook $webhook The webhook, its timestamps already set.
	 *
	 * @return array{0: string, 1: string, 2: \DateTime|null} The columns and the moment.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function columns(Webhook $webhook): array {
		if ($this->success === true) {
			return ['successful_deliveries', 'last_success_at', $webhook->getLastSuccessAt()];
		}

		return ['failed_deliveries', 'last_failure_at', $webhook->getLastFailureAt()];
	}//end columns()
}//end class
