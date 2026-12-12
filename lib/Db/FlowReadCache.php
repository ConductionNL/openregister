<?php

/**
 * FlowReadCache: the answers of the flow lookups every object write asks, shared across requests.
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
 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\ICache;
use OCP\ICacheFactory;
use Throwable;

/**
 * Holds the rows of a flow lookup in the shared cache until a flow or trigger is written.
 *
 * Every object write asks the flow tables the same few questions (which flows
 * subscribe to this event, which flows the trigger index represents, which
 * enabled flows trigger on this event, which flows carry a calendar trigger)
 * and the answers only change when a flow is saved. The per-process memos in
 * the mappers last one request under PHP-FPM, so each write still ran every
 * query. Here an answer is kept for HELD_SECONDS under the current
 * generation; any write through FlowMapper or FlowTriggerMapper starts a new
 * generation, so the next read asks the database again. The expiry bounds
 * what a node without a shared cache can miss from another node.
 *
 * Without a cache backend every read goes to the database, as before.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
 */
class FlowReadCache {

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
	 * Constructor.
	 *
	 * @param ICacheFactory $cacheFactory The cache factory.
	 */
	public function __construct(ICacheFactory $cacheFactory) {
		$cache = null;
		try {
			if ($cacheFactory->isAvailable() === true) {
				$cache = $cacheFactory->createDistributed('openregister_flow_reads');
			}
		} catch (Throwable $e) {
			$cache = null;
		}

		$this->cache = $cache;
	}//end __construct()

	/**
	 * The held answer to a question, or the fresh one read now and held.
	 *
	 * @param string                    $question A key naming the question (the query and its parameters).
	 * @param callable(): array<mixed>  $read     Reads the answer from the database.
	 *
	 * @return array<mixed> The answer.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
	 */
	public function remember(string $question, callable $read): array {
		if ($this->cache === null) {
			return $read();
		}

		$key  = $this->keyOf(question: $question);
		$held = $this->held(key: $key);
		if ($held !== null) {
			return $held;
		}

		$answer = $read();
		$this->hold(key: $key, answer: $answer);

		return $answer;
	}//end remember()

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
	 * Start a new generation: every held answer is read again.
	 *
	 * Called on every write to the flow or trigger tables.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-trigger-matching-must-not-scale-with-the-number-of-flows
	 */
	public function forget(): void {
		try {
			$this->cache?->set(self::GENERATION_KEY, bin2hex(random_bytes(8)), 0);
		} catch (Throwable $e) {
			// Without a shared generation the expiry still bounds the answer.
			return;
		}
	}//end forget()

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
