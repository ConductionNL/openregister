<?php

/**
 * Watcher recipients of the notification resolver: the followers of an object who may still read it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectWatchersInterface;
use OCP\IServerContainer;
use Psr\Log\LoggerInterface;

/**
 * Resolves an object's watchers, checking read at dispatch time and healing the subscription list.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-rule-may-address-the-objects-watchers
 */
final class WatcherRecipients {

	/**
	 * Constructor.
	 *
	 * @param IServerContainer|null $serverContainer Container the watcher services come from; null disables the kind.
	 * @param LoggerInterface       $logger          Logger for resolution diagnostics.
	 */
	public function __construct(
		private readonly ?IServerContainer $serverContainer,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve the object's watchers, checking read at DISPATCH time.
	 *
	 * Two things happen here and both matter.
	 *
	 * The read check runs now, not when the person subscribed. Group membership
	 * changes; a case becomes sensitive. Checking only at subscribe time would
	 * leave a standing subscription that keeps delivering after the access that
	 * justified it is gone, which is the exact leak this recipient kind would
	 * otherwise introduce.
	 *
	 * And the list HEALS: a watcher who has lost read is not merely skipped, the
	 * subscription is removed, so the object's audience stops carrying people
	 * who are not in it. The removal is best-effort and never blocks a dispatch.
	 *
	 * An EMPTY readable-user list means "no targeted audience" — the schema's
	 * read rule is open, or the authorization could not be resolved and the
	 * evaluator failed closed by returning nothing. Neither is evidence that a
	 * particular watcher lost access, so nothing is dropped in that case and
	 * every watcher is kept.
	 *
	 * @param ObjectEntity $object The triggering object.
	 *
	 * @return array<int, string> The watching uids that may still read the object.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-notification-rule-may-address-the-objects-watchers
	 */
	public function resolveWatcherRecipients(ObjectEntity $object): array {
		if ($this->serverContainer === null) {
			return [];
		}

		try {
			return $this->readableWatchers(object: $object);
		} catch (\Throwable $e) {
			// Fail CLOSED: an unresolvable watcher list tells nobody rather than
			// telling everybody.
			$this->logger->warning(
				sprintf('[NotificationRecipientResolver] watcher resolution failed: %s', $e->getMessage())
			);
			return [];
		}//end try
	}//end resolveWatcherRecipients()

	/**
	 * The object's watchers who may still read it, dropping the subscriptions of those who lost read.
	 *
	 * @param ObjectEntity $object The triggering object.
	 *
	 * @return array<int, string> The watching uids that may still read the object; all of them when
	 *                            the readable-user list is empty (no targeted audience).
	 *
	 * @throws \Throwable When the watchers or the read rule cannot be resolved.
	 */
	private function readableWatchers(ObjectEntity $object): array {
		$watchers = $this->serverContainer->get(ObjectWatchersInterface::class);
		$uids = $watchers->watcherUids(objectUuid: (string)$object->getUuid());
		// No watchers, or no per-user read restriction: nothing to drop.
		$readable = $this->readableUsersFor(object: $object, watcherUids: $uids);
		if ($readable === []) {
			return $uids;
		}

		$split = $this->splitByReadable(uids: $uids, readable: $readable);
		if ($split['lost'] !== []) {
			$watchers->dropWatchers(objectUuid: (string)$object->getUuid(), userIds: $split['lost']);
		}

		return $split['kept'];
	}//end readableWatchers()

	/**
	 * The users who may read the object, looked up only when it has watchers.
	 *
	 * @param ObjectEntity $object      The object.
	 * @param list<string> $watcherUids Its watchers.
	 *
	 * @return array The readable-by users; [] when there are no watchers or no restriction.
	 */
	private function readableUsersFor(ObjectEntity $object, array $watcherUids): array {
		if ($watcherUids === []) {
			return [];
		}

		return $this->serverContainer->get(ObjectAccessInterface::class)
			->getReadableByUsers(object: $object);
	}//end readableUsersFor()

	/**
	 * Split watcher uids into those that may read the object and those that may not, keeping their order.
	 *
	 * @param array<int, string> $uids     The watching uids.
	 * @param array<int, string> $readable The uids the object's read rule names.
	 *
	 * @return array{kept: array<int, string>, lost: array<int, string>}
	 */
	private function splitByReadable(array $uids, array $readable): array {
		$kept = [];
		$lost = [];
		foreach ($uids as $uid) {
			if (in_array($uid, $readable, true) === true) {
				$kept[] = $uid;
				continue;
			}

			$lost[] = $uid;
		}

		return ['kept' => $kept, 'lost' => $lost];
	}//end splitByReadable()
}//end class

