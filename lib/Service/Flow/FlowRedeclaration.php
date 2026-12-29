<?php

/**
 * FlowRedeclaration
 *
 * Takes over the `runAs` declaration of flows in place: the caller becomes the
 * principal named in `runAsDeclaredBy` on every trigger that delegates, when
 * the caller holds a live grant to act as the `runAs` account. A trigger whose
 * `runAs` is the caller drops the declaration, because acting as yourself is
 * not delegation.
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
 * @link      https://OpenRegister.app
 *
 * @spec openspec/changes/flow-runas-redeclare/specs/delegation-grants/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use Psr\Log\LoggerInterface;

/**
 * Re-points who asserts the delegation of a flow's triggers, without a new version.
 *
 * @spec openspec/changes/flow-runas-redeclare/specs/delegation-grants/spec.md
 */
class FlowRedeclaration {

	/**
	 * Refusal reason: the flow has no trigger that names a `runAs`.
	 *
	 * @var string
	 */
	public const REASON_NOTHING_TO_DECLARE = 'nothing-to-redeclare';

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $mapper    Stores the flow in place.
	 * @param FlowDelegationCheck $delegation Says whether the caller may act as the account.
	 * @param LoggerInterface     $logger    Records each redeclaration.
	 */
	public function __construct(
		private readonly FlowMapperInterface $mapper,
		private readonly FlowDelegationCheck $delegation,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Take over the declaration of one flow for the caller.
	 *
	 * @param Flow   $flow   The flow, already found through the organisation-scoped lookup.
	 * @param string $caller The signed-in user who takes the declaration over.
	 *
	 * @return array{status: string, reason: string|null, detail: string|null}
	 *         `ok`, or `refused` with the reason and a human sentence.
	 *
	 * @spec openspec/changes/flow-runas-redeclare/specs/delegation-grants/spec.md
	 */
	public function redeclare(Flow $flow, string $caller): array {
		$nodes = ($flow->getNodes() ?? []);
		if ($this->delegatingNodes(nodes: $nodes) === []) {
			return $this->refused(reason: self::REASON_NOTHING_TO_DECLARE, detail: 'No trigger of this flow names a runAs account.');
		}

		$refusal = $this->firstRefusal(nodes: $nodes, caller: $caller);
		if ($refusal !== null) {
			return $refusal;
		}

		$change = ['newDeclarer' => $caller, 'oldDeclarers' => $this->declarers(nodes: $nodes)];
		$this->mapper->update($this->withNodes(flow: $flow, nodes: $this->stamped(nodes: $nodes, caller: $caller)));
		$this->audit(flow: $flow, change: $change);

		return ['status' => 'ok', 'reason' => null, 'detail' => null];
	}//end redeclare()

	/**
	 * The flow carrying the given nodes, marked updated.
	 *
	 * @param Flow  $flow  The flow.
	 * @param array $nodes The nodes to store.
	 *
	 * @return Flow The same flow.
	 */
	private function withNodes(Flow $flow, array $nodes): Flow {
		$flow->setNodes($nodes);
		$flow->setUpdated(new DateTime());

		return $flow;
	}//end withNodes()

	/**
	 * The first refusal among the delegating triggers, null when the caller may take over all of them.
	 *
	 * @param array  $nodes  The flow's nodes.
	 * @param string $caller The caller.
	 *
	 * @return array|null The refusal, or null.
	 */
	private function firstRefusal(array $nodes, string $caller): ?array {
		foreach ($this->delegatingNodes(nodes: $nodes) as $index) {
			$refusal = $this->refusalFor(caller: $caller, runAs: trim((string)$nodes[$index]['config']['runAs']));
			if ($refusal !== null) {
				return $refusal;
			}
		}

		return null;
	}//end firstRefusal()

	/**
	 * The previous declarer of each delegating trigger, empty string for none.
	 *
	 * @param array $nodes The flow's nodes.
	 *
	 * @return string[] The declarers.
	 */
	private function declarers(array $nodes): array {
		return array_map(
			static fn (int $index): string => (string)($nodes[$index]['config'][FlowTriggerValidator::CONFIG_DECLARED_BY] ?? ''),
			$this->delegatingNodes(nodes: $nodes)
		);
	}//end declarers()

	/**
	 * The nodes with the declaration of every delegating trigger set for the caller.
	 *
	 * @param array  $nodes  The flow's nodes.
	 * @param string $caller The caller.
	 *
	 * @return array The nodes.
	 */
	private function stamped(array $nodes, string $caller): array {
		foreach ($this->delegatingNodes(nodes: $nodes) as $index) {
			$nodes[$index]['config'] = $this->withDeclaration(config: $nodes[$index]['config'], caller: $caller);
		}

		return $nodes;
	}//end stamped()

	/**
	 * The indexes of the nodes whose config names a `runAs`.
	 *
	 * @param array $nodes The flow's nodes.
	 *
	 * @return int[] The indexes.
	 */
	private function delegatingNodes(array $nodes): array {
		$found = [];
		foreach ($nodes as $index => $node) {
			$config = [];
			if (is_array($node) === true) {
				$config = ($node['config'] ?? []);
			}

			if (is_array($config) === true && trim((string)($config['runAs'] ?? '')) !== '') {
				$found[] = $index;
			}
		}

		return $found;
	}//end delegatingNodes()

	/**
	 * The trigger config with the declaration stamped for the caller, or dropped when the caller is the runAs user.
	 *
	 * @param array  $config The trigger config.
	 * @param string $caller The caller.
	 *
	 * @return array The config.
	 */
	private function withDeclaration(array $config, string $caller): array {
		if (trim((string)$config['runAs']) === $caller) {
			unset($config[FlowTriggerValidator::CONFIG_DECLARED_BY]);

			return $config;
		}

		$config[FlowTriggerValidator::CONFIG_DECLARED_BY] = $caller;

		return $config;
	}//end withDeclaration()

	/**
	 * The refusal when the caller may not act as the account, null when they may.
	 *
	 * @param string $caller The caller.
	 * @param string $runAs  The account the trigger runs as.
	 *
	 * @return array|null The refusal, or null.
	 */
	private function refusalFor(string $caller, string $runAs): ?array {
		if ($runAs === $caller) {
			return null;
		}

		$refusal = $this->delegation->refusalFor(caller: $caller, runAs: $runAs);
		if ($refusal === null) {
			return null;
		}

		return $this->refused(reason: $refusal['reason'], detail: $refusal['detail']);
	}//end refusalFor()

	/**
	 * A refused result.
	 *
	 * @param string $reason Why.
	 * @param string $detail A sentence for the caller.
	 *
	 * @return array{status: string, reason: string, detail: string} The result.
	 */
	private function refused(string $reason, string $detail): array {
		return ['status' => 'refused', 'reason' => $reason, 'detail' => $detail];
	}//end refused()

	/**
	 * Record who took over which flow, from whom.
	 *
	 * @param Flow  $flow   The stored flow.
	 * @param array $change The new declarer and the previous declarer per trigger.
	 *
	 * @return void
	 */
	private function audit(Flow $flow, array $change): void {
		$this->logger->info(
			message: '[FlowRedeclaration] "' . $change['newDeclarer'] . '" took over the runAs declaration of flow "' . (string)$flow->getUuid() . '"',
			context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => (string)$flow->getUuid()] + $change
		);
	}//end audit()
}//end class
