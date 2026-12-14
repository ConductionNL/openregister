<?php

/**
 * Asks an agent performer to take its turn on a user task.
 *
 * Split out of UserTaskPerformers, which decides who a task is for; this
 * class is the one place that knows HOW an agent is asked: by dispatching
 * `AgentRunRequestedEvent`, never by invoking a runtime.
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
 * @spec openspec/specs/flow-user-task-node/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Event\AgentRunDispatch;
use OCA\OpenRegister\Event\AgentRunInstruction;
use OCA\OpenRegister\Event\AgentRunRequestedEvent;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Flow\Principal\AgentPrincipalResolver;
use OCA\OpenRegister\Service\Flow\Principal\PrincipalReference;
use OCP\EventDispatcher\IEventDispatcher;

/**
 * Dispatches an agent performer's turn.
 *
 * @spec openspec/specs/flow-user-task-node/spec.md
 */
final class UserTaskAgentRequest {

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher|null $events Where an agent's turn is asked for; null asks nobody.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md
	 */
	public function __construct(
		private readonly ?IEventDispatcher $events=null,
	) {
	}//end __construct()

	/**
	 * Ask an agent performer to take its turn.
	 *
	 * 🔴 IT DISPATCHES; IT NEVER INVOKES A RUNTIME. The engine has no business
	 * knowing how an agent runs, and naming the app that does would put a
	 * consuming app's name in OpenRegister (gate-27, ADR-022). The app that
	 * owns agents listens, does the work, and completes the task through the
	 * ORDINARY verbs — the same guard, the same audit, the same outcome
	 * vocabulary a person's answer takes.
	 *
	 * That is also why the task is created FIRST and this is called second: the
	 * agent needs something to complete, and if nothing is listening the task
	 * simply sits there, reassignable to a person like any other.
	 *
	 * ⚠️ THIS IS THE EVENT'S FIRST DISPATCHER. `AgentRunRequestedEvent` was
	 * declared and never fired by anything — an event nobody sends is a
	 * contract nobody can rely on.
	 *
	 * @param UserTaskStep $step The step configuration and run context.
	 * @param Task         $task The task just created.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-typed-principals/spec.md
	 */
	public function ask(UserTaskStep $step, Task $task): void {
		if ($this->events === null) {
			return;
		}

		$event = self::event(step: $step, task: $task);
		if ($event !== null) {
			$this->events->dispatchTyped($event);
		}

	}//end ask()

	/**
	 * The event that asks the step's first agent assignee for its turn, or null when no assignee is an agent.
	 *
	 * @param UserTaskStep $step The step configuration and run context.
	 * @param Task         $task The task just created.
	 *
	 * @return AgentRunRequestedEvent|null The event.
	 */
	private static function event(UserTaskStep $step, Task $task): ?AgentRunRequestedEvent {
		$agent = self::firstAgent(assignee: ($step->config['assignee'] ?? null));
		if ($agent === null) {
			return null;
		}

		return new AgentRunRequestedEvent(
			subject: self::subject(config: $step->config, task: $task),
			instruction: self::instruction(config: $step->config, agent: $agent),
			dispatch: self::dispatch(config: $step->config, context: $step->context)
		);
	}//end event()

	/**
	 * The first agent among a step's assignees, or null when none is an agent.
	 *
	 * @param mixed $assignee The step's `assignee` setting.
	 *
	 * @return PrincipalReference|null The agent.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) `PrincipalReference::listFrom()` is
	 * a named constructor on a value object, which this rule cannot tell apart
	 * from a static call into a service.
	 */
	private static function firstAgent(mixed $assignee): ?PrincipalReference {
		foreach (PrincipalReference::listFrom(value: $assignee) as $reference) {
			if ($reference->type === AgentPrincipalResolver::TYPE) {
				return $reference;
			}
		}

		return null;
	}//end firstAgent()

	/**
	 * The object the agent works on: the task just created, in the step's subject register and schema.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 * @param Task                 $task   The task just created.
	 *
	 * @return ObjectRef The subject.
	 */
	private static function subject(array $config, Task $task): ObjectRef {
		return new ObjectRef(
			register: trim((string)($config['subjectRegister'] ?? '')),
			schema: trim((string)($config['subjectSchema'] ?? '')),
			id: (string)$task->getUuid()
		);
	}//end subject()

	/**
	 * What the agent is asked to do.
	 *
	 * A person gets fields to fill in; an agent gets a prompt. An agent asked
	 * nothing at all cannot know what the step wanted, so the title stands in
	 * rather than an empty string.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 * @param PrincipalReference   $agent  The agent asked.
	 *
	 * @return AgentRunInstruction The instruction.
	 */
	private static function instruction(array $config, PrincipalReference $agent): AgentRunInstruction {
		return new AgentRunInstruction(
			agent: $agent->id,
			skill: ($config['skill'] ?? null),
			prompt: trim((string)($config['prompt'] ?? ($config['title'] ?? ''))),
			resultField: trim((string)($config['outcomeKey'] ?? ''))
		);
	}//end instruction()

	/**
	 * How the run is released: approval, mode and the flow it belongs to.
	 *
	 * @param array<string, mixed> $config  The step configuration.
	 * @param array<string, mixed> $context The run context.
	 *
	 * @return AgentRunDispatch The dispatch settings.
	 */
	private static function dispatch(array $config, array $context): AgentRunDispatch {
		return new AgentRunDispatch(
			requiresApproval: (bool)($config['requiresApproval'] ?? false),
			mode: trim((string)($config['mode'] ?? 'task')),
			flowName: trim((string)($context['flowName'] ?? ''))
		);
	}//end dispatch()
}//end class
