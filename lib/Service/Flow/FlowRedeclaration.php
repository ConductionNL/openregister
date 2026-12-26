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
use OCA\OpenRegister\Service\Delegation\DelegationRequest;
use OCA\OpenRegister\Service\Delegation\DelegationService;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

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
	 * Refusal reason: the delegation service could not be reached.
	 *
	 * @var string
	 */
	public const REASON_UNREADABLE = 'unreadable';

	/**
	 * Constructor.
	 *
	 * @param FlowMapperInterface $mapper    Stores the flow in place.
	 * @param ContainerInterface  $container Resolves the delegation service lazily.
	 * @param LoggerInterface     $logger    Records each redeclaration.
	 */
	public function __construct(
		private readonly FlowMapperInterface $mapper,
		private readonly ContainerInterface $container,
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
		$indexes = $this->delegatingNodes(nodes: $nodes);
		if ($indexes === []) {
			return $this->refused(reason: self::REASON_NOTHING_TO_DECLARE, detail: 'No trigger of this flow names a runAs account.');
		}

		$old = [];
		foreach ($indexes as $index) {
			$config = $nodes[$index]['config'];
			$runAs = trim((string)$config['runAs']);
			$verdict = $this->refusalFor(caller: $caller, runAs: $runAs);
			if ($verdict !== null) {
				return $verdict;
			}

			$old[] = (string)($config[FlowTriggerValidator::CONFIG_DECLARED_BY] ?? '');
			$nodes[$index]['config'] = $this->withDeclaration(config: $config, caller: $caller, runAs: $runAs);
		}

		$flow->setNodes($nodes);
		$flow->setUpdated(new DateTime());
		$this->mapper->update($flow);
		$this->audit(flow: $flow, caller: $caller, old: $old);

		return ['status' => 'ok', 'reason' => null, 'detail' => null];
	}//end redeclare()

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
	 * @param string $runAs  The account the trigger runs as.
	 *
	 * @return array The config.
	 */
	private function withDeclaration(array $config, string $caller, string $runAs): array {
		if ($runAs === $caller) {
			unset($config[FlowTriggerValidator::CONFIG_DECLARED_BY]);

			return $config;
		}

		$config[FlowTriggerValidator::CONFIG_DECLARED_BY] = $caller;

		return $config;
	}//end withDeclaration()

	/**
	 * The refusal when the caller may not act as the account, null when they may.
	 *
	 * Fail closed: an unreachable delegation service refuses.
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

		try {
			$service = $this->container->get(DelegationService::class);
			$verdict = $service->verdictFor(
				request: new DelegationRequest(principal: $caller, actingAs: $runAs, scope: [], now: new DateTime())
			);
		} catch (Throwable $e) {
			$this->logger->error(
				message: '[FlowRedeclaration] Could not resolve the delegation; refusing: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'caller' => $caller, 'runAs' => $runAs]
			);

			return $this->refused(
				reason: self::REASON_UNREADABLE,
				detail: 'The delegation store could not be reached, so the declaration was not taken over.'
			);
		}

		if ($verdict->permitted === true) {
			return null;
		}

		return $this->refused(reason: $verdict->reason, detail: $verdict->detail);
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
	 * @param Flow     $flow   The stored flow.
	 * @param string   $caller The new declarer.
	 * @param string[] $old    The previous declarer per trigger, empty string for none.
	 *
	 * @return void
	 */
	private function audit(Flow $flow, string $caller, array $old): void {
		$this->logger->info(
			message: '[FlowRedeclaration] "' . $caller . '" took over the runAs declaration of flow "' . (string)$flow->getUuid() . '"',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'flow' => (string)$flow->getUuid(),
				'newDeclarer' => $caller,
				'oldDeclarers' => $old,
			]
		);
	}//end audit()
}//end class
