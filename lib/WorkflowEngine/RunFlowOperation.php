<?php

/**
 * "Run an OpenRegister flow" — a native Nextcloud Flow operation.
 *
 * The second half of the two-way composition with the visual flow builder:
 * this registers OpenRegister flows as an operation *in* native Nextcloud Flow.
 * An administrator builds a Flow rule on an OpenRegister object event, adds the
 * engine's rich checks (e.g. "confidentiality is high", "register is X"), and
 * selects this operation with the name of a flow declared on the object's
 * schema. When the rule matches, the named flow's actions run against the
 * object.
 *
 * This is deliberately distinct from the always-on
 * {@see \OCA\OpenRegister\Service\Flow\FlowTriggerService}, which queues a
 * run of every flow whose trigger matches, unconditionally. Routing a flow through Nextcloud
 * Flow gates it behind the engine's check system, so the two systems compose
 * rather than duplicate.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category WorkflowEngine
 * @package  OCA\OpenRegister\WorkflowEngine
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/visual-flow-builder/specs/integration-flow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\WorkflowEngine;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCP\EventDispatcher\Event;
use OCP\WorkflowEngine\IManager;
use OCP\WorkflowEngine\IRuleMatcher;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;

/**
 * Runs a named OpenRegister flow when a matching Nextcloud Flow rule fires.
 */
class RunFlowOperation implements RunFlowOperationInterface {
	/**
	 * Constructor.
	 *
	 * @param FlowNodePresentation  $presentation Translations for the labels and the refusal, and the icon path.
	 * @param RunFlowOperationFlows $flowRuns     Resolves a flow by name and queues its run.
	 * @param LoggerInterface       $logger       Logs skipped/failed invocations.
	 */
	public function __construct(
		private readonly FlowNodePresentation $presentation,
		private readonly RunFlowOperationFlows $flowRuns,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Operation label in the Flow rule builder.
	 *
	 * @return string
	 */
	#[\Override]
	public function getDisplayName(): string {
		return $this->presentation->l10n->t('Run an OpenRegister flow');
	}//end getDisplayName()

	/**
	 * Operation description.
	 *
	 * @return string
	 */
	#[\Override]
	public function getDescription(): string {
		return $this->presentation->l10n->t('Run a flow declared on the object\'s schema (by name) when this rule matches.');
	}//end getDescription()

	/**
	 * Operation icon.
	 *
	 * @return string
	 */
	#[\Override]
	public function getIcon(): string {
		return $this->presentation->urls->imagePath('core', 'actions/play.svg');
	}//end getIcon()

	/**
	 * The entity this operation is scoped to (OpenRegister objects only).
	 *
	 * @return string
	 */
	#[\Override]
	public function getEntityId(): string {
		return RegisterObjectEntity::class;
	}//end getEntityId()

	/**
	 * Available at both admin and user rule scope.
	 *
	 * @param int $scope One of IManager::SCOPE_*.
	 *
	 * @return bool
	 */
	#[\Override]
	public function isAvailableForScope(int $scope): bool {
		return $scope === IManager::SCOPE_ADMIN || $scope === IManager::SCOPE_USER;
	}//end isAvailableForScope()

	/**
	 * Validate the configured operation value (a non-empty flow name).
	 *
	 * @param string $name Rule name.
	 * @param array<int, mixed> $checks Configured checks.
	 * @param string $operation The flow name to run.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When no flow name is provided.
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) IOperation fixes the signature.
	 */
	#[\Override]
	public function validateOperation(string $name, array $checks, string $operation): void {
		if (trim($operation) === '') {
			throw new UnexpectedValueException($this->presentation->l10n->t('Please provide the name of the OpenRegister flow to run.'));
		}
	}//end validateOperation()

	/**
	 * Run the configured flow(s) for the object the event carries.
	 *
	 * @param string $eventName The dispatched event class name.
	 * @param Event $event The dispatched event.
	 * @param IRuleMatcher $ruleMatcher Matcher exposing the configured operations.
	 *
	 * @return void
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) IOperation fixes the signature.
	 */
	#[\Override]
	public function onEvent(string $eventName, Event $event, IRuleMatcher $ruleMatcher): void {
		$object = (new LifecycleEventObject())->of(event: $event);
		if ($object !== null) {
			$this->runMatchedFlows(ruleMatcher: $ruleMatcher, object: $object);
		}
	}//end onEvent()

	/**
	 * Run every flow the matched rules name for this object.
	 *
	 * @param IRuleMatcher $ruleMatcher Matcher exposing the configured operations.
	 * @param ObjectEntity $object      The object the event carried.
	 *
	 * @return void
	 */
	private function runMatchedFlows(IRuleMatcher $ruleMatcher, ObjectEntity $object): void {
		try {
			$flows = $ruleMatcher->getFlows(false);
		} catch (\Throwable $e) {
			$this->logger->debug('RunFlowOperation: no matching flows: ' . $e->getMessage());
			return;
		}

		foreach ($flows as $flow) {
			$flowName = trim((string)($flow['operation'] ?? ''));
			if ($flowName !== '') {
				$this->runFlowNamed(name: $flowName, object: $object);
			}
		}
	}//end runMatchedFlows()

	/**
	 * Queue an engine run of the flow with this name.
	 *
	 * A Flow rule names a flow by its LABEL, because that is what an
	 * administrator picked in the rule builder — not a uuid. Resolution is
	 * therefore by name, and an ambiguous name is refused rather than guessed
	 * at: two flows sharing a label is a configuration mistake, and picking one
	 * would make the rule silently run the wrong graph.
	 *
	 * The run is QUEUED, not executed. A Flow rule fires inside the dispatch of
	 * whatever matched it, and an arbitrary graph must not sit on that path.
	 *
	 * @param string $name The flow's name, as configured on the rule.
	 * @param ObjectEntity $object The object the event carried.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
	 */
	private function runFlowNamed(string $name, ObjectEntity $object): void {
		$flow = $this->uniqueFlowNamed(name: $name);
		if ($flow === null) {
			return;
		}

		if ($flow->canDispatch() === false) {
			$this->logger->warning(
				'RunFlowOperation: flow "' . $name . '" is disabled or has no owner, so it was not dispatched.'
			);
			return;
		}

		$this->queueFlowRun(flow: $flow, object: $object);
	}//end runFlowNamed()

	/**
	 * The one flow with this name, or null (logged) when it cannot be listed or the name is ambiguous or unknown.
	 *
	 * @param string $name The flow's name, as configured on the rule.
	 *
	 * @return Flow|null The flow.
	 */
	private function uniqueFlowNamed(string $name): ?Flow {
		$matches = $this->flowsNamed(name: $name);
		if ($matches === null) {
			return null;
		}

		if (count($matches) !== 1) {
			$this->logger->warning(
				'RunFlowOperation: flow "' . $name . '" resolved to ' . count($matches)
				. ' flows; refusing to guess which one the rule meant.'
			);
			return null;
		}

		return $matches[0];
	}//end uniqueFlowNamed()

	/**
	 * Queue an engine run of the flow, as its owner, with the object as subject.
	 *
	 * @param Flow         $flow   The dispatchable flow.
	 * @param ObjectEntity $object The object the event carried.
	 *
	 * @return void
	 */
	private function queueFlowRun(Flow $flow, ObjectEntity $object): void {
		try {
			$this->flowRuns->runner->queueRun(
				flowId: (string)$flow->getUuid(),
				options: new FlowRunQueueOptions(
					subject: $this->subjectOf(object: $object),
					trigger: 'nextcloud-flow',
					user: $flow->getOwner()
				)
			);
		} catch (\Throwable $e) {
			$this->logger->warning('RunFlowOperation: could not queue flow "' . $flow->getName() . '": ' . $e->getMessage());
		}
	}//end queueFlowRun()

	/**
	 * Every stored flow (first 500) carrying this name, or null (logged) when the flows cannot be listed.
	 *
	 * @param string $name The flow's name, as configured on the rule.
	 *
	 * @return array<int, Flow>|null The flows with that name.
	 */
	private function flowsNamed(string $name): ?array {
		try {
			$flows = $this->flowRuns->flows->findAllFlows(query: new ListQuery(limit: 500));
		} catch (\Throwable $e) {
			$this->logger->warning('RunFlowOperation: could not resolve flow "' . $name . '": ' . $e->getMessage());
			return null;
		}

		return array_values(array_filter($flows, static fn ($f): bool => $f->getName() === $name));
	}//end flowsNamed()

	/**
	 * The run subject for the object the event carried.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array{uuid: string|null, register: string, schema: string} The subject.
	 */
	private function subjectOf(ObjectEntity $object): array {
		return [
			'uuid' => $object->getUuid(),
			'register' => (string)$object->getRegister(),
			'schema' => (string)$object->getSchema(),
		];
	}//end subjectOf()
}//end class
