<?php

/**
 * TaskStepDeclarationResolver — the form declaration of the step a run-bound task came from.
 *
 * Split out of TaskFormResolver: resolving which graph a run walks (its
 * pinned version, or the live document for an unpinned test run) and finding
 * the step's config in it is its own concern, separate from describing the
 * form that declaration produces.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Task
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCP\IL10N;
use Throwable;
use UnexpectedValueException;

/**
 * Resolves the config of the step a run-bound task was created by.
 *
 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
 */
final class TaskStepDeclarationResolver {
	/**
	 * Constructor.
	 *
	 * @param TaskFormResolverServices $services The run, flow and published-graph readers.
	 * @param IL10N $l10n Translations, for reasons a performer reads.
	 */
	public function __construct(
		private readonly TaskFormResolverServices $services,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The config of the step a task was created by, in its run's graph.
	 *
	 * @param TaskInterface $task The task.
	 * @param string $runUuid The uuid of the run the task belongs to.
	 *
	 * @return array<string, mixed> The step's config, the declaration's source.
	 *
	 * @throws UnexpectedValueException When the run, its version or its step cannot be resolved.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	public function of(TaskInterface $task, string $runUuid): array {
		return $this->stepConfig(task: $task, run: $this->runOf(task: $task, runUuid: $runUuid));
	}//end of()

	/**
	 * The run a task belongs to.
	 *
	 * @param TaskInterface $task The task, for the message.
	 * @param string $runUuid The run's uuid.
	 *
	 * @return FlowRun The run.
	 *
	 * @throws UnexpectedValueException When the run no longer exists.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	private function runOf(TaskInterface $task, string $runUuid): FlowRun {
		try {
			return $this->services->runs->findByUuid(uuid: $runUuid);
		} catch (Throwable) {
			throw new UnexpectedValueException(
				$this->l10n->t('Task %1$s belongs to run %2$s, which no longer exists.', [(string)$task->getUuid(), $runUuid])
			);
		}
	}//end runOf()

	/**
	 * The config of the step the task was created by, in the run's graph.
	 *
	 * @param TaskInterface $task The task.
	 * @param FlowRun $run Its run.
	 *
	 * @return array<string, mixed> The step's config.
	 *
	 * @throws UnexpectedValueException When the graph cannot be resolved or has no such step.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-the-form-a-task-presents-is-the-one-its-flow-version-declared
	 */
	private function stepConfig(TaskInterface $task, FlowRun $run): array {
		$nodeId = trim((string)$task->getNodeId());
		$config = self::configOf(nodes: $this->nodesOf(run: $run), nodeId: $nodeId);
		if ($config !== null) {
			return $config;
		}

		throw new UnexpectedValueException(
			$this->l10n->t(
				'Version %1$s of flow %2$s has no step "%3$s", so the form of task %4$s cannot be resolved.',
				[$this->versionLabel(run: $run), (string)$run->getFlowId(), $nodeId, (string)$task->getUuid()]
			)
		);
	}//end stepConfig()

	/**
	 * The config of the first node carrying the step's id.
	 *
	 * @param array<int, mixed> $nodes The graph's node entries.
	 * @param string $nodeId The step's id.
	 *
	 * @return array<string, mixed>|null The step's config, or null when no node carries the id.
	 */
	private static function configOf(array $nodes, string $nodeId): ?array {
		foreach ($nodes as $node) {
			if (self::isStep(node: $node, nodeId: $nodeId) === true) {
				return (array)($node['config'] ?? []);
			}
		}

		return null;
	}//end configOf()

	/**
	 * Whether a node entry is the step with this id.
	 *
	 * @param mixed $node A node entry.
	 * @param string $nodeId The step's id.
	 *
	 * @return bool True when the entry is a node whose trimmed id matches.
	 *
	 * @psalm-assert-if-true array $node
	 * @phpstan-assert-if-true array<string, mixed> $node
	 */
	private static function isStep(mixed $node, string $nodeId): bool {
		return is_array($node) === true && trim((string)($node['id'] ?? '')) === $nodeId;
	}//end isStep()

	/**
	 * The nodes of the graph a run walks: its pinned version, or the live
	 * document for the one dispatch that may walk a draft, the interactive
	 * test run, which carries no pin because there is no published version
	 * to pin.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return array<int, mixed> The node entries.
	 *
	 * @throws UnexpectedValueException When the pinned version cannot be resolved.
	 */
	private function nodesOf(FlowRun $run): array {
		if ($run->getFlowVersion() === null) {
			return $this->liveNodesOf(run: $run);
		}

		return $this->pinnedNodesOf(run: $run);
	}//end nodesOf()

	/**
	 * The nodes of the published version a run is pinned to.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return array<int, mixed> The node entries.
	 *
	 * @throws UnexpectedValueException When the pinned version cannot be resolved.
	 */
	private function pinnedNodesOf(FlowRun $run): array {
		$graph = $this->services->published->ofRun(run: $run);
		if ($graph === null) {
			throw new UnexpectedValueException(
				$this->l10n->t(
					'Version %1$s of flow %2$s cannot be resolved, so the form of this task cannot be shown.',
					[$this->versionLabel(run: $run), (string)$run->getFlowId()]
				)
			);
		}

		return (array)($graph['nodes'] ?? []);
	}//end pinnedNodesOf()

	/**
	 * The nodes of the live flow document an unpinned test run walks.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return array<int, mixed> The node entries.
	 *
	 * @throws UnexpectedValueException When the flow no longer exists.
	 */
	private function liveNodesOf(FlowRun $run): array {
		try {
			return ($this->services->flows->findByUuid(uuid: (string)$run->getFlowId())->getNodes() ?? []);
		} catch (Throwable) {
			throw new UnexpectedValueException(
				$this->l10n->t('Flow %1$s no longer exists.', [(string)$run->getFlowId()])
			);
		}
	}//end liveNodesOf()

	/**
	 * A run's version for a message: its number, or "draft" for an unpinned test run.
	 *
	 * @param FlowRun $run The run.
	 *
	 * @return string The label.
	 */
	private function versionLabel(FlowRun $run): string {
		$version = $run->getFlowVersion();
		if ($version === null) {
			return 'draft';
		}

		return (string)$version;
	}//end versionLabel()
}//end class
