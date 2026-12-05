<?php

/**
 * Work that may only happen once an object write has committed.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use Throwable;

/**
 * A request-scoped queue of work held back until the write transaction commits.
 *
 * The save path opens a frame when it begins its transaction (or savepoint) and
 * closes it with commit() or rollBack(). Work handed to defer() while a frame is
 * open waits: an inner commit hands it to the enclosing frame, the outermost
 * commit runs it, and any rollback drops it, so a rolled-back write never leaves
 * a queued job behind. Outside a frame the work runs at once, as before.
 *
 * Static on purpose: the frame is opened by the save handler and the work is
 * queued deep inside the mapper, and both run in the same request.
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */
final class AfterCommitQueue {

	/**
	 * The work of each open frame, outermost first.
	 *
	 * @var list<list<callable>>
	 */
	private static array $frames = [];

	/**
	 * Whether a write transaction frame is open.
	 *
	 * @return bool True while work handed in waits for a commit.
	 */
	public static function isOpen(): bool {
		return self::$frames !== [];
	}//end isOpen()

	/**
	 * Open a frame for a transaction or savepoint that just began.
	 *
	 * @return void
	 */
	public static function open(): void {
		self::$frames[] = [];
	}//end open()

	/**
	 * Run the work after the open transaction commits, or now when none is open.
	 *
	 * @param callable $work The work.
	 *
	 * @return void
	 */
	public static function defer(callable $work): void {
		if (self::$frames === []) {
			$work();
			return;
		}

		self::$frames[array_key_last(self::$frames)][] = $work;
	}//end defer()

	/**
	 * Close the innermost frame after its commit; the outermost one runs its work.
	 *
	 * Every piece of work runs even when an earlier one throws; the first failure
	 * is rethrown afterwards.
	 *
	 * @return void
	 *
	 * @throws Throwable The first failure of the work that ran.
	 */
	public static function commit(): void {
		$work = array_pop(self::$frames) ?? [];
		if (self::$frames !== []) {
			$outer = array_key_last(self::$frames);
			self::$frames[$outer] = array_merge(self::$frames[$outer], $work);
			return;
		}

		$failure = null;
		foreach ($work as $piece) {
			try {
				$piece();
			} catch (Throwable $e) {
				$failure ??= $e;
			}
		}

		if ($failure !== null) {
			throw $failure;
		}
	}//end commit()

	/**
	 * Close the innermost frame after its rollback; its work is dropped.
	 *
	 * @return void
	 */
	public static function rollBack(): void {
		array_pop(self::$frames);
	}//end rollBack()

	/**
	 * Drop every frame. For tests and for a worker that starts a new request.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$frames = [];
	}//end reset()
}//end class
