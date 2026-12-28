<?php

/**
 * CollectionHint: sends a collection hint to the users who may have a socket open.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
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

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;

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
 * @spec openspec/specs/realtime-updates/spec.md
 */
class CollectionHint {

	/**
	 * Constructor.
	 *
	 * @param RecentlyActiveUsers|null $audience Who the hints go to; null sends no open hint.
	 * @param string                   $prefix   The collection channel prefix the hints are sent on.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function __construct(
		private readonly ?RecentlyActiveUsers $audience=null,
		private readonly string $prefix=MessageChannelsInterface::PUSH_COLLECTION,
	) {
	}//end __construct()

	/**
	 * The collection channel a lifecycle push is also sent on.
	 *
	 * Only a create and a delete change a collection (an update re-renders from its
	 * object channel, avoiding list-refetch storms), and only when both slugs resolved.
	 *
	 * @param string                                                            $prefix  The collection channel prefix.
	 * @param array{action: string, register: string|null, schema: string|null} $payload The push body.
	 *
	 * @return string|null Null when the push has no collection channel.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function channelFor(string $prefix, array $payload): ?string {
		if (in_array($payload['action'], ['create', 'delete'], true) === false
			|| $payload['register'] === null
			|| $payload['schema'] === null
		) {
			return null;
		}

		return $prefix . '-' . $payload['register'] . '-' . $payload['schema'];
	}//end channelFor()

	/**
	 * Hint an open object's collection after a create or delete, on this hint's collection channel.
	 *
	 * The caller decides that the collection is open: an empty reader list means an open schema,
	 * a schema that cannot be found, or an authorization that cannot be resolved, and only the
	 * first is hinted, the other two stay silent (fail-closed). The per-object channel is never
	 * used here.
	 *
	 * @param object                                                            $queue   The notify_push queue.
	 * @param array{action: string, register: string|null, schema: string|null} $payload The lifecycle payload.
	 *
	 * @return bool True when at least one push was queued.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function toOpenCollection(object $queue, array $payload): bool {
		$channel = $this->channelFor(prefix: $this->prefix, payload: $payload);
		if ($channel === null || $this->audience === null) {
			return false;
		}

		$body = ['action' => $payload['action'], 'register' => $payload['register'], 'schema' => $payload['schema']];
		return $this->send(queue: $queue, push: ['users' => $this->audience->userIds(), 'message' => $channel, 'body' => $body]);
	}//end toOpenCollection()

	/**
	 * Flush accumulated import collections, one `batch` hint per (register, schema) pair, on this hint's prefix.
	 *
	 * @param object                                          $queue   The notify_push queue.
	 * @param array<array{register: string, schema: string}> $entries The accumulated pairs.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function flush(object $queue, array $entries): void {
		$users = [];
		if ($this->audience !== null) {
			$users = $this->audience->userIds();
		}

		foreach ($entries as $entry) {
			$channel = $this->prefix . '-' . $entry['register'] . '-' . $entry['schema'];
			$body    = ['action' => 'batch', 'register' => $entry['register'], 'schema' => $entry['schema']];
			if ($users === []) {
				// Legacy user-less push; the push server drops it, kept for an instance without an audience.
				$queue->push('notify_custom', ['message' => $channel, 'body' => $body]);
				continue;
			}

			$this->send(queue: $queue, push: ['users' => $users, 'message' => $channel, 'body' => $body]);
		}
	}//end flush()

	/**
	 * Push one message to each user.
	 *
	 * @param object                                                                   $queue The notify_push queue.
	 * @param array{users: array<string>, message: string, body: array<string, mixed>} $push  The recipients, the channel and the body.
	 *
	 * @return bool True when at least one push was queued.
	 */
	private function send(object $queue, array $push): bool {
		foreach ($push['users'] as $userId) {
			$queue->push('notify_custom', ['user' => $userId, 'message' => $push['message'], 'body' => $push['body']]);
		}

		return $push['users'] !== [];
	}//end send()
}//end class
