<?php

/**
 * The per-request follow and follower-count memos of WatcherService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Notifications\Db\WatcherMapperInterface;

/**
 * What the caller follows and how many follow each object, loaded once per request (split out of WatcherService).
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class WatcherMemos {
	/**
	 * What the current user follows, loaded once per request: uuid to whether
	 * that follow notifies.
	 *
	 * `@self.watching` is rendered on every row of every list, so reading it
	 * per row would be an N+1 on the hot read path. Null until first read.
	 *
	 * @var array<string, bool>|null
	 */
	private ?array $watchedByCallerMemo = null;

	/**
	 * Watcher counts per object uuid, loaded once per request.
	 *
	 * @var array<string, int>|null
	 */
	private ?array $countsMemo = null;

	/**
	 * Whether the grouped count map is complete, or hit its cap.
	 *
	 * @var boolean
	 */
	private bool $countsComplete = true;

	/**
	 * Exact watcher counts of the objects a list render primed, by uuid.
	 *
	 * @var array<string, int>
	 */
	private array $primedCounts = [];

	/**
	 * Constructor.
	 *
	 * @param WatcherStore $store The watcher rows and the log.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly WatcherStore $store,
	) {
	}//end __construct()

	/**
	 * The per-request map of what the caller follows.
	 *
	 * @param string|null $uid The signed-in user, null when there is none.
	 *
	 * @return array<string, bool> Uuid to whether that follow notifies.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function watchedSet(?string $uid): array {
		if ($this->watchedByCallerMemo !== null) {
			return $this->watchedByCallerMemo;
		}

		$this->watchedByCallerMemo = $this->followsOf(uid: $uid);

		return $this->watchedByCallerMemo;
	}//end watchedSet()

	/**
	 * What the caller follows, with each follow's notify switch.
	 *
	 * Private: the `_watching=true` lens is an `EXISTS` in the query
	 * (SearchQueryHandler explains why), so the only caller of this is the
	 * per-request memo above.
	 *
	 * @param string|null $uid The signed-in user, null when there is none.
	 *
	 * @return array<string, bool> Uuid to notify; empty when anonymous.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-a-user-can-watch-an-object-they-may-read
	 */
	private function followsOf(?string $uid): array {
		if ($uid === null || $uid === '') {
			return [];
		}

		try {
			return $this->store->mapper->notifyMapForUser(userId: $uid);
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] follow lookup failed for "%s": %s', $uid, $e->getMessage())
			);
			return [];
		}
	}//end followsOf()

	/**
	 * How many users follow an object: primed, from the grouped map, or counted on its own.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return int The number of followers.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function count(string $objectUuid): int {
		if ($objectUuid === '') {
			return 0;
		}

		if (array_key_exists($objectUuid, $this->primedCounts) === true) {
			return $this->primedCounts[$objectUuid];
		}

		$counts = $this->countMap();
		if (array_key_exists($objectUuid, $counts) === true) {
			return $counts[$objectUuid];
		}

		// Absent from a COMPLETE map means "nobody watches it", which is a real
		// zero. Absent from a map that hit its cap means "not loaded", and the
		// only honest answer is to go and count that one object.
		if ($this->countsComplete === true) {
			return 0;
		}

		try {
			return $this->store->mapper->countForObject(objectUuid: $objectUuid);
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] watcher count failed for "%s": %s', $objectUuid, $e->getMessage())
			);
			return 0;
		}
	}//end count()

	/**
	 * Load the exact follower counts of a page of objects in one query.
	 *
	 * @param array<int, string> $objectUuids The objects on the page.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function prime(array $objectUuids): void {
		$wanted = array_values(array_filter(
			array_unique($objectUuids),
			fn (string $uuid): bool => $uuid !== '' && array_key_exists($uuid, $this->primedCounts) === false
		));
		if ($wanted === []) {
			return;
		}

		try {
			$counts = $this->store->mapper->countsForObjects(objectUuids: $wanted);
		} catch (\Throwable $e) {
			$this->store->logger->warning(sprintf('[WatcherService] watcher counts for a page failed: %s', $e->getMessage()));
			return;
		}

		foreach ($wanted as $uuid) {
			$this->primedCounts[$uuid] = ($counts[$uuid] ?? 0);
		}
	}//end prime()

	/**
	 * The per-request map of watcher counts.
	 *
	 * @return array<string, int> Uuid to count.
	 */
	private function countMap(): array {
		if ($this->countsMemo !== null) {
			return $this->countsMemo;
		}

		try {
			$counts = $this->store->mapper->countsByObject();
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] watcher count map failed: %s', $e->getMessage())
			);
			$counts = [];
		}

		$this->countsComplete = (count($counts) < WatcherMapperInterface::COUNT_MAP_LIMIT);
		$this->countsMemo = $counts;

		return $counts;
	}//end countMap()

	/**
	 * Drop the per-request memos after a write.
	 *
	 * Both memos answer "as of the start of this request". A write during the
	 * request makes both of them wrong, and a stale follow marker on the very
	 * response that confirms the follow is the one bug a reader would report.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function forget(): void {
		$this->watchedByCallerMemo = null;
		$this->countsMemo = null;
		$this->primedCounts = [];
	}//end forget()
}//end class
