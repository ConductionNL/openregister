<?php
/**
 * FlowRunSeeds: the flow engine's seed port for runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\FlowMapperInterface;
use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowRunSeedInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

/**
 * Writes seeded runs, parks a run on a step, and fills the slot a parked run holds for its task.
 *
 * Keeps the run's resume state (FlowResumeState::CONTEXT_KEY) and the task slot
 * (FlowTaskNodeBridgeInterface::SLOT_*) inside Processes.
 *
 * @spec openspec/specs/example-sets/spec.md
 */
class FlowRunSeeds implements FlowRunSeedInterface {

	/**
	 * How long a filled slot waits before the scheduler looks at the run again.
	 */
	private const HEARTBEAT_MINUTES = 15;

	/**
	 * Constructor.
	 *
	 * @param FlowRunMapperInterface $runs  Stores and reads the runs.
	 * @param FlowMapperInterface    $flows Reads the flow a run belongs to.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly FlowRunMapperInterface $runs,
		private readonly FlowMapperInterface $flows,
	) {
	}//end __construct()

	/**
	 * Store a finished or parked run.
	 *
	 * @param array<string, mixed> $run The run fields.
	 *
	 * @return string The run uuid.
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function seed(array $run): string {
		$flow   = $this->flows->findByUuid((string) ($run['flow'] ?? ''));
		$entity = self::runEntity(run: $run, flow: $flow);
		self::stampTimes(entity: $entity, run: $run);
		if ($entity->getStatus() === FlowRun::STATUS_SUSPENDED) {
			$this->park(run: $entity, node: (string) ($run['node'] ?? ''));
		}

		$this->runs->insert($entity);

		return (string) $entity->getUuid();
	}//end seed()

	/**
	 * A new run of the flow, with the seed's status, subject, trigger and error.
	 *
	 * @param array<string, mixed> $run  The seed row.
	 * @param Flow                 $flow The flow the run belongs to.
	 *
	 * @return FlowRun The unsaved run.
	 */
	private static function runEntity(array $run, Flow $flow): FlowRun {
		$entity = new FlowRun();
		$entity->setUuid(Uuid::v4()->toRfc4122());
		$entity->setFlowId((string) $flow->getUuid());
		$entity->setFlowVersion(self::version(value: ($run['flowVersion'] ?? null)));
		$entity->setStatus((string) ($run['status'] ?? ''));
		$entity->setSubjectUuid((string) ($run['subject'] ?? ''));
		$entity->setSubjectRegister(($run['subjectRegister'] ?? null));
		$entity->setSubjectSchema(($run['subjectSchema'] ?? null));
		$entity->setTrigger((string) ($run['trigger'] ?? $flow->getTrigger() ?? 'manual'));
		$entity->setTriggeredBy(($run['triggeredBy'] ?? null));
		$entity->setError(($run['error'] ?? null));
		$entity->setOrganisation($flow->getOrganisation());

		return $entity;
	}//end runEntity()

	/**
	 * Set the run's created and updated times from the seed; updated defaults to created.
	 *
	 * @param FlowRun              $entity The run.
	 * @param array<string, mixed> $run    The seed row.
	 *
	 * @return void
	 */
	private static function stampTimes(FlowRun $entity, array $run): void {
		$created = new DateTime((string) ($run['created'] ?? 'now'));
		$entity->setCreated($created);
		$entity->setUpdated(new DateTime((string) ($run['updated'] ?? $created->format('c'))));
	}//end stampTimes()

	/**
	 * Whether the run exists and waits on a step.
	 *
	 * @param string $runUuid The run uuid.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	#[\Override]
	public function isParked(string $runUuid): bool {
		try {
			return $this->runs->findByUuid(uuid: $runUuid)->getStatus() === FlowRun::STATUS_SUSPENDED;
		} catch (Throwable) {
			return false;
		}
	}//end isParked()

	/**
	 * Put a task in the slot of the run that waits on it; nothing when no run is named.
	 *
	 * @param array{run: string, node: string, task: string} $slot The run uuid, the step it waits on and the task uuid.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/example-sets/spec.md
	 */
	public function holdTask(array $slot): void {
		if (trim($slot['run']) === '') {
			return;
		}

		$run = $this->runs->findByUuid(uuid: $slot['run']);
		$run->setContext($this->contextHoldingTask(context: (array) $run->getContext(), slot: $slot));
		$run->setResumeAt((new DateTime())->modify('+'.self::HEARTBEAT_MINUTES.' minutes'));
		$run->setUpdated(new DateTime());
		$this->runs->update($run);
	}//end holdTask()

	/**
	 * The run context with the task recorded in the slot of the step that waits on it.
	 *
	 * @param array<string, mixed>                           $context The run's context.
	 * @param array{run: string, node: string, task: string} $slot    The run uuid, the step it waits on and the task uuid.
	 *
	 * @return array<string, mixed> The context; what the slot already held is kept.
	 */
	private function contextHoldingTask(array $context, array $slot): array {
		$slots = (array) ($context[FlowResumeState::CONTEXT_KEY] ?? []);

		$slots[$slot['node']] = [
			FlowTaskNodeBridgeInterface::SLOT_TASK_UUID => $slot['task'],
			FlowTaskNodeBridgeInterface::SLOT_ASKED_AT  => (new DateTime())->format('c'),
		] + (array) ($slots[$slot['node']] ?? []);
		$context[FlowResumeState::CONTEXT_KEY] = $slots;

		return $context;
	}//end contextHoldingTask()

	/**
	 * Park a run on a step, as the engine leaves one that waits on a user task.
	 *
	 * @param FlowRun $run  The run.
	 * @param string  $node The step it waits on.
	 *
	 * @return void
	 */
	private function park(FlowRun $run, string $node): void {
		$item  = ['json' => [], 'binary' => [], 'pairedItem' => ['item' => 0]];
		$actor = $run->getTriggeredBy();

		$run->setMarking([$node => 1]);
		$run->setPlaceItems([$node => [$item]]);
		$run->setItems([$item]);
		$run->setRunAs($actor);
		$run->setResumeAt(null);
		$run->setContext(self::parkedContext(run: $run, node: $node));
	}//end park()

	/**
	 * The context of a run parked on a step: its identity, its actor and an empty slot for the step.
	 *
	 * @param FlowRun $run  The run.
	 * @param string  $node The step it waits on.
	 *
	 * @return array<string, mixed> The context.
	 */
	private static function parkedContext(FlowRun $run, string $node): array {
		$actor = $run->getTriggeredBy();

		return [
			'runUuid'                    => $run->getUuid(),
			'flowId'                     => $run->getFlowId(),
			'triggeredBy'                => $actor,
			'runAs'                      => $actor,
			FlowResumeState::CONTEXT_KEY => [$node => []],
		];
	}//end parkedContext()

	/**
	 * A flow version as an int, or null.
	 *
	 * @param mixed $value The declared version.
	 *
	 * @return int|null
	 */
	private static function version(mixed $value): ?int {
		if ($value === null) {
			return null;
		}

		return (int) $value;
	}//end version()
}//end class
