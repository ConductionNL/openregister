<?php

/**
 * OpenRegister Scheduled Notification Deduplicated Dispatch
 *
 * Dispatches a scheduled rule for one object unless its watched fields are unchanged.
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

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Notifications\Db\DedupeSighting;
use OCA\OpenRegister\Notifications\Db\NotificationDedupeKey;

/**
 * Dispatches a scheduled rule for one matching object, or only touches its
 * dedupe row when the object's fingerprint has not changed since the last
 * dispatch.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class ScheduledDedupedDispatch {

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
	 * Dispatch for the object in hand, or only touch its dedupe row when its fingerprint is unchanged.
	 *
	 * @param ScheduledFire $fire   The rule being fired, with the object's uuid and fingerprint
	 * @param ObjectEntity  $object The object
	 *
	 * @return void
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function dispatchUnlessUnchanged(ScheduledFire $fire, ObjectEntity $object): void {
		$key      = new NotificationDedupeKey(schemaId: $fire->schemaId, ruleKey: $fire->name, objectUuid: $fire->objectUuid);
		$existing = $this->delivery->dedupeMapper->findByKey(key: $key);
		if ($existing === null || (string)$existing->getFingerprint() !== $fire->fingerprint) {
			$this->dispatch(fire: $fire, object: $object);
			return;
		}

		// Fingerprint unchanged: touch seen_at, skip dispatch.
		$this->touchSeen(fire: $fire);
		$fire->deduplicated++;
	}//end dispatchUnlessUnchanged()

	/**
	 * Touch the dedupe state's seen_at for an unchanged fire; a failure is logged, the sweep reclaims it.
	 *
	 * @param ScheduledFire $fire The fire whose fingerprint did not change.
	 *
	 * @return void
	 */
	private function touchSeen(ScheduledFire $fire): void {
		try {
			$this->upsertState(fire: $fire, dispatched: false);
		} catch (\Throwable $e) {
			// Non-fatal — sweep will reclaim eventually.
			$this->delivery->logger->warning(
				message: '[ScheduledNotificationJob] Could not touch the dedupe state, the sweep reclaims it',
				context: [
					'objectUuid' => $fire->objectUuid,
					'exception' => $e->getMessage(),
				]
			);
		}
	}//end touchSeen()

	/**
	 * Dispatch the notification for an object and record it in the dedupe state.
	 *
	 * @param ScheduledFire $fire   The rule being fired, with the object's uuid and fingerprint
	 * @param ObjectEntity  $object The object
	 *
	 * @return void
	 */
	private function dispatch(ScheduledFire $fire, ObjectEntity $object): void {
		try {
			$this->delivery->dispatcher->dispatch($object, 'scheduled', ['notificationName' => $fire->name]);
			$this->upsertState(fire: $fire, dispatched: true);
			$fire->dispatched++;
		} catch (\Throwable $e) {
			$message = '[ScheduledNotificationJob] dispatch failed for object %s: %s';
			$this->delivery->logger->warning(sprintf($message, $fire->objectUuid, $e->getMessage()));
		}
	}//end dispatch()

	/**
	 * Write the dedupe row of the object in hand.
	 *
	 * @param ScheduledFire $fire       The rule being fired, with the object's uuid and fingerprint
	 * @param bool          $dispatched Whether the notification was dispatched now
	 *
	 * @return void
	 */
	private function upsertState(ScheduledFire $fire, bool $dispatched): void {
		$this->delivery->dedupeMapper->upsert(
			key: new NotificationDedupeKey(schemaId: $fire->schemaId, ruleKey: $fire->name, objectUuid: $fire->objectUuid),
			sighting: new DedupeSighting(fingerprint: $fire->fingerprint, now: $fire->seenAt, dispatched: $dispatched)
		);
	}//end upsertState()
}//end class
