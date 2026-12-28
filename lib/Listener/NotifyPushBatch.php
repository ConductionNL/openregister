<?php

/**
 * NotifyPushBatch: the bulk-import batch entry points of the notify_push listener.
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

use OCA\OpenRegister\Kernel\Contracts\Core\NotifyPushBatchInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;

/**
 * The batch mode of NotifyPushListener, as the import path drives it.
 *
 * A bulk import suppresses the per-object pushes and emits one collection
 * event per (register, schema) pair when it is done. The per-request batch
 * state lives here; NotifyPushListener reads it through an instance, and this
 * class is the entry the import path calls, so that path does not name the
 * listener itself.
 *
 * @spec openspec/changes/add-live-updates/tasks.md#task-4
 */
final class NotifyPushBatch implements NotifyPushBatchInterface {

	/**
	 * Whether batch mode is active this request.
	 *
	 * In batch mode individual object pushes are suppressed; collection events
	 * are accumulated and flushed once via flushBatch().
	 *
	 * @var boolean
	 */
	private static bool $batchMode = false;

	/**
	 * Accumulated (register-slug, schema-slug) pairs during batch mode.
	 *
	 * Keys are composite strings `"{registerSlug}|{schemaSlug}"` to deduplicate.
	 *
	 * @var array<string, array{register: string, schema: string}>
	 */
	private static array $batchedCollections = [];

	/**
	 * Per-request deduplication accumulator.
	 *
	 * Keys are `"{uuid}|{action}"` to prevent double-emitting when the same
	 * object fires the same action more than once in a single request.
	 *
	 * @var array<string, true>
	 */
	private static array $seen = [];

	/**
	 * Constructor.
	 *
	 * @param CollectionHint $hint Sends the flushed collection hints to the recently active users.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function __construct(
		private readonly CollectionHint $hint=new CollectionHint(),
	) {
	}//end __construct()

	/**
	 * Enable or disable batch mode.
	 *
	 * @param bool $enabled True to enable batch mode, false to disable.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/add-live-updates/tasks.md#task-4
	 */
	#[\Override]
	public function setBatchMode(bool $enabled): void {
		self::$batchMode = $enabled;
		if ($enabled === false) {
			self::$batchedCollections = [];
		}
	}//end setBatchMode()

	/**
	 * Whether any (register, schema) pairs have been accumulated in batch mode.
	 *
	 * @return bool True when at least one collection event is pending flush.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	#[\Override]
	public function hasBatchedCollections(): bool {
		return self::$batchedCollections !== [];
	}//end hasBatchedCollections()

	/**
	 * Accumulate a (register-slug, schema-slug) pair directly, bypassing event dispatch.
	 *
	 * @param string $registerSlug The register slug (empty = ignored).
	 * @param string $schemaSlug   The schema slug (empty = ignored).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	#[\Override]
	public function addBatchedCollection(string $registerSlug, string $schemaSlug): void {
		if ($registerSlug === '' || $schemaSlug === '') {
			return;
		}

		self::$batchedCollections[$registerSlug . '|' . $schemaSlug] = [
			'register' => $registerSlug,
			'schema' => $schemaSlug,
		];
	}//end addBatchedCollection()

	/**
	 * Emit one collection event per accumulated (register, schema) pair, to each recently active user, and clear state.
	 *
	 * @param object $queue Resolved IQueue instance.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	#[\Override]
	public function flushBatch(object $queue): void {
		$this->hint->flush(queue: $queue, prefix: MessageChannelsInterface::PUSH_COLLECTION, entries: array_values(self::$batchedCollections));

		self::$batchedCollections = [];
		self::$seen = [];
	}//end flushBatch()

	/**
	 * Whether batch mode is active this request.
	 *
	 * @return bool True while a bulk import holds per-object pushes back.
	 *
	 * @spec openspec/changes/add-live-updates/tasks.md#task-4
	 */
	public function isBatchMode(): bool {
		return self::$batchMode;
	}//end isBatchMode()

	/**
	 * Record a push key, telling whether this request has not pushed it yet.
	 *
	 * @param string $key The `"{uuid}|{action}"` key of one push.
	 *
	 * @return bool True on the first sighting this request, false on a repeat.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function firstSighting(string $key): bool {
		if (isset(self::$seen[$key]) === true) {
			return false;
		}

		self::$seen[$key] = true;
		return true;
	}//end firstSighting()

	/**
	 * Clear batch mode, the accumulated pairs and the seen keys.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	public function reset(): void {
		self::$batchMode = false;
		self::$batchedCollections = [];
		self::$seen = [];
	}//end reset()
}//end class
