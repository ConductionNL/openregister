<?php

/**
 * OpenRegister Scheduled Notification Fire Window
 *
 * The rotating slice of a schema's objects that one scheduled fire handles.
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

/**
 * Bounds one scheduled fire to a rotating window of the schema's objects.
 */
final class ScheduledFireWindow {
	/**
	 * Hard upper bound on the number of objects scanned per (schema, notification)
	 * fire. Acts as a memory/time guard so a single huge schema cannot OOM or stall
	 * the cron run (OPS-6 / PERF-3). When the cap is hit a warning is logged.
	 *
	 * TODO(PERF-3): push the trigger `filter` into SQL (a paged findBySchema with
	 * _filter+_limit in lib/Db/MagicMapper) and add a per-schema watermark for
	 * delta scans, so we no longer load the whole table into PHP and filter
	 * in-memory. Until then this cap bounds the blast radius.
	 *
	 * The pushdown input is the AST from `ScheduledFilterParser`, not the raw
	 * annotation: every operator is a single-column predicate and `all` / `any`
	 * are `AND` / `OR`, so the grammar translates to SQL directly. Two
	 * constraints hold whatever a compiler does with it — reference instants
	 * (`now`, signed durations) must be resolved against the scan's single
	 * `$now` BEFORE compilation, or two rows in one pass can be judged against
	 * different clocks; and a partial pushdown must select a superset that the
	 * in-memory walk then narrows, so that pushing down more never changes which
	 * objects a rule selects.
	 */
	public const MAX_OBJECTS_PER_FIRE = 5000;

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
	 * The slice of objects this run handles.
	 *
	 * Bound the in-memory scan so a pathologically large schema cannot OOM or
	 * stall the cron run (OPS-6 / PERF-3). Excess objects are processed via a
	 * ROTATING window keyed by a persisted per-(schema, notification) offset
	 * cursor: each run handles the next MAX_OBJECTS_PER_FIRE slice and advances
	 * the cursor (wrapping at the end), so every object is eventually swept.
	 *
	 * @param ScheduledFire $fire    The rule being fired
	 * @param array         $objects Every object of the schema
	 *
	 * @return array
	 */
	public function window(ScheduledFire $fire, array $objects): array {
		$total = count($objects);
		if ($total <= self::MAX_OBJECTS_PER_FIRE) {
			return $objects;
		}

		$offset  = $this->readOffset(fire: $fire, total: $total);
		$message = '[ScheduledNotificationJob] schema %d / "%s" returned %d objects; '
			.'processing rotating window [%d, %d) this run (PERF-3 SQL filter pushdown pending)';
		$end     = min($offset + self::MAX_OBJECTS_PER_FIRE, $total);
		$this->delivery->logger->warning(sprintf($message, $fire->schema->getId(), $fire->name, $total, $offset, $end));

		// Advance the cursor for the next run; wrap once the schema is swept.
		$this->writeOffset(fire: $fire, offset: $end % $total);
		return array_slice($objects, $offset, self::MAX_OBJECTS_PER_FIRE);
	}//end window()

	/**
	 * The stored window offset; 0 when unreadable or out of range.
	 *
	 * @param ScheduledFire $fire  The rule being fired
	 * @param int           $total Number of objects of the schema
	 *
	 * @return int
	 */
	private function readOffset(ScheduledFire $fire, int $total): int {
		try {
			$offset = (int)$this->delivery->appConfig->getValueString('openregister', $fire->offsetKey(), '0');
		} catch (\Throwable $e) {
			$offset = 0;
		}

		if ($offset < 0 || $offset >= $total) {
			return 0;
		}

		return $offset;
	}//end readOffset()

	/**
	 * Store the next window offset; a failure only means the window does not advance.
	 *
	 * @param ScheduledFire $fire   The rule being fired
	 * @param int           $offset Offset of the next run
	 *
	 * @return void
	 */
	private function writeOffset(ScheduledFire $fire, int $offset): void {
		try {
			$this->delivery->appConfig->setValueString('openregister', $fire->offsetKey(), (string)$offset);
		} catch (\Throwable $e) {
			$message = '[ScheduledNotificationJob] failed to persist rotation offset for schema %d / "%s": %s';
			$this->delivery->logger->warning(sprintf($message, $fire->schema->getId(), $fire->name, $e->getMessage()));
		}
	}//end writeOffset()
}//end class
