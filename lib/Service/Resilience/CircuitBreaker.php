<?php

/**
 * A circuit breaker per dependency, with its state in a shared memcache.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Resilience
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/load-shedding/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Resilience;

use Closure;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IMemcache;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Closed, open and half-open, per key (design D-1).
 *
 * - Closed: calls pass; each outcome is counted in the current bucket. The
 *   breaker opens when the window holds at least `minCalls` calls, at least
 *   `minFailures` failures, and failures are at least `failurePercent` of them.
 * - Open: `allow()` throws {@see DependencyUnavailableException} until the
 *   cool-down ends, without touching the dependency.
 * - Half-open: after the cool-down exactly one caller wins the probe slot and
 *   goes through. Its success closes the breaker; its failure reopens it with
 *   the cool-down doubled, up to `maxCoolDown`.
 *
 * 🔴 FAIL OPEN. Without a memcache, or when the memcache throws, the breaker
 * lets every call through and logs at warning: a broken cache must never take
 * the API down (hydra ADR-102).
 *
 * @spec openspec/specs/load-shedding/spec.md
 */
class CircuitBreaker {

	/**
	 * Prefix of every cache key this breaker writes.
	 */
	private const PREFIX = 'breaker_';

	/**
	 * The most keys the console's index holds.
	 */
	private const INDEX_LIMIT = 200;

	/**
	 * How long the console's index is kept after its last change, in seconds.
	 */
	private const INDEX_TTL = 86400;

	/**
	 * The state store; null lets every call through.
	 *
	 * @var IMemcache|null
	 */
	private readonly ?IMemcache $cache;

	/**
	 * Whether the store is shared by every worker.
	 *
	 * @var bool
	 */
	public readonly bool $shared;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Told of each opening and closing: (string $key, bool $open, int $coolDown): void.
	 *
	 * @var Closure|null
	 */
	private readonly ?Closure $onChange;

	/**
	 * Constructor.
	 *
	 * @param BreakerStore      $store      The state store and whether every worker shares it.
	 * @param BreakerThresholds $thresholds When to open and how long to wait.
	 * @param ITimeFactory      $clock      The clock.
	 * @param BreakerReporting  $reporting  The logger and the transition listener.
	 *
	 * @return void
	 */
	public function __construct(
		BreakerStore $store,
		private readonly BreakerThresholds $thresholds,
		private readonly ITimeFactory $clock,
		BreakerReporting $reporting,
	) {
		$this->cache    = $store->cache;
		$this->shared   = $store->shared;
		$this->logger   = $reporting->logger;
		$this->onChange = $reporting->onChange;
	}//end __construct()

	/**
	 * The keys that have counted a failure or opened recently, for the operations console.
	 *
	 * The index is kept best-effort: two workers adding a key at the same
	 * moment may lose one of them until its next failure. It holds at most
	 * INDEX_LIMIT keys, the newest kept.
	 *
	 * @return list<string> The keys.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function knownKeys(): array {
		try {
			$index = $this->cache?->get(self::PREFIX . 'index');
		} catch (Throwable $e) {
			$this->logger->warning('[CircuitBreaker] key index unreadable: ' . $e->getMessage());
			return [];
		}

		if (is_array($index) === false) {
			return [];
		}

		return array_values(array_filter($index, 'is_string'));
	}//end knownKeys()

	/**
	 * Add a key to the console's index.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return void
	 */
	private function remember(string $key): void {
		$known = $this->knownKeys();
		if (in_array($key, $known, true) === true) {
			return;
		}

		$known[] = $key;
		$known   = array_slice($known, -self::INDEX_LIMIT);
		$this->attempt(
			key: $key,
			action: function () use ($known): void {
				$this->cache?->set(self::PREFIX . 'index', $known, self::INDEX_TTL);
			}
		);
	}//end remember()

	/**
	 * Tell the listener of a transition; a failing listener never fails the call.
	 *
	 * @param string $key      The breaker key.
	 * @param bool   $open     True when it opened, false when it closed.
	 * @param int    $coolDown The cool-down it opened for, 0 when it closed.
	 *
	 * @return void
	 */
	private function changed(string $key, bool $open, int $coolDown): void {
		if ($this->onChange === null) {
			return;
		}

		try {
			($this->onChange)($key, $open, $coolDown);
		} catch (Throwable $e) {
			$this->logger->warning(sprintf('[CircuitBreaker] %s: transition not reported: %s', $key, $e->getMessage()));
		}
	}//end changed()

	/**
	 * Let a call to the dependency through, or refuse it while the breaker is open.
	 *
	 * After the cool-down the one caller that wins the probe slot is let
	 * through; it must report its outcome with recordSuccess() or recordFailure().
	 *
	 * @param string $key The breaker key.
	 *
	 * @return void
	 *
	 * @throws DependencyUnavailableException While the breaker is open, or another caller holds the probe.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function allow(string $key): void {
		$openUntil = $this->read(key: $key, part: 'open');
		if ($openUntil === null) {
			return;
		}

		$now = $this->clock->getTime();
		if ($now < $openUntil) {
			throw new DependencyUnavailableException(key: $key, retryAfter: ($openUntil - $now));
		}

		if ($this->claimProbe(key: $key) === true) {
			return;
		}

		throw new DependencyUnavailableException(key: $key, retryAfter: 1);
	}//end allow()

	/**
	 * Run a call through the breaker: refused while open, counted either way.
	 *
	 * Every exception the call throws counts as a failure and is rethrown.
	 *
	 * @param string   $key  The breaker key.
	 * @param callable $call The call to the dependency.
	 *
	 * @return mixed What the call returned.
	 *
	 * @throws DependencyUnavailableException While the breaker is open.
	 * @throws Throwable What the call threw.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function call(string $key, callable $call): mixed {
		$this->allow(key: $key);

		try {
			$result = $call();
		} catch (Throwable $failure) {
			$this->recordFailure(key: $key);
			throw $failure;
		}

		$this->recordSuccess(key: $key);
		return $result;
	}//end call()

	/**
	 * Count a successful call; a successful probe closes the breaker.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function recordSuccess(string $key): void {
		if ($this->read(key: $key, part: 'open') !== null) {
			$this->reset(key: $key);
			return;
		}

		$this->count(key: $key, part: 'calls');
	}//end recordSuccess()

	/**
	 * Count a failed call; open the breaker when the window says so, or reopen it after a failed probe.
	 *
	 * @param string   $key        The breaker key.
	 * @param int|null $retryAfter A `Retry-After` the dependency sent; a longer one becomes the cool-down.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function recordFailure(string $key, ?int $retryAfter = null): void {
		if ($this->read(key: $key, part: 'open') !== null) {
			$doubled = min($this->thresholds->maxCoolDown, (2 * ($this->read(key: $key, part: 'cool') ?? $this->thresholds->coolDown)));
			$this->open(key: $key, coolDown: max($doubled, ($retryAfter ?? 0)));
			return;
		}

		$this->remember(key: $key);
		$this->count(key: $key, part: 'calls');
		$this->count(key: $key, part: 'failures');
		if ($this->shouldOpen(key: $key) === true) {
			$this->open(key: $key, coolDown: max($this->thresholds->coolDown, ($retryAfter ?? 0)));
		}
	}//end recordFailure()

	/**
	 * Close the breaker and forget its window, as after a successful probe or an administrator's reset.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function reset(string $key): void {
		$wasOpen = ($this->read(key: $key, part: 'open') !== null);
		$this->attempt(
			key: $key,
			action: function () use ($key): void {
				$this->forget(key: $key);
			}
		);

		if ($wasOpen === true) {
			$this->logger->info(sprintf('[CircuitBreaker] %s closed', $key));
			$this->changed(key: $key, open: false, coolDown: 0);
		}
	}//end reset()

	/**
	 * Remove a breaker's open state, probe slot and window buckets from the store.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return void
	 */
	private function forget(string $key): void {
		foreach (['open', 'cool', 'opened', 'probe'] as $part) {
			$this->cache?->remove($this->cacheKey(key: $key, part: $part));
		}

		foreach ($this->bucketStarts() as $start) {
			$this->cache?->remove($this->cacheKey(key: $key, part: 'calls_' . $start));
			$this->cache?->remove($this->cacheKey(key: $key, part: 'failures_' . $start));
		}
	}//end forget()

	/**
	 * The breaker's state for the operations console.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return array{key: string, dependency: string, state: string, calls: int, failures: int, openedAt: int|null, nextProbeAt: int|null, shared: bool}
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	public function state(string $key): array {
		$openUntil          = $this->read(key: $key, part: 'open');
		[$calls, $failures] = $this->window(key: $key);

		return [
			'key' => $key,
			'dependency' => BreakerKeys::classOf(key: $key),
			'state' => $this->stateName(openUntil: $openUntil),
			'calls' => $calls,
			'failures' => $failures,
			'openedAt' => $this->read(key: $key, part: 'opened'),
			'nextProbeAt' => $openUntil,
			'shared' => $this->shared,
		];
	}//end state()

	/**
	 * The name of a breaker's state: closed without an open mark, open until the mark passes, then half-open.
	 *
	 * @param int|null $openUntil When the open mark ends, or null when there is none.
	 *
	 * @return string closed, open or half-open.
	 */
	private function stateName(?int $openUntil): string {
		if ($openUntil === null) {
			return 'closed';
		}

		if ($this->clock->getTime() < $openUntil) {
			return 'open';
		}

		return 'half-open';
	}//end stateName()

	/**
	 * Whether the window holds enough failures to open.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return bool True to open.
	 */
	private function shouldOpen(string $key): bool {
		[$calls, $failures] = $this->window(key: $key);

		return $calls >= $this->thresholds->minCalls
			&& $failures >= $this->thresholds->minFailures
			&& ($failures * 100) >= ($this->thresholds->failurePercent * $calls);
	}//end shouldOpen()

	/**
	 * The calls and failures counted over the window.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return array{0: int, 1: int} Calls and failures.
	 */
	private function window(string $key): array {
		$calls    = 0;
		$failures = 0;
		foreach ($this->bucketStarts() as $start) {
			$calls    += ($this->read(key: $key, part: 'calls_' . $start) ?? 0);
			$failures += ($this->read(key: $key, part: 'failures_' . $start) ?? 0);
		}

		return [$calls, $failures];
	}//end window()

	/**
	 * The start of every bucket in the current window, newest first.
	 *
	 * @return array<int, int> The bucket starts.
	 */
	private function bucketStarts(): array {
		$bucket  = max(1, $this->thresholds->bucket);
		$current = ($this->clock->getTime() - ($this->clock->getTime() % $bucket));
		$starts  = [];
		for ($start = $current; $start > ($current - $this->thresholds->window); $start -= $bucket) {
			$starts[] = $start;
		}

		return $starts;
	}//end bucketStarts()

	/**
	 * Add one to a counter in the current bucket.
	 *
	 * @param string $key  The breaker key.
	 * @param string $part `calls` or `failures`.
	 *
	 * @return void
	 */
	private function count(string $key, string $part): void {
		$name = $this->cacheKey(key: $key, part: $part . '_' . $this->bucketStarts()[0]);
		$this->attempt(
			key: $key,
			action: function () use ($name): void {
				if ($this->cache?->inc($name) === 1) {
					// Expire with the window, or a bucket would count forever.
					$this->cache->set($name, 1, ($this->thresholds->window + $this->thresholds->bucket));
				}
			}
		);
	}//end count()

	/**
	 * Open the breaker for a cool-down.
	 *
	 * @param string $key      The breaker key.
	 * @param int    $coolDown The cool-down in seconds.
	 *
	 * @return void
	 */
	private function open(string $key, int $coolDown): void {
		$now  = $this->clock->getTime();
		$keep = ($coolDown + $this->thresholds->maxCoolDown + $this->thresholds->window);
		$this->attempt(key: $key, action: function () use ($key, $now, $coolDown, $keep): void {
			$this->cache?->set($this->cacheKey(key: $key, part: 'open'), ($now + $coolDown), $keep);
			$this->cache?->set($this->cacheKey(key: $key, part: 'cool'), $coolDown, $keep);
			$this->cache?->set($this->cacheKey(key: $key, part: 'opened'), $now, $keep);
			$this->cache?->remove($this->cacheKey(key: $key, part: 'probe'));
		});
		$this->logger->warning(sprintf('[CircuitBreaker] %s opened for %d seconds', $key, $coolDown));
		$this->remember(key: $key);
		$this->changed(key: $key, open: true, coolDown: $coolDown);
	}//end open()

	/**
	 * Claim the single probe slot of a half-open breaker.
	 *
	 * @param string $key The breaker key.
	 *
	 * @return bool True for the one caller that may probe; true as well when the store cannot decide.
	 */
	private function claimProbe(string $key): bool {
		try {
			return (bool) $this->cache?->add($this->cacheKey(key: $key, part: 'probe'), 1, max(1, $this->thresholds->coolDown));
		} catch (Throwable $e) {
			$this->logger->warning(sprintf('[CircuitBreaker] %s: probe claim failed, letting the call through: %s', $key, $e->getMessage()));
			return true;
		}
	}//end claimProbe()

	/**
	 * Read an integer from the store; null when absent, unreadable or without a store.
	 *
	 * @param string $key  The breaker key.
	 * @param string $part The value's name.
	 *
	 * @return int|null The value.
	 */
	private function read(string $key, string $part): int|null {
		try {
			$value = $this->cache?->get($this->cacheKey(key: $key, part: $part));
		} catch (Throwable $e) {
			$this->logger->warning(sprintf('[CircuitBreaker] %s: state unreadable, letting the call through: %s', $key, $e->getMessage()));
			return null;
		}

		if (is_int($value) === true) {
			return $value;
		}

		if (is_string($value) === true && ctype_digit($value) === true) {
			return (int) $value;
		}

		return null;
	}//end read()

	/**
	 * Run a write against the store; a failure is logged and ignored.
	 *
	 * @param string   $key    The breaker key.
	 * @param callable $action The write.
	 *
	 * @return void
	 */
	private function attempt(string $key, callable $action): void {
		try {
			$action();
		} catch (Throwable $e) {
			$this->logger->warning(sprintf('[CircuitBreaker] %s: state not written: %s', $key, $e->getMessage()));
		}
	}//end attempt()

	/**
	 * The cache key of one of a breaker's values.
	 *
	 * @param string $key  The breaker key.
	 * @param string $part The value's name.
	 *
	 * @return string The cache key.
	 */
	private function cacheKey(string $key, string $part): string {
		return self::PREFIX . hash('sha256', $key) . '_' . $part;
	}//end cacheKey()
}//end class
