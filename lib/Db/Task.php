<?php

/**
 * The fleet-generic task: a durable record of work owed by a performer.
 *
 * ONE task instead of the 23 conflicting shapes the 2026-08-22 inventory
 * found. A task may carry `run_uuid`/`node_id` as PROVENANCE — a pointer to
 * the flow suspension that raised it — but a standalone task with neither is
 * first-class by design (design D-3): nothing derived from a run may be
 * load-bearing for a task without one.
 *
 * Deliberate absences: no `overdue` field of any kind (derived on read,
 * always), and no app-named field (extra subjects live in the typed relation
 * table).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use JsonSerializable;
use OCA\OpenRegister\Db\Task\TaskFieldTypes;
use OCA\OpenRegister\Db\Task\TaskProvenanceFields;
use OCA\OpenRegister\Db\Task\TaskRoutingFields;
use OCA\OpenRegister\Db\Task\TaskWorkFields;
use OCA\OpenRegister\Kernel\Contracts\TaskInterface;
use OCP\AppFramework\Db\Entity;

/**
 * Class Task
 *
 * @method string|null getUuid()
 * @method void setUuid(?string $uuid)
 * @method string|null getTaskKey()
 * @method void setTaskKey(?string $taskKey)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method string|null getDescription()
 * @method void setDescription(?string $description)
 * @method array|null getMetadata()
 * @method void setMetadata(?array $metadata)
 * @method string|null getKind()
 * @method void setKind(?string $kind)
 * @method string|null getRunUuid()
 * @method void setRunUuid(?string $runUuid)
 * @method string|null getNodeId()
 * @method void setNodeId(?string $nodeId)
 * @method integer|null getDefinitionVersion()
 * @method void setDefinitionVersion(?int $definitionVersion)
 * @method string|null getAppId()
 * @method void setAppId(?string $appId)
 * @method string|null getWorkflowStepId()
 * @method void setWorkflowStepId(?string $workflowStepId)
 * @method string|null getOrganisation()
 * @method void setOrganisation(?string $organisation)
 * @method string|null getState()
 * @method void setState(?string $state)
 * @method bool|null getIsTerminal()
 * @method void setIsTerminal(?bool $isTerminal)
 * @method string|null getLastAction()
 * @method void setLastAction(?string $lastAction)
 * @method string|null getOutcome()
 * @method void setOutcome(?string $outcome)
 * @method string|null getBlockedReason()
 * @method void setBlockedReason(?string $blockedReason)
 * @method string|null getBlockedBy()
 * @method void setBlockedBy(?string $blockedBy)
 * @method string|null getPerformerType()
 * @method void setPerformerType(?string $performerType)
 * @method string|null getAssignee()
 * @method void setAssignee(?string $assignee)
 * @method array|null getCandidateUsers()
 * @method void setCandidateUsers(?array $candidateUsers)
 * @method array|null getCandidateGroups()
 * @method void setCandidateGroups(?array $candidateGroups)
 * @method string|null getCandidateRole()
 * @method void setCandidateRole(?string $candidateRole)
 * @method string|null getRoutingStrategy()
 * @method void setRoutingStrategy(?string $routingStrategy)
 * @method string|null getRoutingFallback()
 * @method void setRoutingFallback(?string $routingFallback)
 * @method string|null getOnBehalfOf()
 * @method void setOnBehalfOf(?string $onBehalfOf)
 * @method string|null getMandate()
 * @method void setMandate(?string $mandate)
 * @method string|null getRequiredMandate()
 * @method void setRequiredMandate(?string $requiredMandate)
 * @method array|null getMandateEvidence()
 * @method void setMandateEvidence(?array $mandateEvidence)
 * @method string|null getRequester()
 * @method void setRequester(?string $requester)
 * @method array|null getWatchers()
 * @method void setWatchers(?array $watchers)
 * @method DateTime|null getStartAt()
 * @method void setStartAt(?DateTime $startAt)
 * @method DateTime|null getDueAt()
 * @method void setDueAt(?DateTime $dueAt)
 * @method DateTime|null getExpiresAt()
 * @method void setExpiresAt(?DateTime $expiresAt)
 * @method string|null getOnTimeout()
 * @method void setOnTimeout(?string $onTimeout)
 * @method string|null getOnReject()
 * @method void setOnReject(?string $onReject)
 * @method integer|null getSlaValue()
 * @method void setSlaValue(?int $slaValue)
 * @method string|null getSlaUnit()
 * @method void setSlaUnit(?string $slaUnit)
 * @method integer|null getCompliancePeriodDays()
 * @method void setCompliancePeriodDays(?int $compliancePeriodDays)
 * @method DateTime|null getSuspendedUntil()
 * @method void setSuspendedUntil(?DateTime $suspendedUntil)
 * @method string|null getRecurrence()
 * @method void setRecurrence(?string $recurrence)
 * @method string|null getPriority()
 * @method void setPriority(?string $priority)
 * @method string|null getObjectUuid()
 * @method void setObjectUuid(?string $objectUuid)
 * @method integer|null getRegisterId()
 * @method void setRegisterId(?int $registerId)
 * @method integer|null getSchemaId()
 * @method void setSchemaId(?int $schemaId)
 * @method string|null getTemplateId()
 * @method void setTemplateId(?string $templateId)
 * @method integer|null getTemplateVersion()
 * @method void setTemplateVersion(?int $templateVersion)
 * @method array|null getTemplateSnapshot()
 * @method void setTemplateSnapshot(?array $templateSnapshot)
 * @method string|null getSequenceUuid()
 * @method void setSequenceUuid(?string $sequenceUuid)
 * @method integer|null getSequencePosition()
 * @method void setSequencePosition(?int $sequencePosition)
 * @method integer|null getLegacyStepId()
 * @method void setLegacyStepId(?int $legacyStepId)
 * @method array|null getChecklist()
 * @method void setChecklist(?array $checklist)
 * @method array|null getResponses()
 * @method void setResponses(?array $responses)
 * @method integer|null getPercentComplete()
 * @method void setPercentComplete(?int $percentComplete)
 * @method DateTime|null getCompletedAt()
 * @method void setCompletedAt(?DateTime $completedAt)
 * @method string|null getCompletedBy()
 * @method void setCompletedBy(?string $completedBy)
 * @method string|null getResultText()
 * @method void setResultText(?string $resultText)
 * @method string|null getComment()
 * @method void setComment(?string $comment)
 * @method array|null getEvidence()
 * @method void setEvidence(?array $evidence)
 * @method string|null getOverrideReason()
 * @method void setOverrideReason(?string $overrideReason)
 * @method integer|null getParentTaskId()
 * @method void setParentTaskId(?int $parentTaskId)
 * @method integer|null getEpicTaskId()
 * @method void setEpicTaskId(?int $epicTaskId)
 * @method DateTime|null getCreated()
 * @method void setCreated(?DateTime $created)
 * @method DateTime|null getUpdated()
 * @method void setUpdated(?DateTime $updated)
 * @method string|null getCreatedBy()
 * @method void setCreatedBy(?string $createdBy)
 *
 * @psalm-suppress PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 *
 * @SuppressWarnings(PHPMD.TooManyFields) One property per column of
 * `openregister_tasks`. The width is the resolved union of 23 fleet task
 * shapes (design.md — Data model); dropping fields here would push them back
 * into per-app columns, which is the defect this entity removes.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) The @method block, the typed
 * properties and the field-by-field constructor scale linearly with the
 * column count, same as {@see FlowRun}.
 * @SuppressWarnings(PHPMD.ExcessivePublicCount) Entity getters/setters are
 * the column surface, not an API design choice.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
 */
class Task extends Entity implements JsonSerializable, TaskInterface {
	use HydrateKnownFieldsTrait;
	use TaskProvenanceFields;
	use TaskRoutingFields;
	use TaskWorkFields;

	/**
	 * The six CMMN plan-item states (ADR-098 D4). Nothing else is persistable.
	 * The first, `STATE_AVAILABLE`, is declared on TaskInterface and inherited.
	 */
	public const STATE_ENABLED = 'enabled';

	public const STATE_ACTIVE = 'active';

	public const STATE_COMPLETED = 'completed';

	public const STATE_TERMINATED = 'terminated';

	public const STATE_DISABLED = 'disabled';

	/**
	 * Every persistable state.
	 *
	 * @var array<int, string>
	 */
	public const STATES = [
		self::STATE_AVAILABLE,
		self::STATE_ENABLED,
		self::STATE_ACTIVE,
		self::STATE_COMPLETED,
		self::STATE_TERMINATED,
		self::STATE_DISABLED,
	];

	/**
	 * States from which a task never moves again.
	 *
	 * @var array<int, string>
	 */
	public const TERMINAL_STATES = [
		self::STATE_COMPLETED,
		self::STATE_TERMINATED,
		self::STATE_DISABLED,
	];

	/**
	 * The reserved behaviour vocabulary `on_timeout` and `on_reject` accept —
	 * the same words `TaskService::applyTimerOutcome()` resolves, so one
	 * mapping serves the timer path, the sweep and the reject routing.
	 *
	 * @var array<int, string>
	 */
	public const OUTCOME_BEHAVIOURS = ['skip', 'error', 'dead_letter'];

	/**
	 * The one normalised priority scale.
	 *
	 * @var array<int, string>
	 */
	public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

	/**
	 * The routing strategies a candidate pool supports.
	 *
	 * @var array<int, string>
	 */
	public const ROUTING_STRATEGIES = [
		'single-role',
		'or-set',
		'hierarchical',
		'round-robin',
		'least-loaded',
	];

	/**
	 * Public identifier.
	 *
	 * @var string|null
	 */
	protected ?string $uuid = null;

	/**
	 * External reference key. Stored as `task_key` (KEY is a reserved word);
	 * serialised as `key` on the API.
	 *
	 * @var string|null
	 */
	protected ?string $taskKey = null;

	/**
	 * Human title. Nullable: four fleet shapes carry none, and a display
	 * title is then SYNTHESIZED on read, never persisted.
	 *
	 * @var string|null
	 */
	protected ?string $title = null;

	/**
	 * Longer description.
	 *
	 * @var string|null
	 */
	protected ?string $description = null;

	/**
	 * Carried, never interpreted: no lifecycle, authorization or inbox rule
	 * may read this (design — Risks).
	 *
	 * @var array|null
	 */
	protected ?array $metadata = null;

	/**
	 * Owning organisation.
	 *
	 * @var string|null
	 */
	protected ?string $organisation = null;

	/**
	 * Creation timestamp.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $created = null;

	/**
	 * Last-modified timestamp.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $updated = null;

	/**
	 * Who created the task.
	 *
	 * @var string|null
	 */
	protected ?string $createdBy = null;

	/**
	 * Constructor: declare field types so the mapper hydrates them correctly.
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	public function __construct() {
		foreach (TaskFieldTypes::types() as $fieldName => $type) {
			$this->addType(fieldName: $fieldName, type: $type);
		}
	}//end __construct()

	/**
	 * Whether this task will never move again.
	 *
	 * Reads the state set membership, NOT the materialised column: the
	 * column exists for indexed queries, and a test asserts the two agree
	 * across every transition.
	 *
	 * @return boolean True when the state is terminal.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-one-lifecycle-with-every-legacy-value-mapped-onto-it
	 */
	#[\Override]
	public function isInTerminalState(): bool {
		return in_array($this->state, self::TERMINAL_STATES, true);
	}//end isInTerminalState()

	/**
	 * Serialise for the API.
	 *
	 * Carries the STORED row only. The derived temporal projection (overdue,
	 * daysUntilDue, daysOverdue) is attached by the read surface via
	 * {@see \OCA\OpenRegister\Service\Task\TaskTemporalProjection} — it is
	 * deliberately not computed here, so no code path can mistake it for a
	 * stored field.
	 *
	 * @return array<string, mixed> The task as plain data.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-is-a-first-class-record-not-a-flow-artefact
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-task-may-wait-on-another-task-and-waits-out-of-sight
	 */
	#[\Override]
	public function jsonSerialize(): array {
		$typed = new TypedFieldsJson();
		$json = $typed->serialise(fieldTypes: $this->getFieldTypes(), values: get_object_vars($this));

		return $typed->renamed(json: $json, names: ['taskKey' => 'key']);
	}//end jsonSerialize()
}//end class
