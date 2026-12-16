<?php

/**
 * WatcherCountsInterface: one role of WatcherMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Notifications
 * @package  OCA\OpenRegister\Notifications\Db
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

namespace OCA\OpenRegister\Notifications\Db;

/**
 * Count the followers of objects, one at a time or grouped.
 */
interface WatcherCountsInterface {

	/**
	 * How many rows the grouped watcher-count query will load in one pass.
	 *
	 * `@self.watcherCount` is rendered per row, so a count query per rendered
	 * object would be an N+1. Instead the counts are loaded once per request,
	 * grouped. The cap keeps that one query bounded: past it the caller falls
	 * back to counting a single object at a time, which is slower but never
	 * unbounded in memory.
	 *
	 * @var integer
	 */
	public const COUNT_MAP_LIMIT = 5000;

	/**
	 * Watcher counts per object, in one grouped pass.
	 *
	 * @param int $limit How many object rows to load at most.
	 *
	 * @return array<string, int> Object uuid to watcher count.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function countsByObject(int $limit = self::COUNT_MAP_LIMIT): array;

	/**
	 * How many users watch one object.
	 *
	 * @param string $objectUuid The watched object's uuid.
	 *
	 * @return integer The number of watchers.
	 *
	 * @spec openspec/specs/object-interactions/spec.md
	 */
	public function countForObject(string $objectUuid): int;

	/**
	 * How many users watch each of these objects, in one grouped query per 1000 uuids.
	 *
	 * @param list<string> $objectUuids The watched objects' uuids.
	 *
	 * @return array<string, int> Object uuid to watcher count; an object nobody watches is absent.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function countsForObjects(array $objectUuids): array;
}//end interface
