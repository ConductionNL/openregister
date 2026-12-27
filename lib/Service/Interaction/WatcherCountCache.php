<?php

/**
 * WatcherCountCache — the watcher counts of objects, as one request knows them.
 *
 * Counts come from a list render's primed page, else from the grouped count map
 * loaded once per request, else from counting the one object. Every read failure
 * is logged and answers zero.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

use OCA\OpenRegister\Notifications\Db\WatcherMapperInterface;

/**
 * Per-request watcher counts by object uuid.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class WatcherCountCache {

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
	 * @param WatcherStore $store The watcher mapper and the logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly WatcherStore $store,
	) {
	}//end __construct()

	/**
	 * How many users watch one object.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return integer The watcher count.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function count(string $objectUuid): int {
		if ($objectUuid === '') {
			return 0;
		}

		return ($this->knownCount(objectUuid: $objectUuid) ?? $this->countOneObject(objectUuid: $objectUuid));
	}//end count()

	/**
	 * An object's watcher count as this request already knows it: primed, or from the count map.
	 *
	 * @param string $objectUuid The object's uuid, not empty.
	 *
	 * @return integer|null The count, or null when the capped map did not load this object.
	 */
	private function knownCount(string $objectUuid): ?int {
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

		return null;
	}//end knownCount()

	/**
	 * Count the watchers of one object with its own query; zero, logged, when the count fails.
	 *
	 * @param string $objectUuid The object's uuid.
	 *
	 * @return integer The watcher count.
	 */
	private function countOneObject(string $objectUuid): int {
		try {
			return (int)array_sum($this->store->mapper->countsForObjects(objectUuids: [$objectUuid]));
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] watcher count failed for "%s": %s', $objectUuid, $e->getMessage())
			);
			return 0;
		}
	}//end countOneObject()

	/**
	 * Count the watchers of a page of objects in one indexed query, so watcherCount() answers them from memory.
	 *
	 * Exact for every primed uuid (absent from the answer means nobody watches it),
	 * so a page never falls back to one count per row once the whole-table map is
	 * past its cap, and never groups the whole table for a page. A failed count
	 * leaves the uuids to watcherCount()'s own path.
	 *
	 * @param list<string> $objectUuids The objects' uuids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function prime(array $objectUuids): void {
		$wanted = $this->unprimed(objectUuids: $objectUuids);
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
	 * The distinct, non-empty uuids whose watcher count is not primed yet.
	 *
	 * @param list<string> $objectUuids The objects' uuids.
	 *
	 * @return list<string> The uuids still to count, in first-seen order.
	 */
	private function unprimed(array $objectUuids): array {
		return array_values(array_filter(
			array_unique($objectUuids),
			fn (string $uuid): bool => $uuid !== '' && array_key_exists($uuid, $this->primedCounts) === false
		));
	}//end unprimed()

	/**
	 * The per-request map of watcher counts.
	 *
	 * @return array<string, int> Uuid to count.
	 */
	private function countMap(): array {
		if ($this->countsMemo !== null) {
			return $this->countsMemo;
		}

		$counts = $this->loadCountMap();

		$this->countsComplete = (count($counts) < WatcherMapperInterface::COUNT_MAP_LIMIT);
		$this->countsMemo = $counts;

		return $counts;
	}//end countMap()

	/**
	 * Read the capped whole-table map of watcher counts; empty, logged, when the read fails.
	 *
	 * @return array<string, int> Uuid to count.
	 */
	private function loadCountMap(): array {
		try {
			return $this->store->mapper->countsByObject();
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] watcher count map failed: %s', $e->getMessage())
			);
			return [];
		}
	}//end loadCountMap()

	/**
	 * Drop what this request knows, after a follow was added or removed.
	 *
	 * @return void
	 */
	public function forget(): void {
		$this->countsMemo = null;
		$this->primedCounts = [];
	}//end forget()
}//end class
