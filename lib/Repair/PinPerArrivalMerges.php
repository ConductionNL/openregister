<?php

/**
 * PinPerArrivalMerges: keep stored flows firing their merges as they did.
 *
 * Since `flow-token-semantics` a node that two or more edges lead to waits for
 * every branch that can still reach it and fires once. Before, it fired once
 * per arriving branch. This step writes `merge: "each"` on every such node of
 * every flow stored before the upgrade, so none of them changes behaviour; an
 * author removes it to adopt the new rule. The preflight warns where a step
 * that reads its whole input sits after such a merge.
 *
 * RUNS ONCE, behind an app config flag: a flow saved after the upgrade has the
 * new rule and must never be pinned by a later upgrade. Also under
 * `<install>`, so a fresh install records that it ran.
 *
 * NEVER THROWS. An upgrade that aborted over this pin would be a far worse
 * outcome than one flow adopting the new rule.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Kernel\Contracts\Processes\FlowGraphMaintenanceInterface;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Writes `merge: "each"` on the merges of flows stored before the new rule.
 *
 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
 */
class PinPerArrivalMerges implements IRepairStep {

	/**
	 * The app config flag that records the step ran.
	 */
	public const DONE_FLAG = 'flow_merge_rule_pinned';

	/**
	 * Flows read per page.
	 */
	private const PAGE_SIZE = 100;

	/**
	 * Why reads or writes failed, for the warnings.
	 *
	 * @var array<int, string>
	 */
	private array $errors = [];

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The container, for the flow maintenance port.
	 * @param IAppConfig         $appConfig The app config, for the run-once flag.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 */
	#[\Override]
	public function getName(): string {
		return 'Keep the merges of stored flows firing once per arriving branch';
	}//end getName()

	/**
	 * Pin every stored flow's merges, once.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-24-flow-token-semantics/specs/flow-token-semantics/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		if ($this->appConfig->hasKey('openregister', self::DONE_FLAG) === true) {
			return;
		}

		$pinned = $this->pinStored();
		$this->reportErrors(output: $output);
		if ($pinned === null) {
			return;
		}

		$this->appConfig->setValueString('openregister', self::DONE_FLAG, 'yes');
		$output->info(sprintf('OpenRegister: %d stored flow(s) keep their merges firing once per arriving branch (merge: "each").', $pinned));
	}//end run()

	/**
	 * Pin every stored flow's merges.
	 *
	 * @return int|null The flows written, or null when flow storage could not be read.
	 */
	private function pinStored(): ?int {
		try {
			$flows = $this->container->get(FlowGraphMaintenanceInterface::class);
		} catch (Throwable $e) {
			$this->errors[] = 'flow storage unavailable, merges not pinned yet: ' . $e->getMessage();
			return null;
		}

		return $this->pinAll(flows: $flows);
	}//end pinStored()

	/**
	 * Pin every page of flows.
	 *
	 * @param FlowGraphMaintenanceInterface $flows The stored flows.
	 *
	 * @return int|null The flows written, or null when a page could not be read.
	 */
	private function pinAll(FlowGraphMaintenanceInterface $flows): ?int {
		$pinned = 0;
		$offset = 0;
		$full   = true;
		while ($full === true) {
			$graphs = $this->page(flows: $flows, offset: $offset);
			if ($graphs === null) {
				return null;
			}

			$pinned += count(array_filter(array_map(fn (array $graph): bool => $this->pin(flows: $flows, graph: $graph), $graphs)));
			$offset += self::PAGE_SIZE;
			$full    = count($graphs) >= self::PAGE_SIZE;
		}

		return $pinned;
	}//end pinAll()

	/**
	 * One page of stored flows, or null when it cannot be read.
	 *
	 * @param FlowGraphMaintenanceInterface $flows  The stored flows.
	 * @param int                           $offset The first row.
	 *
	 * @return array<int, array{uuid: string, nodes: array, edges: array}>|null The flow graphs.
	 */
	private function page(FlowGraphMaintenanceInterface $flows, int $offset): ?array {
		try {
			return $flows->graphs(limit: self::PAGE_SIZE, offset: $offset);
		} catch (Throwable $e) {
			$this->errors[] = 'could not read flows to pin their merges: ' . $e->getMessage();
			return null;
		}
	}//end page()

	/**
	 * Warn about every read or write that failed.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 */
	private function reportErrors(IOutput $output): void {
		foreach ($this->errors as $error) {
			$output->warning('OpenRegister: ' . $error);
		}

		$this->errors = [];
	}//end reportErrors()

	/**
	 * Pin one flow's merges.
	 *
	 * A flow that cannot be written adopts the new rule; the step goes on
	 * with the others rather than failing the upgrade.
	 *
	 * @param FlowGraphMaintenanceInterface                   $flows The stored flows.
	 * @param array{uuid: string, nodes: array, edges: array} $graph The flow's graph.
	 *
	 * @return bool True when the flow was written.
	 */
	private function pin(FlowGraphMaintenanceInterface $flows, array $graph): bool {
		$nodes = (new PerArrivalMergePin())->pinned(nodes: $graph['nodes'], edges: $graph['edges']);
		if ($nodes === null) {
			return false;
		}

		try {
			$flows->replaceNodes(uuid: $graph['uuid'], nodes: $nodes);
		} catch (Throwable $e) {
			$this->errors[] = sprintf('could not pin the merges of flow "%s", it adopts the new rule: %s', $graph['uuid'], $e->getMessage());
			return false;
		}

		return true;
	}//end pin()
}//end class
