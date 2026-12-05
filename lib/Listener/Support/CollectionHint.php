<?php

/**
 * CollectionHint: sends a collection hint to the users who may have a socket open.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener\Support;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Push\PushChannels;
use OCA\OpenRegister\Service\Object\ObjectReadersInterface;

/**
 * The collection hints that name no reader groups: an open object's create or
 * delete, and an import's flush.
 *
 * The push server refuses a custom message without a `user`, so each hint goes
 * to every recently active user in turn. The body names the collection and the
 * action, never an object; what a user may see is decided when the client
 * refetches through the RBAC-filtered API. Without an audience the open hint
 * sends nothing and the flush falls back to one user-less push.
 *
 * @spec openspec/changes/dashboard-live-updates/specs/realtime-updates/spec.md
 */
class CollectionHint {

	/**
	 * Constructor.
	 *
	 * @param RecentlyActiveUsers|null $audience Who the hints go to; null sends no open hint.
	 *
	 * @spec openspec/changes/dashboard-live-updates/specs/realtime-updates/spec.md
	 */
	public function __construct(
		private readonly ?RecentlyActiveUsers $audience=null,
	) {
	}//end __construct()

	/**
	 * The collection channel a lifecycle push is also sent on.
	 *
	 * Only a create and a delete change a collection (an update re-renders from its
	 * object channel, avoiding list-refetch storms), and only when both slugs resolved.
	 *
	 * @param array{action: string, register: string|null, schema: string|null} $payload The push body.
	 *
	 * @return string|null Null when the push has no collection channel.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function channelFor(array $payload): ?string {
		if (in_array($payload['action'], ['create', 'delete'], true) === false
			|| $payload['register'] === null
			|| $payload['schema'] === null
		) {
			return null;
		}

		return PushChannels::OR_COLLECTION . '-' . $payload['register'] . '-' . $payload['schema'];
	}//end channelFor()

	/**
	 * Hint an open object's collection after a create or delete.
	 *
	 * An empty reader list means an open schema, a schema that cannot be found, or an
	 * authorization that cannot be resolved; only the first is hinted, the other two
	 * stay silent (fail-closed). The per-object channel is never used here.
	 *
	 * @param object                                         $queue   The notify_push queue.
	 * @param ObjectReadersInterface                         $readers Tells an open object apart.
	 * @param ObjectEntity                                   $object  The object.
	 * @param string|null                                    $channel The collection channel, null when the action has none.
	 * @param array{action: string, register: string|null, schema: string|null} $payload The lifecycle payload.
	 *
	 * @return bool True when at least one push was queued.
	 *
	 * @spec openspec/changes/dashboard-live-updates/specs/realtime-updates/spec.md
	 */
	public function toOpenCollection(
		object $queue,
		ObjectReadersInterface $readers,
		ObjectEntity $object,
		?string $channel,
		array $payload
	): bool {
		if ($channel === null || $this->audience === null || $readers->readsAreOpen(object: $object) === false) {
			return false;
		}

		$body = ['action' => $payload['action'], 'register' => $payload['register'], 'schema' => $payload['schema']];
		return $this->send(queue: $queue, users: $this->audience->userIds(), channel: $channel, body: $body);
	}//end toOpenCollection()

	/**
	 * Flush accumulated import collections, one `batch` hint per (register, schema) pair.
	 *
	 * @param object                                          $queue   The notify_push queue.
	 * @param array<array{register: string, schema: string}> $entries The accumulated pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/dashboard-live-updates/specs/realtime-updates/spec.md
	 */
	public function flush(object $queue, array $entries): void {
		$users = [];
		if ($this->audience !== null) {
			$users = $this->audience->userIds();
		}

		foreach ($entries as $entry) {
			$channel = PushChannels::OR_COLLECTION . '-' . $entry['register'] . '-' . $entry['schema'];
			$body    = ['action' => 'batch', 'register' => $entry['register'], 'schema' => $entry['schema']];
			if ($users === []) {
				// Legacy user-less push; the push server drops it, kept for an instance without an audience.
				$queue->push('notify_custom', ['message' => $channel, 'body' => $body]);
				continue;
			}

			$this->send(queue: $queue, users: $users, channel: $channel, body: $body);
		}
	}//end flush()

	/**
	 * Push one message to each user.
	 *
	 * @param object               $queue   The notify_push queue.
	 * @param array<string>        $users   The recipients.
	 * @param string               $channel The channel.
	 * @param array<string, mixed> $body    The body.
	 *
	 * @return bool True when at least one push was queued.
	 */
	private function send(object $queue, array $users, string $channel, array $body): bool {
		foreach ($users as $userId) {
			$queue->push('notify_custom', ['user' => $userId, 'message' => $channel, 'body' => $body]);
		}

		return $users !== [];
	}//end send()
}//end class
