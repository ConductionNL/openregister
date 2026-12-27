<?php

/**
 * Step dispatcher for the stored-run harness.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Harness;

use DateTime;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStepDispatcher;
use OCA\OpenRegister\Service\Flow\FlowSuspension;

/**
 * Runs the real nodes it is given by type, plus three synthetic steps:
 *
 * - `passthrough` hands its items on;
 * - `emit` replaces its items with `config.records` (plain JSON records);
 * - `park` waits once (until `release()` is called for its node id), then
 *   hands its items on.
 *
 * Every call is recorded: node id => the item count of each firing.
 */
class HarnessNodeDispatcher implements FlowStepDispatcher {
	/**
	 * Item counts per node id, one entry per firing.
	 *
	 * @var array<string, array<int, int>>
	 */
	public array $calls = [];

	/**
	 * The JSON records each node id received, across its firings.
	 *
	 * @var array<string, array<int, array>>
	 */
	public array $received = [];

	/**
	 * Node ids whose `park` step may continue.
	 *
	 * @var array<string, true>
	 */
	private array $released = [];

	/**
	 * Constructor.
	 *
	 * @param array<string, object> $nodes Real nodes by type; each has `execute(FlowNodeCall)`.
	 */
	public function __construct(private readonly array $nodes = []) {
	}//end __construct()

	/**
	 * Let a parked step continue on its next firing.
	 *
	 * @param string $nodeId The node id.
	 *
	 * @return void
	 */
	public function release(string $nodeId): void {
		$this->released[$nodeId] = true;
	}//end release()

	/**
	 * Dispatch one step.
	 *
	 * @param array $step    The node.
	 * @param array $items   The items in.
	 * @param array $context The run context.
	 *
	 * @return array The items out.
	 */
	public function dispatch(array $step, array $items, array $context): array {
		$id   = (string)($step['id'] ?? '');
		$type = (string)($step['type'] ?? '');
		$this->calls[$id][] = count($items);
		foreach ($items as $item) {
			$this->received[$id][] = (array)($item[FlowItems::JSON] ?? []);
		}

		$config = (array)($step['config'] ?? []);
		if ($type === 'emit') {
			return array_map(static fn (array $json): array => FlowItems::item(json: $json), (array)($config['records'] ?? []));
		}

		if ($type === 'park' && isset($this->released[$id]) === false) {
			throw new FlowSuspension(resumeAt: new DateTime('+1 hour'), reason: 'waiting');
		}

		if (isset($this->nodes[$type]) === true) {
			return $this->nodes[$type]->execute(new FlowNodeCall(items: $items, config: $config, context: $context));
		}

		return $items;
	}//end dispatch()
}//end class
