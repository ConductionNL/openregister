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
 * The frames are static on purpose: the frame is opened by the save handler and
 * the work is queued deep inside the mapper, and both run in the same request.
 * Callers reach them through an instance (`new AfterCommitQueue()`), which holds
 * no state of its own.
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
	 * Per open frame, the work that runs once the transaction ends, committed or rolled back.
	 *
	 * @var list<list<callable>>
	 */
	private static array $settled = [];

	/**
	 * Whether a write transaction frame is open.
	 *
	 * @return bool True while work handed in waits for a commit.
	 */
	public function isOpen(): bool {
		return self::$frames !== [];
	}//end isOpen()

	/**
	 * Open a frame for a transaction or savepoint that just began.
	 *
	 * @return void
	 */
	public function open(): void {
		self::$frames[]  = [];
		self::$settled[] = [];
	}//end open()

	/**
	 * Run the work after the open transaction commits, or now when none is open.
	 *
	 * @param callable $work The work.
	 *
	 * @return void
	 */
	public function defer(callable $work): void {
		if (self::$frames === []) {
			$work();
			return;
		}

		self::$frames[array_key_last(self::$frames)][] = $work;
	}//end defer()

	/**
	 * Run the work once the open transaction ends, whether it commits or rolls back; now when none is open.
	 *
	 * For records that belong to a refusal rather than to the write: a write held
	 * for approval throws out of the save, so its transaction rolls back, but the
	 * pending change and its approval tasks must stay.
	 *
	 * @param callable $work The work.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/approval-workflow/spec.md#requirement-an-approval-chain-can-hold-a-change-until-it-is-approved
	 */
	public function afterSettle(callable $work): void {
		if (self::$frames === []) {
			$work();
			return;
		}

		self::$settled[array_key_last(self::$settled)][] = $work;
	}//end afterSettle()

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
	public function commit(): void {
		$work    = array_pop(self::$frames) ?? [];
		$settled = array_pop(self::$settled) ?? [];
		if (self::$frames !== []) {
			$outer = array_key_last(self::$frames);
			self::$frames[$outer]  = array_merge(self::$frames[$outer], $work);
			self::$settled[$outer] = array_merge(self::$settled[$outer], $settled);
			return;
		}

		self::runAll(work: array_merge($work, $settled));
	}//end commit()

	/**
	 * Run every piece of work, then rethrow the first failure.
	 *
	 * @param list<callable> $work The work.
	 *
	 * @return void
	 *
	 * @throws Throwable The first failure of the work that ran.
	 */
	private static function runAll(array $work): void {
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
	}//end runAll()

	/**
	 * Close the innermost frame after its rollback; its work is dropped, its afterSettle() work kept.
	 *
	 * The kept work moves to the enclosing frame, or runs when this was the outermost one.
	 *
	 * @return void
	 *
	 * @throws Throwable The first failure of the kept work that ran.
	 */
	public function rollBack(): void {
		array_pop(self::$frames);
		$settled = array_pop(self::$settled) ?? [];
		if (self::$settled !== []) {
			$outer = array_key_last(self::$settled);
			self::$settled[$outer] = array_merge(self::$settled[$outer], $settled);
			return;
		}

		self::runAll(work: $settled);
	}//end rollBack()

	/**
	 * Drop every frame. For tests and for a worker that starts a new request.
	 *
	 * @return void
	 */
	public function reset(): void {
		self::$frames  = [];
		self::$settled = [];
	}//end reset()
}//end class
