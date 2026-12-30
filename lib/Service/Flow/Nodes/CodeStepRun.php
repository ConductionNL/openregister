<?php

/**
 * CodeStepRun: one code step's call to the flow-code-runner, and what its answer becomes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\CodeRun;
use OCA\OpenRegister\Service\Flow\CodeRunLimits;
use OCA\OpenRegister\Service\Flow\CodeRunAnswer;
use OCA\OpenRegister\Service\Flow\CodeRunFailedException;
use OCA\OpenRegister\Service\Flow\CodeRunnerClientInterface;
use OCA\OpenRegister\Service\Flow\FlowItemOptions;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowStepReport;

/**
 * Sends a code step's items to the runner and reads the output items back.
 *
 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
 */
class CodeStepRun {

	/**
	 * Constructor.
	 *
	 * @param CodeRunnerClientInterface $runner The flow-code-runner ExApp.
	 * @param string[]                  $egress The hosts the code may reach.
	 */
	public function __construct(
		private readonly CodeRunnerClientInterface $runner,
		private readonly array $egress=[],
	) {
	}//end __construct()

	/**
	 * Send the items to the runner and return what the code made of them.
	 *
	 * @param FlowNodeCall $call The input items, the step configuration and the run context.
	 *
	 * @return array The output items.
	 */
	public function execute(FlowNodeCall $call): array {
		$config = $call->config;
		$mode   = (string)($config['mode'] ?? 'perItem');
		$inputs = self::inputsOf(items: $call->items);
		$report = self::reportOf(context: $call->context);
		$answer = $this->run(run: $this->runOf(config: $config, inputs: $inputs), report: $report);

		self::reportLogs(report: $report, logs: $answer->logs);
		$report?->put(key: 'runner', value: ['durationMs' => $answer->durationMs, 'itemsIn' => count($inputs), 'itemsOut' => count($answer->items)]);

		// Per item with one answer per input, each output keeps its input's
		// index, so provenance survives the step as it does through a filter.
		return self::outputsOf(items: $answer->items, paired: ($mode === 'perItem' && count($answer->items) === count($inputs)));
	}//end execute()

	/**
	 * The run the runner is handed, with the step's source reported first.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 * @param array                $inputs The runner's input items.
	 *
	 * @return CodeRun The run.
	 */
	private function runOf(array $config, array $inputs): CodeRun {
		return new CodeRun(
			source: (string)($config['source'] ?? ''),
			mode: (string)($config['mode'] ?? 'perItem'),
			items: $inputs,
			limits: new CodeRunLimits(
				timeoutMs: (int)($config['timeoutMs'] ?? CodeNode::DEFAULT_TIMEOUT_MS),
				memoryMb: (int)($config['memoryMb'] ?? CodeNode::DEFAULT_MEMORY_MB),
				egress: $this->egress
			)
		);
	}//end runOf()

	/**
	 * The runner's input items: each flow item's JSON payload.
	 *
	 * @param array<int|string, array<string, mixed>> $items The flow items.
	 *
	 * @return list<array{json: array<mixed>}> The inputs, in order.
	 */
	private static function inputsOf(array $items): array {
		$inputs = [];
		foreach (array_values($items) as $item) {
			$inputs[] = ['json' => (array)($item[FlowItems::JSON] ?? [])];
		}

		return $inputs;
	}//end inputsOf()

	/**
	 * The flow items the runner's answer becomes.
	 *
	 * @param array<int|string, mixed> $items  The runner's output items.
	 * @param bool              $paired Whether each output keeps its input's index.
	 *
	 * @return list<array<string, mixed>> The output items.
	 */
	private static function outputsOf(array $items, bool $paired): array {
		$outputs = [];
		foreach ($items as $index => $item) {
			$fromIndex = null;
			if ($paired === true) {
				$fromIndex = $index;
			}

			$outputs[] = self::outputItem(item: $item, fromIndex: $fromIndex);
		}

		return $outputs;
	}//end outputsOf()

	/**
	 * The step report the engine handed in the run context, if any.
	 *
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return FlowStepReport|null The report.
	 */
	private static function reportOf(array $context): ?FlowStepReport {
		$report = ($context[FlowStepReport::CONTEXT_KEY] ?? null);
		if (($report instanceof FlowStepReport) === false) {
			return null;
		}

		return $report;
	}//end reportOf()

	/**
	 * Hand a run to the runner; on failure, report its logs and the failure, then rethrow.
	 *
	 * @param CodeRun             $run    The run.
	 * @param FlowStepReport|null $report The step report, when the engine handed one.
	 *
	 * @return CodeRunAnswer The runner's answer.
	 *
	 * @throws CodeRunFailedException When the runner is absent or the code fails.
	 */
	private function run(CodeRun $run, ?FlowStepReport $report): CodeRunAnswer {
		$report?->put(
			key: 'code',
			value: ['language' => CodeNode::LANGUAGE, 'mode' => $run->mode, 'sourceHash' => hash('sha256', $run->source), 'source' => $run->source]
		);

		try {
			return $this->runner->run($run);
		} catch (CodeRunFailedException $failed) {
			// A failed run keeps what the runner logged before it stopped, beside the source that failed.
			self::reportLogs(report: $report, logs: $failed->getLogs());
			$report?->line(level: 'error', message: $failed->getMessage());
			throw $failed;
		}
	}//end run()

	/**
	 * One output item from one runner answer: its `json` when it has one, else the answer itself.
	 *
	 * @param mixed           $item      The answer item.
	 * @param int|string|null $fromIndex The input index this answer pairs with, or null when answers do not pair one to one.
	 *
	 * @return array The flow item.
	 */
	private static function outputItem(mixed $item, int|string|null $fromIndex): array {
		$json = $item;
		if (is_array($item[FlowItems::JSON] ?? null) === true) {
			$json = $item[FlowItems::JSON];
		}

		$options = new FlowItemOptions();
		if ($fromIndex !== null) {
			$options = new FlowItemOptions(fromItemIndex: $fromIndex);
		}

		return FlowItems::item(json: $json, options: $options);
	}//end outputItem()

	/**
	 * Copy the runner's log lines into the step report, as info lines.
	 *
	 * @param FlowStepReport|null $report The step report, when the engine handed one.
	 * @param array<int, mixed>   $logs   The runner's log lines.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-13-flow-code-step-in-a-sidecar/specs/flow-engine/spec.md#requirement-a-code-step-runs-authored-javascript-outside-nextcloud
	 */
	private static function reportLogs(?FlowStepReport $report, array $logs): void {
		foreach ($logs as $line) {
			$report?->line(level: 'info', message: (string) $line);
		}
	}//end reportLogs()
}//end class
