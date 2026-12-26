<?php

/**
 * Prepares a write-file step: the planned writes and the user they run as.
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

use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCP\IUser;
use RuntimeException;

/**
 * Prepares a write-file step: the planned writes and the user they run as.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFilePreparation {
	/**
	 * Constructor.
	 *
	 * @param WriteFilePlanner $planner Plans every write first.
	 * @param WriteFileActors  $actors  Resolves the acting user.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly WriteFilePlanner $planner,
		private readonly WriteFileActors $actors,
	) {
	}//end __construct()

	/**
	 * Plan the write of every item.
	 *
	 * @param FlowNodeCall $call The items and config.
	 *
	 * @return array<int|string, array{uuid: string, name: string, content: string, share: bool}>
	 *
	 * @throws RuntimeException When an item cannot be planned.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	public function writesFor(FlowNodeCall $call): array {
		return $this->planner->planAll(items: $call->items, config: $call->config);
	}//end writesFor()

	/**
	 * The enabled user the writes run as.
	 *
	 * @param FlowNodeCall $call The run context.
	 *
	 * @return IUser
	 *
	 * @throws RuntimeException When the run acts as nobody or as a disabled account.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	public function actorFor(FlowNodeCall $call): IUser {
		return $this->actors->actingUser(context: $call->context);
	}//end actorFor()
}//end class
