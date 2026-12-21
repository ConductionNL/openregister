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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IUser;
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
	 * @param ObjectOperationsInterface $objects Runs the writes as the acting user.
	 * @param WriteFilePlanner $planner Plans every write first.
	 * @param WriteFileStore $store Writes the files.
	 * @param WriteFileActors $actors Resolves the acting user.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly WriteFilePlanner $planner,
		private readonly WriteFileStore $store,
		private readonly WriteFileActors $actors,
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
		$items  = $call->items;
		$writes = $this->planner->planAll(items: $items, config: $call->config);
		$actor  = $this->actors->actingUser(context: $call->context);

		return $this->objects->runAs($actor, fn (): array => $this->writeAll(items: $items, writes: $writes, actor: $actor));
	}//end run()

	/**
	 * Do the planned writes and report each file on its item.
	 *
	 * @param array<int, mixed>                                                               $items  The items.
	 * @param array<int|string, array{uuid: string, name: string, content: string, share: bool}> $writes The planned writes.
	 * @param IUser                                                                           $actor  The acting user.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function writeAll(array $items, array $writes, IUser $actor): array {
		foreach ($writes as $index => $write) {
			$json = (array)($items[$index][FlowItems::JSON] ?? []);
			$json[WriteFileNode::OUTPUT_KEY] = $this->store->write(write: $write, actor: $actor);
			$items[$index][FlowItems::JSON] = $json;
		}

		return $items;
	}//end writeAll()
}//end class
