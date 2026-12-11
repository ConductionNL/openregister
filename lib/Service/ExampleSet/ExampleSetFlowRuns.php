<?php

/**
 * OpenRegister Example Set Flow Runs
 *
 * The runs a set's flow carries. A finished run makes a case's run history
 * read as it would after real work. A waiting run is parked on one
 * `openregister.user-task` step and written as that step leaves a live wait,
 * so the flow worker treats it as one: it is written with an empty resume slot
 * and no heartbeat, and the task of the same fragment that names it fills the
 * slot with its uuid and sets the heartbeat. From then on the heartbeat
 * re-reads the open task and parks again, and completing the task continues
 * the run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-flow-may-carry-finished-runs
 * @spec openspec/specs/example-sets/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowRunSeedInterface;
use Psr\Container\ContainerInterface;

/**
 * Checks and writes the runs of a set's flows, and fills a waiting run's slot.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class ExampleSetFlowRuns {
	/**
	 * The run fields a fragment may set.
	 */
	public const FIELDS = [
		'key',
		'node',
		'status',
		'subject',
		'subjectRegister',
		'subjectSchema',
		'trigger',
		'triggeredBy',
		'error',
		'created',
		'updated',
	];

	/**
	 * The step type a run may wait on: the task of the same fragment fills its resume slot (TaskSeedInterface::seed).
	 */
	public const STEP_TYPE = 'openregister.user-task';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Hands out the run mapper on first use.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Why the declared runs of a flow cannot be written, or ''.
	 *
	 * A run is finished, or waits on a user-task step: a queued or running run
	 * would be picked up by the flow worker and executed.
	 *
	 * @param mixed $runs  The declared runs.
	 * @param mixed $nodes The flow's declared steps.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-flow-may-carry-finished-runs
	 */
	public function refusal(mixed $runs, mixed $nodes): string {
		if (is_array($runs) === false || array_is_list($runs) === false) {
			return 'runs is a list';
		}

		$check = new ExampleSetFlowRunCheck();
		foreach ($runs as $run) {
			$refusal = $check->refusal(run: (array) $run, nodes: $nodes);
			if ($refusal !== '') {
				return $refusal;
			}
		}

		return '';
	}//end refusal()

	/**
	 * The fragment's waiting runs that no task of the fragment names: their slot would stay empty.
	 *
	 * @param array<string, mixed> $fragment The fragment.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function unnamedRefusals(array $fragment): array {
		$named    = array_map(static fn (mixed $task): string => trim((string) ($task['data']['runUuid'] ?? '')), (array) ($fragment['tasks'] ?? []));
		$refusals = [];
		foreach ((array) ($fragment['flows'] ?? []) as $flow) {
			foreach ($this->unnamedIn(flow: $flow, named: $named) as $refusal) {
				$refusals[] = $fragment['file'].': '.$refusal;
			}
		}

		return $refusals;
	}//end unnamedRefusals()

	/**
	 * The waiting runs of one flow that none of the named runs is, each as a refusal without the fragment's file.
	 *
	 * @param mixed              $flow  The declared flow.
	 * @param array<int, string> $named The runs the fragment's tasks name, as `{{flow:key.runs.key}}`.
	 *
	 * @return array<int, string>
	 */
	private function unnamedIn(mixed $flow, array $named): array {
		$refusals = [];
		foreach ($this->waitingKeys(runs: (array) ($flow['data']['runs'] ?? [])) as $key) {
			$reference = '{{flow:'.$flow['key'].'.runs.'.$key.'}}';
			if (in_array($reference, $named, true) === false) {
				$refusals[] = 'flow "'.$flow['key'].'": waiting run "'.$key.'": no task of its fragment names it ('.$reference.' as runUuid)';
			}
		}

		return $refusals;
	}//end unnamedIn()

	/**
	 * The keys of the waiting runs among declared runs; a waiting run without a key has none to name.
	 *
	 * @param array<int|string, mixed> $runs The declared runs.
	 *
	 * @return array<int, string>
	 */
	private function waitingKeys(array $runs): array {
		$keys = [];
		foreach ($runs as $run) {
			$run = (array) $run;
			if (($run['status'] ?? null) === FlowRun::STATUS_SUSPENDED && is_string($run['key'] ?? null) === true) {
				$keys[] = $run['key'];
			}
		}

		return $keys;
	}//end waitingKeys()

	/**
	 * Why a task cannot wait in the run it names, or '': a run without its step, a run no flow of the set
	 * declares as waiting, or a step the run does not wait on.
	 *
	 * @param array<string, mixed> $data    The filled task fields.
	 * @param array<string, mixed> $context The fill context, with the fragment's flows.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function taskRefusal(array $data, array $context): string {
		$run  = trim((string) ($data['runUuid'] ?? ''));
		$node = trim((string) ($data['nodeId'] ?? ''));
		if (($run === '') !== ($node === '')) {
			return 'runUuid and nodeId go together: the run the task waits in, and the step';
		}

		if ($run === '') {
			return '';
		}

		return $this->stepRefusal(step: ['run' => $run, 'node' => $node], waitsOn: $this->stepOf(run: $run, context: $context));
	}//end taskRefusal()

	/**
	 * The step a waiting run waits on, from the first flow of the set that declares the run; null when none does.
	 *
	 * @param string               $run     The run's uuid.
	 * @param array<string, mixed> $context The fill context, with the fragment's flows.
	 *
	 * @return mixed
	 */
	private function stepOf(string $run, array $context): mixed {
		foreach ((array) ($context['flows'] ?? []) as $flow) {
			$waitsOn = ($flow['waitsOn'][$run] ?? null);
			if ($waitsOn !== null) {
				return $waitsOn;
			}
		}

		return null;
	}//end stepOf()

	/**
	 * Why a task cannot wait on a step of a run, or ''.
	 *
	 * @param array{run: string, node: string} $step    The run and the step the task names.
	 * @param mixed                            $waitsOn The step the run waits on, or null for a run no flow declares.
	 *
	 * @return string
	 */
	private function stepRefusal(array $step, mixed $waitsOn): string {
		if ($waitsOn === null) {
			return 'runUuid "'.$step['run'].'" is not a waiting run a flow of the set declares';
		}

		if ($waitsOn !== $step['node']) {
			return 'nodeId "'.$step['node'].'" is not the step run "'.$step['run'].'" waits on ("'.$waitsOn.'")';
		}

		return '';
	}//end stepRefusal()

	/**
	 * Store the declared runs of a stored flow, in the flow's organisation.
	 *
	 * @param ExampleSetRunsWrite $write The stored flow's uuid, its version and the runs.
	 *
	 * @return array{runs?: array<string, string>, waitsOn?: array<string, string>} `runs` (run key to uuid) and
	 *                                                                             `waitsOn` (waiting run uuid to step),
	 *                                                                             each present only when it holds something.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function write(ExampleSetRunsWrite $write): array {
		$entry = [];
		foreach ($write->runs as $run) {
			$entry = array_replace_recursive($entry, $this->seed(write: $write, run: $run));
		}

		return $entry;
	}//end write()

	/**
	 * Store one run through the Processes run seed port, parked when it waits, and say what the record keeps of it.
	 *
	 * @param ExampleSetRunsWrite  $write The flow the run belongs to and the version it ran.
	 * @param array<string, mixed> $run   The run's fields.
	 *
	 * @return array<string, array<string, string>> `waitsOn` (run uuid => step) for a waiting run, `runs` (key => uuid) for a keyed one.
	 */
	private function seed(ExampleSetRunsWrite $write, array $run): array {
		$uuid  = $this->container->get(FlowRunSeedInterface::class)->seed(
			run: ['flow' => $write->flowUuid, 'flowVersion' => $write->version] + $run
		);
		$entry = [];
		if (($run['status'] ?? null) === FlowRun::STATUS_SUSPENDED) {
			$entry['waitsOn'][$uuid] = (string) $run['node'];
		}

		if (is_string($run['key'] ?? null) === true) {
			$entry['runs'][$run['key']] = $uuid;
		}

		return $entry;
	}//end seed()
}//end class
