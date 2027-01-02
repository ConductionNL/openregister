<?php

/**
 * OpenRegister NestedSaveTransaction
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Db\AfterCommitQueue;
use OCP\IDBConnection;
use Throwable;

/**
 * Runs a save that writes nested objects as one database transaction.
 *
 * The outermost nested save opens the transaction; every save made while it is
 * open runs in a savepoint of its own, so a nested failure the cascade swallows
 * undoes only that nested object, and a failure that reaches the outermost
 * save undoes the parent, every nested object and every orphan cleanup.
 *
 * Work handed to AfterCommitQueue while the transaction is open (the deferred
 * object-event job) runs after the outermost commit and is dropped on rollback.
 *
 * Table creation and column syncs are DDL, which commits an open transaction
 * on MySQL and MariaDB. The caller heals the tables a nested save writes to
 * before the transaction opens, through the `$heal` callable.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class NestedSaveTransaction {

	/**
	 * How many saves of this transaction are running, outermost included.
	 *
	 * @var integer
	 */
	private int $depth = 0;

	/**
	 * Build the runner.
	 *
	 * @param IDBConnection|null $db The connection, or null when none is wired (the save then runs as before).
	 */
	public function __construct(private readonly ?IDBConnection $db) {
	}//end __construct()

	/**
	 * Whether a nested save transaction is open.
	 *
	 * @return bool True while a save inside the transaction runs.
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function isOpen(): bool {
		return $this->depth > 0;
	}//end isOpen()

	/**
	 * Run a save, transactionally when it opens or joins a nested save.
	 *
	 * @param bool     $opens Whether this save writes nested objects and may open the transaction.
	 * @param callable $heal  Heals the tables the save writes to; runs only before a new transaction opens.
	 * @param callable $save  The save; its return value is returned.
	 *
	 * @return mixed What the save returns.
	 *
	 * @throws Throwable Whatever the save throws, after its writes are rolled back.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The caller decides whether this save opens a transaction
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function run(bool $opens, callable $heal, callable $save): mixed {
		if ($this->db === null || ($this->isOpen() === false && $opens === false)) {
			return $save();
		}

		$this->open(db: $this->db, heal: $heal);
		$result = $this->saveInside(db: $this->db, save: $save);

		// Outside the try: work queued for after the commit runs only now, and its failure must not roll back a committed write.
		(new AfterCommitQueue())->commit();
		return $result;
	}//end run()

	/**
	 * Run the save one level deeper in the open transaction: commit it, or roll it back with its after-commit work and rethrow.
	 *
	 * @param IDBConnection $db   The connection.
	 * @param callable      $save The save.
	 *
	 * @return mixed The save's result.
	 *
	 * @throws Throwable Whatever the save or the commit threw, after the rollback.
	 */
	private function saveInside(IDBConnection $db, callable $save): mixed {
		$this->depth++;
		try {
			$result = $save();
			$db->commit();
		} catch (Throwable $e) {
			$db->rollBack();
			(new AfterCommitQueue())->rollBack();
			throw $e;
		} finally {
			$this->depth--;
		}

		return $result;
	}//end saveInside()

	/**
	 * Open this save's transaction, or its savepoint when one is already open.
	 *
	 * Only the outermost transaction heals the tables first and takes SQLite's write lock.
	 *
	 * @param IDBConnection $db   The connection.
	 * @param callable      $heal Heals the tables the save writes to.
	 *
	 * @return void
	 *
	 * @throws Throwable When SQLite's write lock cannot be taken; the transaction is rolled back first.
	 *
	 * @spec exclude Private step of run(); behaviour covered through run().
	 */
	private function open(IDBConnection $db, callable $heal): void {
		$outermost = ($this->isOpen() === false && $db->inTransaction() === false);
		if ($outermost === true) {
			$heal();
		}

		$db->beginTransaction();
		if ($outermost === true) {
			self::reserveWriteLock(db: $db);
		}

		(new AfterCommitQueue())->open();
	}//end open()

	/**
	 * Take SQLite's write lock as the outermost transaction opens.
	 *
	 * SQLite opens a transaction without a lock. A save reads first, which takes
	 * the shared lock, and then writes, which needs the write lock. When another
	 * request writes in between, SQLite cannot wait (each side holds what the
	 * other needs) and the write fails at once with "database is locked". A
	 * write that touches no row takes the write lock up front, before the save
	 * reads anything, so a second save waits its turn at this point instead.
	 * Other databases lock per row and need nothing here. When the lock cannot be
	 * taken (the wait timed out), the transaction just opened is rolled back
	 * before the error is rethrown, so no later save inherits it.
	 *
	 * @param IDBConnection $db The connection whose transaction just opened.
	 *
	 * @return void
	 *
	 * @throws Throwable When the write lock cannot be taken; the transaction is rolled back first.
	 *
	 * @spec exclude Private lock helper of a defect fix (#18966); behaviour covered through run().
	 */
	private static function reserveWriteLock(IDBConnection $db): void {
		if ($db->getDatabaseProvider() !== IDBConnection::PLATFORM_SQLITE) {
			return;
		}

		try {
			$db->executeStatement('DELETE FROM *PREFIX*appconfig WHERE 1 = 0');
		} catch (Throwable $e) {
			$db->rollBack();
			throw $e;
		}
	}//end reserveWriteLock()
}//end class
