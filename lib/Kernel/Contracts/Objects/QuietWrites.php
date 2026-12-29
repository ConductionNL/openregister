<?php

/**
 * The quiet-write scope: object writes whose events tell no person and no other system.
 *
 * A resync or a backfill writes what another system already holds. Its writes
 * are real changes, so the audit trail, the search index, the caches and every
 * listener that keeps derived data right still run. What a quiet write does not
 * do is announce itself: no notification, no activity entry, no webhook, and no
 * object-triggered flow, so a resync of 8,969 Jira cases neither pages their
 * handlers nor echoes every case back to Jira.
 *
 * The scope is ambient, like the write transaction's after-commit queue: the
 * write may happen several calls deep inside a node or a leaf app, and an event
 * constructed anywhere inside the scope reports itself quiet.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Kernel\Contracts\Objects
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Objects;

use OCA\OpenRegister\Event\QuietAwareEvent;
use OCP\EventDispatcher\Event;

/**
 * Opens the quiet-write scope and answers whether an event belongs to it.
 *
 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
 */
final class QuietWrites {

	/**
	 * How many quiet scopes are open in this process.
	 *
	 * Static on purpose: every writer and every event shares the one scope.
	 *
	 * @var integer
	 */
	private static int $depth = 0;

	/**
	 * Run an operation inside the quiet-write scope.
	 *
	 * The scope closes in a `finally`, so a failing write cannot leave every later
	 * write in the process quiet.
	 *
	 * @param callable $operation The writes.
	 *
	 * @return mixed What the operation returned.
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
	 */
	public function during(callable $operation): mixed {
		self::$depth++;
		try {
			return $operation();
		} finally {
			self::$depth--;
		}
	}//end during()

	/**
	 * Whether a quiet scope is open.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
	 */
	public function active(): bool {
		return self::$depth > 0;
	}//end active()

	/**
	 * Whether a listener that tells people or other systems must stay silent on this event.
	 *
	 * True for an object event that was written quietly, also when it is
	 * dispatched later from a job, and for any event dispatched while a quiet
	 * scope is open (a lifecycle transition, a note).
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/flow-runs-can-suppress-events/specs/object-events/spec.md
	 */
	public function silences(Event $event): bool {
		if ($event instanceof QuietAwareEvent && $event->isQuiet() === true) {
			return true;
		}

		return $this->active();
	}//end silences()
}//end class
