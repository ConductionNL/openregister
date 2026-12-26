<?php

/**
 * MagicTableBuildLock: one request at a time builds or alters a magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\IDBConnection;
use OCP\IMemcache;

/**
 * A database lock per magic table, held while the table is created or synced.
 *
 * The first writes to a new register+schema all find no table and all create
 * it. `CREATE TABLE IF NOT EXISTS` is not safe against concurrent creators on
 * PostgreSQL, and a request that finds the table while its creator is still
 * adding indexes starts a column sync of its own. Holding this lock around
 * the whole build makes the others wait and then find the finished table.
 *
 * The lock is held in the shared memory cache when one is configured: an
 * atomic add with an expiry, released by compare-and-delete. It holds across
 * web servers (Redis or Memcached) and does not depend on which database
 * connection a statement runs on. A PostgreSQL session advisory lock does: a
 * pooler in transaction mode (PgBouncer) sends the lock and the unlock to
 * different server connections, the unlock misses, and every later builder of
 * that table waits forever on a lock nobody will release.
 *
 * Without a memory cache the database lock is used as before: a PostgreSQL
 * session advisory lock, or a MySQL/MariaDB named lock. SQLite allows one
 * writer at a time already and other platforms run unlocked.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicTableBuildLock {

	/**
	 * Seconds MySQL and MariaDB wait for the lock before giving up.
	 */
	public const WAIT_SECONDS = '30';

	/**
	 * Seconds a memory-cache lock lives when its holder dies before releasing it.
	 */
	public const LEASE_SECONDS = 120;

	/**
	 * Microseconds a waiter sleeps between two tries for the memory-cache lock.
	 */
	public const POLL_MICROSECONDS = 50000;

	/**
	 * Build the lock.
	 *
	 * @param MagicTableSql  $sql   The connection the database lock is taken on, and the system config holding the table prefix.
	 * @param IMemcache|null $locks The shared memory cache holding the lock, or null to lock in the database.
	 * @param float          $wait  Seconds a builder waits for the memory-cache lock before it is busy.
	 */
	public function __construct(
		private readonly MagicTableSql $sql,
		private readonly ?IMemcache $locks=null,
		private readonly float $wait=30.0,
	) {
	}//end __construct()

	/**
	 * Run the work while holding the lock for the table.
	 *
	 * @param string        $table The table name, without prefix, the lock is for.
	 * @param callable(): T $work  The build.
	 *
	 * @template T
	 *
	 * @return T What the work returns.
	 *
	 * @throws MagicTableBusyException When the lock is not free within the wait.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function hold(string $table, callable $work): mixed {
		if ($this->locks !== null) {
			return $this->holdShared(locks: $this->locks, table: $table, work: $work);
		}

		$provider = $this->sql->db->getDatabaseProvider();

		if ($provider === IDBConnection::PLATFORM_POSTGRES) {
			return $this->holdAdvisory(name: $this->lockName(table: $table), work: $work);
		}

		if ($provider === IDBConnection::PLATFORM_MYSQL || $provider === IDBConnection::PLATFORM_MARIADB) {
			return $this->holdNamed(table: $table, work: $work);
		}

		return $work();
	}//end hold()

	/**
	 * Run the work under a lock in the shared memory cache, waiting at most the configured wait.
	 *
	 * @param IMemcache     $locks The shared memory cache.
	 * @param string        $table The table the lock is for.
	 * @param callable(): T $work  The build.
	 *
	 * @template T
	 *
	 * @return T What the work returns.
	 *
	 * @throws MagicTableBusyException When the lock is not free within the wait.
	 */
	private function holdShared(IMemcache $locks, string $table, callable $work): mixed {
		[$name, $token] = $this->acquireShared(locks: $locks, table: $table);

		try {
			return $work();
		} finally {
			// Only our own lock: one that expired and was taken by another builder stays theirs.
			$locks->cad($name, $token);
		}
	}//end holdShared()

	/**
	 * Take the shared-cache lock for a table, waiting until it is free.
	 *
	 * @param IMemcache $locks The shared cache.
	 * @param string    $table The table name.
	 *
	 * @return array{0: string, 1: string} The lock name and this request's token.
	 *
	 * @throws MagicTableBusyException When the lock is not free within the wait.
	 */
	private function acquireShared(IMemcache $locks, string $table): array {
		$name     = $this->lockName(table: $table);
		$token    = bin2hex(random_bytes(8));
		$deadline = microtime(true) + $this->wait;
		while ($locks->add($name, $token, self::LEASE_SECONDS) === false) {
			if (microtime(true) >= $deadline) {
				throw new MagicTableBusyException('Another request is still building table ' . $table);
			}

			usleep(self::POLL_MICROSECONDS);
		}

		return [$name, $token];
	}//end acquireShared()

	/**
	 * Run the work under a PostgreSQL advisory lock.
	 *
	 * @param string        $name The lock name.
	 * @param callable(): T $work The build.
	 *
	 * @template T
	 *
	 * @return T What the work returns.
	 */
	private function holdAdvisory(string $name, callable $work): mixed {
		$this->sql->db->executeQuery('SELECT pg_advisory_lock(hashtext(?))', [$name]);
		try {
			return $work();
		} finally {
			$this->sql->db->executeQuery('SELECT pg_advisory_unlock(hashtext(?))', [$name]);
		}
	}//end holdAdvisory()

	/**
	 * Run the work under a MySQL/MariaDB named lock, waiting at most WAIT_SECONDS.
	 *
	 * @param string        $table The table the lock is for.
	 * @param callable(): T $work  The build.
	 *
	 * @template T
	 *
	 * @return T What the work returns.
	 *
	 * @throws MagicTableBusyException When the lock is not free within the wait.
	 */
	private function holdNamed(string $table, callable $work): mixed {
		$name = $this->lockName(table: $table);
		$got = $this->sql->db->executeQuery('SELECT GET_LOCK(?, ?)', [$name, self::WAIT_SECONDS])->fetchOne();
		if ((int)$got !== 1) {
			throw new MagicTableBusyException('Another request is still building table ' . $table);
		}

		try {
			return $work();
		} finally {
			$this->sql->db->executeQuery('SELECT RELEASE_LOCK(?)', [$name]);
		}
	}//end holdNamed()

	/**
	 * The lock name for a table; the prefix keeps two instances that share a database apart.
	 *
	 * @param string $table The table name, without prefix.
	 *
	 * @return string The lock name.
	 */
	private function lockName(string $table): string {
		return 'openregister_table_' . md5($this->sql->config->getSystemValueString('dbtableprefix', 'oc_') . $table);
	}//end lockName()
}//end class
