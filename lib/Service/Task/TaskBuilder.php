<?php

/**
 * Builds a validated, unsaved task from boundary data.
 *
 * Extracted from TaskService so the service stays about LIFECYCLE and the
 * builder about INTAKE: every published vocabulary is applied here, once —
 * a legacy status through {@see TaskState} (unmapped refused by name),
 * priority through {@see TaskPriority} (off-scale refused by name),
 * `expires_at` earlier than `due_at` refused naming both, the checklist
 * required to be a typed array (a string containing JSON is the procest
 * shape this entity removes), and the template FROZEN: id, version and
 * snapshot land together at creation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Db\TaskRelation;
use OCA\OpenRegister\Exception\TaskValidationException;
use OCA\OpenRegister\Kernel\Contracts\MandateEvidenceInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Intake: boundary data in, a validated unsaved Task out.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) TaskState and TaskPriority are
 * stateless published vocabularies; static access to them IS the design.
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength) fromData() is one setter
 * per column of the resolved 23-shape union; splitting it by column group
 * would spread one validation boundary over several methods.
 * @SuppressWarnings(PHPMD.NPathComplexity) Same cause: each nullable field
 * is one independent branch.
 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Same cause.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
 */
class TaskBuilder {

	/**
	 * Parses the date fields of the boundary data.
	 *
	 * @var TaskDateField
	 */
	private readonly TaskDateField $dates;

	/**
	 * Validates the checklist of the boundary data.
	 *
	 * @var TaskChecklistShape
	 */
	private readonly TaskChecklistShape $checklists;

	/**
	 * Constructor.
	 *
	 * @param MandateEvidenceInterface|null $catalogue The grantable verbs a
	 *                                            `requiredMandate` must name.
	 *                                            Absent, a task that names a
	 *                                            mandate is refused: a verb
	 *                                            nobody can check is not one
	 *                                            to store.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-task-may-name-the-mandate-its-performer-needs
	 */
	public function __construct(
		private readonly ?MandateEvidenceInterface $catalogue = null,
	) {
		$this->dates      = new TaskDateField();
		$this->checklists = new TaskChecklistShape();
	}//end __construct()

	/**
	 * Build and validate a new task from boundary data. Unsaved.
	 *
	 * @param array<string, mixed> $data The incoming fields.
	 * @param string|null $actor The creating identity.
	 *
	 * @return Task The validated, unsaved task.
	 *
	 * @throws TaskValidationException On any refused value.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	public function fromData(array $data, ?string $actor): Task {
		$task = new Task();
		$this->applyLifecycle(task: $task, data: $data);

		// Priority: one scale, off-scale refused.
		$task->setPriority(TaskPriority::normalise(value: ($data['priority'] ?? 'normal')));
		$task->setPerformerType($this->validPerformerType(data: $data));
		$this->applyDeadlines(task: $task, data: $data);
		$this->applyBehaviours(task: $task, data: $data);
		$task->setStartAt($this->dates->parse(value: ($data['startAt'] ?? null), field: 'startAt'));
		$task->setSuspendedUntil($this->dates->parse(value: ($data['suspendedUntil'] ?? null), field: 'suspendedUntil'));

		// Checklist: typed array, never a string containing JSON.
		$task->setChecklist($this->checklists->validate(value: ($data['checklist'] ?? null)));

		// Plain carried fields.
		$task->setUuid((string)($data['uuid'] ?? Uuid::v4()->toRfc4122()));
		$this->carryFields(task: $task, data: $data);
		$task->setRequiredMandate($this->validRequiredMandate(value: ($data['requiredMandate'] ?? null)));
		$task->setCreatedBy($actor);

		return $task;
	}//end fromData()

	/**
	 * Completion carried over from elsewhere: the moment and identity a CLOSED
	 * task was completed with.
	 *
	 * Only the trusted import path calls this (a migration keeps the date a
	 * legacy task was completed on); the HTTP create path never does, so a
	 * caller cannot assert a completion. A completion on a task that is not
	 * closed is refused by name rather than silently dropped.
	 *
	 * @param Task                 $task The built task.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException On an unparsable date, or a completion on an open task.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
	 */
	public function applyCompletion(Task $task, array $data): void {
		$completedAt = $this->dates->parse(value: ($data['completedAt'] ?? null), field: 'completedAt');
		$completedBy = $this->stringOrNull(value: ($data['completedBy'] ?? null));
		if ($completedAt === null && $completedBy === null) {
			return;
		}

		if ($task->getIsTerminal() !== true) {
			throw new TaskValidationException(
				message: sprintf("Field 'completedAt' or 'completedBy' needs a closed task; state '%s' is open.", (string)$task->getState())
			);
		}

		$task->setCompletedAt($completedAt);
		$task->setCompletedBy($completedBy);
	}//end applyCompletion()

	/**
	 * Lifecycle: any vocabulary in, one vocabulary stored.
	 *
	 * State and is_terminal land together — the same invariant
	 * TaskService::applyState() keeps for every later move — and the
	 * collapsed distinction lands on outcome unless the caller supplied an
	 * explicit one.
	 *
	 * @param Task $task The task being built.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException On an unmapped state.
	 */
	private function applyLifecycle(Task $task, array $data): void {
		$normalised = TaskState::normalise(value: (string)($data['state'] ?? Task::STATE_AVAILABLE));
		$task->setState($normalised['state']);
		$task->setIsTerminal(TaskState::isTerminal(state: $normalised['state']));
		$task->setLastAction('create');
		$outcome = $normalised['outcome'];
		if ((string)($data['outcome'] ?? '') !== '') {
			$outcome = (string)$data['outcome'];
		}

		$task->setOutcome($outcome);
	}//end applyLifecycle()

	/**
	 * Performer type: validated against the extensible vocabulary.
	 *
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return string The performer type.
	 *
	 * @throws TaskValidationException Outside the vocabulary.
	 */
	private function validPerformerType(array $data): string {
		$performerType = (string)($data['performerType'] ?? Task::PERFORMER_USER);
		if (in_array($performerType, Task::PERFORMER_TYPES, true) === false) {
			throw new TaskValidationException(
				message: sprintf("Performer type '%s' is not in the known vocabulary (%s).", $performerType, implode('|', Task::PERFORMER_TYPES))
			);
		}

		return $performerType;
	}//end validPerformerType()

	/**
	 * Deadlines: due_at advises, expires_at enforces, and an expiry before
	 * the due date is a configuration error, not a schedule.
	 *
	 * @param Task $task The task being built.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException On an unparsable date or an expiry before the due date.
	 */
	private function applyDeadlines(Task $task, array $data): void {
		$dueAt = $this->dates->parse(value: ($data['dueAt'] ?? null), field: 'dueAt');
		$expiresAt = $this->dates->parse(value: ($data['expiresAt'] ?? null), field: 'expiresAt');
		if ($dueAt !== null && $expiresAt !== null && $expiresAt < $dueAt) {
			throw new TaskValidationException(
				message: sprintf(
					"expiresAt '%s' lies before dueAt '%s': a task that dies before it is due is a configuration error.",
					$expiresAt->format('c'),
					$dueAt->format('c')
				)
			);
		}

		$task->setDueAt($dueAt);
		$task->setExpiresAt($expiresAt);
	}//end applyDeadlines()

	/**
	 * Declared behaviours: one reserved vocabulary, refused by name outside
	 * it, and a timeout behaviour with no deadline is a configuration error,
	 * not a schedule (task-expiry-and-outcomes D-6).
	 *
	 * @param Task $task The task being built, its deadlines already set.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 *
	 * @throws TaskValidationException On an unknown behaviour or a timeout without deadline.
	 */
	private function applyBehaviours(Task $task, array $data): void {
		$onTimeout = $this->validBehaviour(value: ($data['onTimeout'] ?? null), field: 'onTimeout');
		if ($onTimeout !== null && $task->getExpiresAt() === null) {
			throw new TaskValidationException(
				message: sprintf("onTimeout '%s' without an expiresAt is a configuration error: there is no deadline to time out on.", $onTimeout)
			);
		}

		$task->setOnTimeout($onTimeout);
		$task->setOnReject($this->validBehaviour(value: ($data['onReject'] ?? null), field: 'onReject'));
	}//end applyBehaviours()

	/**
	 * The mandate verb a delegate or stand-in must hold, refused unless the
	 * permission catalogue names it.
	 *
	 * Refused at creation so a typo cannot make every later delegation of the
	 * task fail; refused too when the catalogue cannot be asked, because an
	 * unchecked verb is exactly that typo waiting to happen.
	 *
	 * @param mixed $value The incoming `requiredMandate`.
	 *
	 * @return string|null The verb, or null when none was given.
	 *
	 * @throws TaskValidationException When the verb is not grantable here.
	 *
	 * @spec openspec/changes/archive/2026-12-05-tasks-delegation-and-substitution/specs/flow-tasks/spec.md#requirement-a-task-may-name-the-mandate-its-performer-needs
	 */
	private function validRequiredMandate(mixed $value): ?string {
		$verb = $this->stringOrNull(value: $value);
		if ($verb === null) {
			return null;
		}

		if ($this->catalogue === null || $this->catalogue->isGrantable(verb: $verb) === false) {
			throw new TaskValidationException(
				message: sprintf("Unknown mandate '%s': requiredMandate must name a permission from the permission catalogue.", $verb)
			);
		}

		return $verb;
	}//end validRequiredMandate()

	/**
	 * Copy the plain carried fields, each through its own normaliser.
	 *
	 * The fields are listed in task-builder-fields.json beside this class, per
	 * type: payload key => setter. Text is trimmed with blank as null, an
	 * integer is null when empty, and a non-array is null (the `array` type). The text fields
	 * include the template FREEZE (id lands with version and snapshot, and
	 * later evaluation reads only the snapshot) and sequence membership (the
	 * ordinal is written at provisioning and never re-derived from
	 * timestamps, flow-approval-consolidation).
	 *
	 * @param Task $task The task being built.
	 * @param array<string, mixed> $data The incoming fields.
	 *
	 * @return void
	 */
	private function carryFields(Task $task, array $data): void {
		foreach (self::carriedFields() as $type => $fields) {
			foreach ($fields as $key => $setter) {
				$task->$setter($this->normalised(type: $type, value: ($data[$key] ?? null)));
			}
		}
	}//end carryFields()

	/**
	 * A carried value through the normaliser of its type.
	 *
	 * @param string $type  The carried type: string, int or array.
	 * @param mixed  $value The incoming value.
	 *
	 * @return array<int|string, mixed>|int|string|null The normalised value.
	 */
	private function normalised(string $type, mixed $value): array|int|string|null {
		if ($type === 'string') {
			return $this->stringOrNull(value: $value);
		}

		if ($type === 'int') {
			return $this->intOrNull(value: $value);
		}

		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end normalised()

	/**
	 * The carried fields from task-builder-fields.json, read once per process.
	 *
	 * @return array<string, array<string, string>> Type (string, int, array) => payload key => setter.
	 */
	private static function carriedFields(): array {
		static $fields = null;
		if ($fields === null) {
			$fields = json_decode((string) file_get_contents(__DIR__ . '/task-builder-fields.json'), true, 3, JSON_THROW_ON_ERROR);
		}

		return $fields;
	}//end carriedFields()

	/**
	 * The typed relations named at creation, as unsaved rows.
	 *
	 * @param Task $task The persisted task.
	 * @param array<string, mixed> $data The creation payload; `relations` is
	 *                                   a list of {role, objectUuid,
	 *                                   registerId?, schemaId?}.
	 *
	 * @return array<int, TaskRelation> The relation rows to insert.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-generic-anchor-plus-typed-relations
	 */
	public function relationsFor(Task $task, array $data): array {
		$relations = ($data['relations'] ?? null);
		if (is_array($relations) === false) {
			return [];
		}

		$rows = [];
		foreach ($relations as $relation) {
			if (is_array($relation) === true) {
				$rows[] = $this->relationRow(task: $task, relation: $relation);
			}
		}

		return $rows;
	}//end relationsFor()

	/**
	 * One relation row, refused without a role or an object.
	 *
	 * @param Task $task The inserted task.
	 * @param array<string, mixed> $relation The declared relation.
	 *
	 * @return TaskRelation The unsaved row.
	 *
	 * @throws TaskValidationException Without a role or an objectUuid.
	 */
	private function relationRow(Task $task, array $relation): TaskRelation {
		$role = trim((string)($relation['role'] ?? ''));
		$objectUuid = trim((string)($relation['objectUuid'] ?? ''));
		if ($role === '' || $objectUuid === '') {
			throw new TaskValidationException(message: 'A task relation requires both a role and an objectUuid.');
		}

		$row = new TaskRelation();
		$row->setTaskId((int)$task->getId());
		$row->setRole($role);
		$row->setObjectUuid($objectUuid);
		$row->setRegisterId($this->intOrNull(value: ($relation['registerId'] ?? null)));
		$row->setSchemaId($this->intOrNull(value: ($relation['schemaId'] ?? null)));

		return $row;
	}//end relationRow()

	/**
	 * A declared behaviour: one value of the reserved outcome vocabulary.
	 *
	 * @param mixed $value The incoming value.
	 * @param string $field The field name, for the refusal message.
	 *
	 * @return string|null The validated behaviour, or null for absent.
	 *
	 * @throws TaskValidationException When present but outside the vocabulary.
	 *
	 * @spec openspec/specs/task-expiry-and-outcomes/spec.md#requirement-a-task-declares-its-timeout-and-reject-behaviour-in-one-vocabulary
	 */
	private function validBehaviour(mixed $value, string $field): ?string {
		$behaviour = $this->stringOrNull(value: $value);
		if ($behaviour === null) {
			return null;
		}

		if (in_array($behaviour, Task::OUTCOME_BEHAVIOURS, true) === false) {
			throw self::behaviourRefusal(behaviour: $behaviour, field: $field);
		}

		return $behaviour;
	}//end validBehaviour()

	/**
	 * The refusal for a behaviour outside the outcome vocabulary.
	 *
	 * @param string $behaviour The submitted behaviour.
	 * @param string $field     The field name, for the message.
	 *
	 * @return TaskValidationException The refusal, listing the vocabulary.
	 */
	private static function behaviourRefusal(string $behaviour, string $field): TaskValidationException {
		return new TaskValidationException(
			message: sprintf(
				"Field '%s' value '%s' is not in the behaviour vocabulary (%s).",
				$field,
				$behaviour,
				implode('|', Task::OUTCOME_BEHAVIOURS)
			)
		);
	}//end behaviourRefusal()

	/**
	 * A trimmed string, or null for absent/empty.
	 *
	 * @param mixed $value The incoming value.
	 *
	 * @return string|null The string, or null.
	 */
	private function stringOrNull(mixed $value): ?string {
		if ($value === null) {
			return null;
		}

		$string = trim((string)$value);
		if ($string === '') {
			return null;
		}

		return $string;
	}//end stringOrNull()

	/**
	 * An integer, or null for absent.
	 *
	 * @param mixed $value The incoming value.
	 *
	 * @return int|null The integer, or null.
	 */
	private function intOrNull(mixed $value): ?int {
		if ($value === null || $value === '') {
			return null;
		}

		return (int)$value;
	}//end intOrNull()
}//end class
