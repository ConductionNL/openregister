<?php

/**
 * Runs a node's per-item work concurrently, within a bound.
 *
 * A node that performs one outbound call per item loops, so N items cost N
 * sequential round-trips. openconnector's synchronisation reader — the code a
 * flow-based openconnector replaces — instead settles promises through
 * `Each::ofLimit()` behind a concurrency cap. The difference is structural: N
 * serial round-trips against ceil(N/limit) waves.
 *
 * This is that behaviour, once, so every node does not reimplement it. It
 * deliberately lives BESIDE the dispatcher rather than inside it: the engine
 * hands a node its whole item list and the node decides how to walk it, so
 * putting concurrency in the dispatch path would change how every node is
 * invoked in order to speed up the few that call out.
 *
 * THE THREE PROPERTIES A NAIVE FAN-OUT LOSES
 * ------------------------------------------
 * The serial loop gets all three for free, which is why they are asserted here
 * rather than left to each caller:
 *
 *   BOUND      An unbounded fan-out turns one flow over a large list into a
 *              burst against an upstream that did nothing to deserve it.
 *   ORDER      Results come back in INPUT order, never completion order. A run
 *              log whose order depends on which call returned first is not
 *              comparable between two runs of the same flow.
 *   ISOLATION  One item's failure yields that item's failure, not the loss of
 *              the other results — so the caller can apply its `onError` policy
 *              exactly as it does from a loop.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-that-calls-out-per-item-must-be-able-to-do-so-concurrently
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use GuzzleHttp\Promise\EachPromise;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\RejectedPromise;
use RuntimeException;
use Throwable;

/**
 * Settles per-item work behind a concurrency cap, in input order.
 */
class FlowConcurrency {

	/**
	 * Concurrent calls in flight when a node names no limit of its own.
	 *
	 * Five, matching openconnector's `FETCH_CONCURRENCY_DEFAULT`. A flow node
	 * and a synchronisation are hitting the same upstreams, often the same
	 * ones, so a second and different default would mean the load an API sees
	 * depends on which of the two happened to read it.
	 *
	 * @var integer
	 */
	public const DEFAULT_LIMIT = 5;

	/**
	 * Hard ceiling, whatever a node asks for.
	 *
	 * Twenty, matching openconnector's `FETCH_CONCURRENCY_MAX`. A node's
	 * configuration is authored by a person, and a misconfiguration must not be
	 * able to turn one step into an unbounded burst.
	 *
	 * @var integer
	 */
	public const MAX_LIMIT = 20;

	/**
	 * Concurrent calls in flight for map(); null means DEFAULT_LIMIT.
	 *
	 * @var integer|null
	 */
	private ?int $limit = null;

	/**
	 * This dispatcher with another limit on concurrent calls in flight, clamped to MAX_LIMIT.
	 *
	 * @param int|null $limit Concurrent calls in flight; null for DEFAULT_LIMIT.
	 *
	 * @return self A copy; this instance keeps its own limit.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-that-calls-out-per-item-must-be-able-to-do-so-concurrently
	 */
	public function within(?int $limit): self {
		$copy        = clone $this;
		$copy->limit = $limit;

		return $copy;
	}//end within()

	/**
	 * Map items through per-item work, concurrently and in order.
	 *
	 * `$work` is called with `(item, index)` and returns EITHER a promise or a
	 * plain value. A plain value is wrapped, so a node whose work is sometimes
	 * synchronous — a cache hit, a short-circuit on an empty item — does not
	 * have to fabricate a promise to use this.
	 *
	 * The generator is deliberately lazy: `EachPromise` pulls the next item
	 * only as a slot frees, so `$work` is not invoked for item 500 while five
	 * are in flight. Building the promises eagerly would start every call at
	 * once and make the limit decorative — the failure this class exists to
	 * prevent, arrived at from the inside.
	 *
	 * At most {@see within()}'s limit is in flight, DEFAULT_LIMIT when none was set.
	 *
	 * @param array<int, mixed> $items The item list.
	 * @param callable $work `fn(mixed $item, int $index): PromiseInterface|mixed`.
	 *
	 * @return array<int, array{ok: bool, value: mixed, error: Throwable|null}> One
	 *                                                                          result per input item, in INPUT order.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-that-calls-out-per-item-must-be-able-to-do-so-concurrently
	 */
	public function map(array $items, callable $work): array {
		if ($items === []) {
			return [];
		}

		$promises = $this->promisesFor(items: array_values($items), work: $work);

		return $this->settled(promises: $promises, concurrency: $this->boundedLimit(limit: $this->limit));
	}//end map()

	/**
	 * Wait for every promise, at most `$concurrency` in flight, and report each outcome in input order.
	 *
	 * @param \Generator $promises    The promises, keyed by input position.
	 * @param integer    $concurrency How many may be in flight at once.
	 *
	 * @return array<int, array{ok: bool, value: mixed, error: Throwable|null}> One result per input, in input order.
	 */
	private function settled(\Generator $promises, int $concurrency): array {
		$results = [];

		(new EachPromise(
			$promises,
			self::handlers(results: $results, concurrency: $concurrency)
		))->promise()->wait();

		// INPUT order, not completion order. `$results` was filled as calls
		// returned, so without this the run log's sample would be ordered by
		// whichever upstream answered first — different on every run of the
		// same flow, and therefore not comparable between two of them.
		ksort($results);

		return array_values($results);
	}//end settled()

	/**
	 * The `EachPromise` options: the concurrency bound and one handler per outcome, both filling `$results`.
	 *
	 * @param array<int, array{ok: bool, value: mixed, error: Throwable|null}> $results     Filled by the handlers, by input position.
	 * @param integer                                                         $concurrency How many may be in flight at once.
	 *
	 * @return array<string, mixed> The options for `EachPromise`.
	 */
	private static function handlers(array &$results, int $concurrency): array {
		return [
			'concurrency' => $concurrency,
			'fulfilled' => static function ($value, $index) use (&$results): void {
				$results[$index] = ['ok' => true, 'value' => $value, 'error' => null];
			},
			'rejected' => static function ($reason, $index) use (&$results): void {
				$results[$index] = ['ok' => false, 'value' => null, 'error' => self::errorFrom(reason: $reason)];
			},
		];
	}//end handlers()

	/**
	 * One promise per item, created lazily as `EachPromise` pulls them.
	 *
	 * A `$work` that throws SYNCHRONOUSLY — before it ever returns a promise —
	 * is caught here. It is not a rejected promise, so `EachPromise`'s
	 * rejection handler never sees it, and it would escape `map()` and take
	 * the other items' results with it: the exact loss of isolation this
	 * class promises not to have.
	 *
	 * @param array<int, mixed> $items The re-indexed item list.
	 * @param callable          $work  `fn(mixed $item, int $index): PromiseInterface|mixed`.
	 *
	 * @return \Generator<int, PromiseInterface> The promises, keyed by item index.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-that-calls-out-per-item-must-be-able-to-do-so-concurrently
	 */
	private function promisesFor(array $items, callable $work): \Generator {
		foreach ($items as $index => $item) {
			try {
				$produced = $work($item, $index);
			} catch (Throwable $e) {
				yield $index => new RejectedPromise($e);
				continue;
			}

			if (($produced instanceof PromiseInterface) === true) {
				yield $index => $produced;
				continue;
			}

			yield $index => new FulfilledPromise($produced);
		}
	}//end promisesFor()

	/**
	 * The error a rejection carries: its reason when that is a throwable,
	 * otherwise a RuntimeException naming it.
	 *
	 * @param mixed $reason The rejection reason.
	 *
	 * @return Throwable The error.
	 */
	private static function errorFrom(mixed $reason): Throwable {
		if (($reason instanceof Throwable) === true) {
			return $reason;
		}

		return new RuntimeException((string)$reason);
	}//end errorFrom()

	/**
	 * The concurrency to actually use.
	 *
	 * Clamped rather than trusted: the limit reaches here from a node's
	 * configuration, which a person authored, and a typo must not become a
	 * burst. Below one is meaningless and becomes one — a step that ran zero
	 * items at a time would hang rather than fail.
	 *
	 * @param int|null $limit The requested limit.
	 *
	 * @return int The bounded limit.
	 */
	private function boundedLimit(?int $limit): int {
		if ($limit === null) {
			return self::DEFAULT_LIMIT;
		}

		return max(1, min($limit, self::MAX_LIMIT));
	}//end boundedLimit()
}//end class
