<?php

/**
 * OpenRegister Scheduled Notification Dedupe Retention
 *
 * Drops the dedupe rows of scheduled notifications past the configured retention.
 *
 * @category BackgroundJob
 * @package  OCA\OpenRegister\BackgroundJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\BackgroundJob;

use DateTime;
use DateTimeImmutable;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeStateMapper;

/**
 * Drops dedupe rows last seen before the configured retention, so an object
 * that no longer matches any rule does not keep its state forever.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ScheduledDedupeRetention {

	/**
	 * Constructor.
	 *
	 * @param ScheduledNotificationDelivery $delivery Dispatcher, dedup state, app config and logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ScheduledNotificationDelivery $delivery,
	) {
	}//end __construct()

	/**
	 * Drop dedup rows whose `seen_at` is older than the configured retention.
	 *
	 * @param DateTimeImmutable $nowDt Logical "now" for this scan pass.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) DateTime::createFromFormat is PHP's own static constructor.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function sweep(DateTimeImmutable $nowDt): void {
		$days = $this->retentionDays();
		if ($days <= 0) {
			return;
		}

		$cutoff = DateTime::createFromImmutable($nowDt);
		$cutoff->modify(sprintf('-%d days', $days));

		$this->delivery->dedupeMapper->deleteSeenBefore(cutoff: $cutoff);
	}//end sweep()

	/**
	 * Configured dedupe retention in days; the mapper's default when unreadable.
	 *
	 * @return int
	 */
	private function retentionDays(): int {
		$default = (string)NotificationDedupeStateMapper::DEFAULT_RETENTION_DAYS;
		try {
			return (int)$this->delivery->appConfig->getValueString('openregister', 'notification_dedupe_retention_days', $default);
		} catch (\Throwable $e) {
			return NotificationDedupeStateMapper::DEFAULT_RETENTION_DAYS;
		}
	}//end retentionDays()
}//end class
