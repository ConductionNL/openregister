<?php
/**
 * ObjectWatchCountsInterface: the watcher counts of a page of objects in one ask.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * Counts the watchers of many objects at once, for a list render.
 *
 * Optional beside ObjectWatchMarkersInterface: a list render primes its page once,
 * then asks watcherCount() per row as before; a watcher service without it is
 * asked per row only.
 *
 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
 */
interface ObjectWatchCountsInterface extends ObjectWatchMarkersInterface {

	/**
	 * Count the watchers of these objects in one ask, so watcherCount() answers them from memory.
	 *
	 * The counts hold until the next watch or unwatch in the request, like the other markers.
	 *
	 * @param list<string> $objectUuids The objects' uuids.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function primeWatcherCounts(array $objectUuids): void;
}//end interface
