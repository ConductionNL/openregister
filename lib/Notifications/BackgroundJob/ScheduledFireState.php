<?php

/**
 * OpenRegister Scheduled Notification Fire State
 *
 * When each scheduled notification rule last fired, kept in the distributed cache.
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

use OCP\ICache;

/**
 * Decides whether a scheduled rule is due and records that it fired.
 *
 * Without a cache no rule is due: firing every 60 seconds is worse than skipping.
 */
final class ScheduledFireState {

	/**
	 * Constructor.
	 *
	 * @param ICache|null                   $cache    The state cache, or null when none could be created.
	 * @param ScheduledNotificationDelivery $delivery Dispatcher, dedup state, app config and logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ?ICache $cache,
		private readonly ScheduledNotificationDelivery $delivery,
	) {
	}//end __construct()

	/**
	 * Whether the rule's interval has elapsed since it last fired.
	 *
	 * Without a state cache the rule never fires: firing every 60 seconds is
	 * worse than skipping.
	 *
	 * @param ScheduledFire $fire The rule
	 *
	 * @return bool
	 */
	public function isDue(ScheduledFire $fire): bool {
		if ($this->cache === null) {
			return false;
		}

		$last = $this->cache->get($this->stateKey(fire: $fire));
		if (is_int($last) === false && is_string($last) === false) {
			return true;
		}

		return ((int)$last + (int)$fire->trigger['intervalSec']) <= $fire->nowDt->getTimestamp();
	}//end isDue()

	/**
	 * Record the fire time, with a 30 day TTL so monthly schedules survive eviction.
	 *
	 * @param ScheduledFire $fire The rule that fired
	 *
	 * @return void
	 */
	public function markFired(ScheduledFire $fire): void {
		if ($this->cache === null) {
			return;
		}

		try {
			$this->cache->set($this->stateKey(fire: $fire), $fire->nowDt->getTimestamp(), (60 * 60 * 24 * 30));
		} catch (\Throwable $e) {
			// The cache only suppresses repeats; a lost write is not escalated.
			$this->delivery->logger->debug(
				message: '[ScheduledNotificationJob] Could not mark the fire in the state cache',
				context: [
					'exception' => $e->getMessage(),
				]
			);
		}
	}//end markFired()

	/**
	 * Cache key of a rule's last fire time.
	 *
	 * @param ScheduledFire $fire The rule
	 *
	 * @return string
	 */
	private function stateKey(ScheduledFire $fire): string {
		return sprintf('sched:%d:%s', $fire->schemaId, $fire->name);
	}//end stateKey()
}//end class
