<?php

/**
 * Runs a write-file step: plan everything, then write as the acting user.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use RuntimeException;

/**
 * Runs a write-file step: plan everything, then write as the acting user.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileExecution {
	/**
	 * Constructor.
	 *
	 * @param WriteFilePreparation $preparation Plans the writes and resolves the acting user.
	 * @param WriteFileRunner      $runner      Does the writes as the acting user.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly WriteFilePreparation $preparation,
		private readonly WriteFileRunner $runner,
	) {
	}//end __construct()

	/**
	 * Plan every item, then write the files as the acting user.
	 *
	 * @param FlowNodeCall $call The items, config and run context.
	 *
	 * @return array<int, array<string, mixed>> The items, each with `writtenFile`.
	 *
	 * @throws RuntimeException When any write cannot be done.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	public function run(FlowNodeCall $call): array {
		$writes  = $this->preparation->writesFor(call: $call);
		$outputs = $this->runner->run(writes: $writes, actor: $this->preparation->actorFor(call: $call));

		return self::withOutputs(items: $call->items, outputs: $outputs);
	}//end run()

	/**
	 * Report each written file on its item.
	 *
	 * @param array<int, mixed>                           $items   The items.
	 * @param array<int|string, array{id: int, name: string}> $outputs The written files per item index.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function withOutputs(array $items, array $outputs): array {
		foreach ($outputs as $index => $output) {
			$json = (array)($items[$index][FlowItems::JSON] ?? []);
			$json[WriteFileNode::OUTPUT_KEY] = $output;
			$items[$index][FlowItems::JSON] = $json;
		}

		return $items;
	}//end withOutputs()
}//end class
