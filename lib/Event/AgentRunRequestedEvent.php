<?php

/**
 * OpenRegister AgentRunRequestedEvent
 *
 * Cross-app command event (ADR-041): dispatched by FlowActionService when a
 * declarative `x-openregister-flows` action of `type: "agent"` fires. OpenRegister
 * does NOT invoke an agent runtime itself and does NOT call Hermiq directly
 * (direct cross-app RPC is gate-27-forbidden) — it only carries the provenance and
 * the requested-run payload. A consuming app (Hermiq) registers an IEventListener
 * for this event and performs the governed run through its own services.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\ReleasedArguments;
use OCP\EventDispatcher\Event;
use Symfony\Component\Uid\Uuid;

/**
 * Event dispatched to request a governed agent run against a triggering object.
 *
 * Carries provenance (the triggering object's uuid/register/schema) plus the
 * requested-run payload (agent/skill refs, the rendered prompt, the field to write
 * the result to, whether human approval is required, and the dispatch mode).
 * `mode` is `"async"` only in v1 — a consumer MUST treat any other mode as
 * unsupported and skip the run rather than execute it inline.
 *
 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
 */
class AgentRunRequestedEvent extends Event {

	/**
	 * The release's separate values after the first three slots, in its positional order, with their defaults.
	 *
	 * @var array<string,mixed>
	 */
	public const RELEASED_ARGUMENTS = [
		'agent'            => null,
		'skill'            => null,
		'prompt'           => null,
		'resultField'      => null,
		'requiresApproval' => false,
		'mode'             => null,
		'flowName'         => null,
		'subjectUuid'      => null,
		'subjectRegister'  => null,
		'subjectSchema'    => null,
	];

	/**
	 * A generated correlation id, unique per dispatch — lets a consumer de-duplicate
	 * a gated (pending-approval) run without a second identity scheme.
	 *
	 * @var string
	 */
	private string $correlationId;

	/**
	 * The triggering object.
	 *
	 * @var ObjectRef
	 */
	private readonly ObjectRef $subject;

	/**
	 * The agent, skill, rendered prompt and result field.
	 *
	 * @var AgentRunInstruction
	 */
	private readonly AgentRunInstruction $instruction;

	/**
	 * The approval gate, dispatch mode and owning flow.
	 *
	 * @var AgentRunDispatch
	 */
	private readonly AgentRunDispatch $dispatch;

	/**
	 * Constructor.
	 *
	 * Takes main's ObjectRef, AgentRunInstruction and AgentRunDispatch, or the release's ten separate
	 * values, by name or by position (strings in the first three slots); value objects win.
	 *
	 * @param ObjectRef|string|null           $subject          Register, schema and UUID of the triggering object; a string here is the
	 *                                                          release's positional `$subjectUuid`.
	 * @param AgentRunInstruction|string|null $instruction      The agent, skill, rendered prompt and result field; a string here is the
	 *                                                          release's positional `$subjectRegister`.
	 * @param AgentRunDispatch|string|null    $dispatch         The approval gate, dispatch mode and owning flow; a string here is the
	 *                                                          release's positional `$subjectSchema`.
	 * @param mixed                           ...$released      The release's separate values (see RELEASED_ARGUMENTS), by name or
	 *                                                          by position after the first three.
	 *
	 * @throws \Error When a released value is named that the release did not take.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ReleasedArguments::read() is the named constructor of the released values.
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function __construct(
		ObjectRef|string|null $subject = null,
		AgentRunInstruction|string|null $instruction = null,
		AgentRunDispatch|string|null $dispatch = null,
		mixed ...$released,
	) {
		parent::__construct();
		$values = ReleasedArguments::read(given: $released, defaults: self::RELEASED_ARGUMENTS)->all();
		$this->subject     = self::subjectOf(slots: [$subject, $instruction, $dispatch], values: $values);
		$this->instruction = self::instructionOf(slot: $instruction, values: $values);
		$this->dispatch    = self::dispatchOf(slot: $dispatch, values: $values);
		$this->correlationId = Uuid::v4()->toRfc4122();
	}//end __construct()

	/**
	 * The triggering object: main's ObjectRef in the first slot, else one built from the release's values.
	 *
	 * The release passed uuid, register and schema positionally, so a string in one of the
	 * first three slots stands in for the matching value unless that value was also given by name.
	 *
	 * @param array{0: ObjectRef|string|null, 1: mixed, 2: mixed} $slots  The first three constructor arguments.
	 * @param array<string, mixed>                                $values The release's values; its uuid, register and schema by name are read.
	 *
	 * @return ObjectRef
	 */
	private static function subjectOf(array $slots, array $values): ObjectRef {
		if ($slots[0] instanceof ObjectRef) {
			return $slots[0];
		}

		[$uuid, $register, $schema] = array_map(
			static fn (mixed $slot, ?string $value): string => self::namedOrPositional(slot: $slot, value: $value),
			$slots,
			[$values['subjectUuid'], $values['subjectRegister'], $values['subjectSchema']]
		);

		return new ObjectRef(register: $register, schema: $schema, id: $uuid);
	}//end subjectOf()

	/**
	 * A release value given by name, else the string passed positionally in its slot, else ''.
	 *
	 * @param mixed       $slot  The positional argument in this value's slot.
	 * @param string|null $value The value given by name.
	 *
	 * @return string
	 */
	private static function namedOrPositional(mixed $slot, ?string $value): string {
		if ($value !== null) {
			return $value;
		}

		if (is_string($slot) === true) {
			return $slot;
		}

		return '';
	}//end namedOrPositional()

	/**
	 * Main's AgentRunInstruction from its slot, else one built from the release's values.
	 *
	 * @param mixed               $slot   The second constructor argument.
	 * @param array<string,mixed> $values The release's values (RELEASED_ARGUMENTS's keys).
	 *
	 * @return AgentRunInstruction
	 */
	private static function instructionOf(mixed $slot, array $values): AgentRunInstruction {
		if ($slot instanceof AgentRunInstruction) {
			return $slot;
		}

		return new AgentRunInstruction(
			agent: (string) $values['agent'],
			skill: $values['skill'],
			prompt: (string) $values['prompt'],
			resultField: (string) $values['resultField']
		);
	}//end instructionOf()

	/**
	 * Main's AgentRunDispatch from its slot, else one built from the release's values.
	 *
	 * @param mixed               $slot   The third constructor argument.
	 * @param array<string,mixed> $values The release's values (RELEASED_ARGUMENTS's keys).
	 *
	 * @return AgentRunDispatch
	 */
	private static function dispatchOf(mixed $slot, array $values): AgentRunDispatch {
		if ($slot instanceof AgentRunDispatch) {
			return $slot;
		}

		return new AgentRunDispatch(
			requiresApproval: $values['requiresApproval'],
			mode: (string) $values['mode'],
			flowName: (string) $values['flowName']
		);
	}//end dispatchOf()

	/**
	 * Get the triggering object's UUID.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getSubjectUuid(): string {
		return $this->subject->id;
	}//end getSubjectUuid()

	/**
	 * Get the triggering object's register slug/id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getSubjectRegister(): string {
		return (string)$this->subject->register;
	}//end getSubjectRegister()

	/**
	 * Get the triggering object's schema slug/id.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getSubjectSchema(): string {
		return (string)$this->subject->schema;
	}//end getSubjectSchema()

	/**
	 * Get the configured agent reference (UUID).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getAgent(): string {
		return $this->instruction->agent;
	}//end getAgent()

	/**
	 * Get the optional configured skill reference (slug).
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getSkill(): ?string {
		return $this->instruction->skill;
	}//end getSkill()

	/**
	 * Get the fully-rendered prompt.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getPrompt(): string {
		return $this->instruction->prompt;
	}//end getPrompt()

	/**
	 * Get the object field the run's output is written to.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getResultField(): string {
		return $this->instruction->resultField;
	}//end getResultField()

	/**
	 * Whether the run must pass a human-approval gate before executing.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function isRequiresApproval(): bool {
		return $this->dispatch->requiresApproval;
	}//end isRequiresApproval()

	/**
	 * Get the dispatch mode (`"async"` only in v1).
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getMode(): string {
		return $this->dispatch->mode;
	}//end getMode()

	/**
	 * Get the owning flow's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getFlowName(): string {
		return $this->dispatch->flowName;
	}//end getFlowName()

	/**
	 * Get the generated correlation id for this dispatch.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getCorrelationId(): string {
		return $this->correlationId;
	}//end getCorrelationId()

	/**
	 * Flatten the event into a plain, JSON-serialisable payload.
	 *
	 * Consumers that hand this off to a background job (the async contract — a
	 * job argument must be a scalar-only array) use this instead of passing the
	 * event object across the job boundary.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-10-05-flow-agent-action/tasks.md#task-1-1
	 */
	public function getPayload(): array {
		return [
			'subjectUuid' => $this->subject->id,
			'subjectRegister' => (string)$this->subject->register,
			'subjectSchema' => (string)$this->subject->schema,
			'agent' => $this->instruction->agent,
			'skill' => $this->instruction->skill,
			'prompt' => $this->instruction->prompt,
			'resultField' => $this->instruction->resultField,
			'requiresApproval' => $this->dispatch->requiresApproval,
			'mode' => $this->dispatch->mode,
			'flowName' => $this->dispatch->flowName,
			'correlationId' => $this->correlationId,
		];
	}//end getPayload()
}//end class
