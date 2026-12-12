<?php

/**
 * Consumer rows by name, held across requests in the distributed cache.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/auth-system/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Support;

use OCP\ICache;
use OCP\ICacheFactory;
use Throwable;

/**
 * The stored rows of the consumers with one name: the issuer lookup of every consumer-token request.
 *
 * Rows are held as stored, so the secret values in them stay sealed in the
 * cache. Every write to the consumers table forgets all of them, now and again
 * when the writing request ends: a request that read the old row while the
 * write's transaction was still open cannot keep it past the writer's request.
 * Nothing read inside an open transaction is held, so a rolled-back write never
 * reaches another request. The expiry bounds what a node without a shared
 * cache can miss. An unknown name is never held (it is the caller's guess).
 *
 * Without a cache backend every lookup goes to the database, as before.
 *
 * @spec openspec/specs/auth-system/spec.md
 */
class ConsumerRowsByName {

	/**
	 * Seconds a name's rows are kept.
	 *
	 * @var integer
	 */
	public const TTL = 300;

	/**
	 * The distributed cache, or null without one.
	 *
	 * @var ICache|null
	 */
	private readonly ?ICache $cache;

	/**
	 * Whether this request already forgets again at its end.
	 *
	 * @var boolean
	 */
	private bool $forgetAtEnd = false;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory|null $cacheFactory Nextcloud's cache factory; null keeps nothing.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function __construct(?ICacheFactory $cacheFactory) {
		$cache = null;
		if ($cacheFactory !== null && $cacheFactory->isAvailable() === true) {
			$cache = $cacheFactory->createDistributed('openregister-consumers-by-name');
		}

		$this->cache = $cache;
	}//end __construct()

	/**
	 * The stored rows of the consumers with this name, held or loaded.
	 *
	 * @param string                                     $name          The consumer name (a JWT's issuer).
	 * @param callable(): array<int, array<string,mixed>> $load          Reads the rows from the database.
	 * @param bool                                       $inTransaction Whether the connection is inside a transaction.
	 *
	 * @return array<int, array<string, mixed>> The rows as stored.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function rows(string $name, callable $load, bool $inTransaction): array {
		$key  = hash('sha256', $name);
		$held = $this->held(key: $key);
		if ($held !== null) {
			return $held;
		}

		$rows = $load();
		if ($rows !== [] && $inTransaction === false) {
			$this->hold(key: $key, rows: $rows);
		}

		return $rows;
	}//end rows()

	/**
	 * Forget every held name now and again when this request ends.
	 *
	 * Called on every write to the consumers table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function forget(): void {
		if ($this->cache === null) {
			return;
		}

		$this->clear();
		if ($this->forgetAtEnd === false) {
			$this->forgetAtEnd = true;
			register_shutdown_function([$this, 'clear']);
		}
	}//end forget()

	/**
	 * Drop every held name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	public function clear(): void {
		try {
			$this->cache?->clear();
		} catch (Throwable $e) {
			// The expiry still bounds what is held.
		}
	}//end clear()

	/**
	 * The held rows under a key, or null.
	 *
	 * @param string $key The cache key.
	 *
	 * @return array<int, array<string, mixed>>|null The rows, or null when nothing usable is held.
	 */
	private function held(string $key): ?array {
		try {
			$held = $this->cache?->get($key);
		} catch (Throwable $e) {
			return null;
		}

		if (is_array($held) === true && $held !== []) {
			return $held;
		}

		return null;
	}//end held()

	/**
	 * Hold rows under a key.
	 *
	 * @param string                           $key  The cache key.
	 * @param array<int, array<string, mixed>> $rows The rows.
	 *
	 * @return void
	 */
	private function hold(string $key, array $rows): void {
		try {
			$this->cache?->set($key, $rows, self::TTL);
		} catch (Throwable $e) {
			// Not held: the next request reads the database.
		}
	}//end hold()
}//end class
