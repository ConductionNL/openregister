<?php

/**
 * OrganisationReadCache: organisation rows and parent chains, shared across requests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use Throwable;

/**
 * Holds organisation rows and parent chains in the shared cache until an organisation is written.
 *
 * Every tenant-scoped request reads the caller's active organisation by uuid
 * and walks its parent chain. Under PHP-FPM the mappers' memos last one
 * request, so each request ran both queries again although organisations
 * rarely change. Here an answer is kept for HELD_SECONDS under the current
 * generation. Any insert, update or delete through OrganisationMapper starts
 * a new generation, and starts another one when that request ends: a request
 * that read the old row while the write's transaction was still open cannot
 * keep it past the writer's request. Nothing read inside an open transaction
 * is held, so a rolled-back write never reaches another request. The expiry
 * bounds what a node without a shared cache can miss from another node.
 *
 * Without a cache backend every read goes to the database, as before.
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */
class OrganisationReadCache {

	/**
	 * Seconds an answer is kept.
	 *
	 * @var integer
	 */
	public const HELD_SECONDS = 30;

	/**
	 * The key of the current generation.
	 *
	 * @var string
	 */
	private const GENERATION_KEY = 'generation';

	/**
	 * The cache, or null when no backend is available.
	 *
	 * @var ICache|null
	 */
	private readonly ?ICache $cache;

	/**
	 * Whether this request already asked for a new generation when it ends.
	 *
	 * @var boolean
	 */
	private bool $forgetAtEnd = false;

	/**
	 * Constructor.
	 *
	 * @param ICacheFactory $cacheFactory The cache factory.
	 * @param IDBConnection $db           The connection, asked whether a transaction is open.
	 */
	public function __construct(ICacheFactory $cacheFactory, private readonly IDBConnection $db) {
		$cache = null;
		try {
			if ($cacheFactory->isAvailable() === true) {
				$cache = $cacheFactory->createDistributed('openregister_organisation_reads');
			}
		} catch (Throwable $e) {
			$cache = null;
		}

		$this->cache = $cache;
	}//end __construct()

	/**
	 * The held answer to a question, or the fresh one read now and held.
	 *
	 * A read that throws (an organisation that does not exist) is not held.
	 *
	 * @param string                   $question A key naming the question (what is read, and for which uuid).
	 * @param callable(): array<mixed> $read     Reads the answer from the database.
	 *
	 * @return array<mixed> The answer.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function remember(string $question, callable $read): array {
		if ($this->cache === null || $this->inTransaction() === true) {
			return $read();
		}

		$key  = $this->keyOf(question: $question);
		$held = $this->held(key: $key);
		if ($held !== null) {
			return $held;
		}

		return $this->readAndHold(key: $key, read: $read);
	}//end remember()

	/**
	 * Read the answer and hold it under its key, unless a transaction began during the read.
	 *
	 * @param string   $key  The cache key of the question.
	 * @param callable $read Reads the answer from the database.
	 *
	 * @return array The answer.
	 */
	private function readAndHold(string $key, callable $read): array {
		$answer = $read();
		if ($this->inTransaction() === false) {
			$this->hold(key: $key, answer: $answer);
		}

		return $answer;
	}//end readAndHold()

	/**
	 * Start a new generation now and again when this request ends.
	 *
	 * Called on every write to the organisations table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function forget(): void {
		if ($this->cache === null) {
			return;
		}

		$this->newGeneration();
		if ($this->forgetAtEnd === false) {
			$this->forgetAtEnd = true;
			register_shutdown_function([$this, 'newGeneration']);
		}
	}//end forget()

	/**
	 * Start a new generation: every held answer is read again.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function newGeneration(): void {
		try {
			$this->cache?->set(self::GENERATION_KEY, bin2hex(random_bytes(8)), 0);
		} catch (Throwable $e) {
			// Without a shared generation the expiry still bounds the answer.
			return;
		}
	}//end newGeneration()

	/**
	 * Whether the connection has a transaction open; its reads may not be committed.
	 *
	 * Asked again after the read: the read itself may open one.
	 *
	 * @return bool True inside a transaction.
	 *
	 * @phpstan-impure
	 */
	private function inTransaction(): bool {
		try {
			return $this->db->inTransaction();
		} catch (Throwable $e) {
			return true;
		}
	}//end inTransaction()

	/**
	 * The answer held under a key, or null when none is.
	 *
	 * @param string $key The cache key.
	 *
	 * @return array<mixed>|null The held answer.
	 */
	private function held(string $key): ?array {
		try {
			$held = $this->cache?->get($key);
		} catch (Throwable $e) {
			return null;
		}

		if (is_array($held) === false) {
			return null;
		}

		return $held;
	}//end held()

	/**
	 * Hold an answer under a key; one that cannot be held is read again next time.
	 *
	 * @param string       $key    The cache key.
	 * @param array<mixed> $answer The answer.
	 *
	 * @return void
	 */
	private function hold(string $key, array $answer): void {
		try {
			$this->cache?->set($key, $answer, self::HELD_SECONDS);
		} catch (Throwable $e) {
			return;
		}
	}//end hold()

	/**
	 * The cache key of a question under the current generation.
	 *
	 * @param string $question The question.
	 *
	 * @return string The key.
	 */
	private function keyOf(string $question): string {
		$generation = '';
		try {
			$generation = (string)($this->cache?->get(self::GENERATION_KEY) ?? '');
		} catch (Throwable $e) {
			$generation = '';
		}

		return 'q_' . md5($generation . "\0" . $question);
	}//end keyOf()
}//end class
