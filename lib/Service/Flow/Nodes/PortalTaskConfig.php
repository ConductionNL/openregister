<?php

/**
 * The portal-task node's configuration intake: validation and templating.
 *
 * Split from {@see PortalTaskNode} the way {@see UserTaskConfig} is split
 * from its node: the node reads as its lifecycle (match, create, deliver,
 * suspend, continue, re-ask) and this class as its boundary. It refuses only
 * what would otherwise bury a mistake in a suspended run (no title, a blank
 * party role, an upload limit that is not a number, a budget spelled wrong)
 * and templates the rest. The mandatory re-ask reason is deliberately NOT
 * validated here: whether a firing is a re-entry is run-time knowledge.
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
 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-portal-task-step-creates-one-external-task-and-suspends-the-run
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use DateTime;
use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Flow\FlowAdvanceBudget;
use OCA\OpenRegister\Service\Flow\FlowTaskNodeBridgeInterface;
use OCA\OpenRegister\Service\Flow\FlowValueTemplate;
use OCA\OpenRegister\Service\Portal\PortalPartyResolver;
use OCP\IL10N;
use UnexpectedValueException;

/**
 * Reads, validates and templates a portal-task step's configuration.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) FlowValueTemplate and FlowAdvanceBudget
 * are stateless helpers over values; a factory to call them would add a
 * dependency to say the same thing.
 */
final class PortalTaskConfig {
	use TaskConfigReadingsTrait;


	/**
	 * The item key the outcome lands under when the flow does not choose.
	 * Distinct from `task` and `signal` so a flow holding all three waiters
	 * never has them writing over each other by default.
	 *
	 * @var string
	 */
	private const DEFAULT_OUTCOME_KEY = 'portalTask';

	/**
	 * The item field the re-ask reason is read from when the flow does not choose.
	 *
	 * @var string
	 */
	private const DEFAULT_REASON_FIELD = 'reason';

	/**
	 * Slot key: the cycle number of the task currently held.
	 *
	 * @var string
	 */
	public const SLOT_CYCLE = 'cycle';

	/**
	 * Slot key: the uuid of the task the previous cycle held.
	 *
	 * @var string
	 */
	public const SLOT_PREVIOUS_TASK_UUID = 'previousTaskUuid';

	/**
	 * Slot key: when the node last CONTINUED past its terminal task. Set once
	 * per cycle; its presence is what tells a re-entry from a first pass.
	 *
	 * @var string
	 */
	public const SLOT_PASSED_AT = 'passedAt';

	/**
	 * The config readings this step shares with the other task step.
	 *
	 * @var TaskConfigCommon
	 */
	private readonly TaskConfigCommon $common;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations, for refusal messages an author reads.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
		$this->common = new TaskConfigCommon(defaultOutcomeKey: self::DEFAULT_OUTCOME_KEY);
	}//end __construct()

	/**
	 * Refuse a step that asks nothing, names a blank party role, or carries
	 * an unreadable limit or budget.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When the config is refused.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-the-matched-party-comes-from-the-case-and-is-frozen-at-creation
	 */
	public function validate(array $config): void {
		if (trim((string)($config['title'] ?? '')) === '') {
			throw new UnexpectedValueException(
				$this->l10n->t('Say what is being asked, or nobody can do it.')
			);
		}

		if (array_key_exists('partyRole', $config) === true && trim((string)$config['partyRole']) === '') {
			throw new UnexpectedValueException(
				$this->l10n->t('Name the party role on the case (for example "initiator"), or leave it out to use the default.')
			);
		}

		$this->refuseNonNumericLimits(config: $config);

		// Throws its own message, which names the value and states the spelling.
		FlowAdvanceBudget::fromConfig(config: $config);

	}//end validate()

	/**
	 * Refuse a limit that is not a number, and a file count below one.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When a limit is unreadable.
	 */
	private function refuseNonNumericLimits(array $config): void {
		foreach (['uploadMaxFiles', 'uploadMaxSizeMb', 'heartbeatMinutes'] as $numeric) {
			if (self::isSetButNotNumeric(value: ($config[$numeric] ?? null)) === true) {
				throw new UnexpectedValueException(
					$this->l10n->t('%1$s must be a number.', [$numeric])
				);
			}
		}

		$this->refuseTooFewFiles(config: $config);
	}//end refuseNonNumericLimits()

	/**
	 * Whether a limit is given (not null, not empty) but is not a number.
	 *
	 * @param mixed $value The configured limit.
	 *
	 * @return bool
	 */
	private static function isSetButNotNumeric(mixed $value): bool {
		return ($value !== null && $value !== '' && is_numeric($value) === false);
	}//end isSetButNotNumeric()

	/**
	 * Refuse a numeric file count below one.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return void
	 *
	 * @throws UnexpectedValueException When fewer than one file is allowed.
	 */
	private function refuseTooFewFiles(array $config): void {
		if (isset($config['uploadMaxFiles']) === true && is_numeric($config['uploadMaxFiles']) === true && (int)$config['uploadMaxFiles'] < 1) {
			throw new UnexpectedValueException(
				$this->l10n->t('uploadMaxFiles must be at least 1; turn "Upload required" off to allow a completion without a file.')
			);
		}
	}//end refuseTooFewFiles()

	/**
	 * The party role the node matches on the case.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return string The role; `initiator` by default.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-the-matched-party-comes-from-the-case-and-is-frozen-at-creation
	 */
	public function partyRole(array $config): string {
		$role = trim((string)($config['partyRole'] ?? ''));
		if ($role === '') {
			return PortalPartyResolver::DEFAULT_ROLE;
		}

		return $role;
	}//end partyRole()

	/**
	 * The upload constraints, normalised for the task's metadata and the
	 * completion validator.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return array{required: bool, maxFiles: int, acceptedTypes: array<int, string>, maxSizeBytes: int|null} The constraints.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-an-upload-completion-lands-as-a-file-attachment-on-the-case-object
	 */
	public function uploadConstraints(array $config): array {
		$maxFiles = 1;
		if (is_numeric($config['uploadMaxFiles'] ?? null) === true) {
			$maxFiles = max(1, (int)$config['uploadMaxFiles']);
		}

		return [
			'required' => $this->truthy(value: ($config['uploadRequired'] ?? false)),
			'maxFiles' => $maxFiles,
			'acceptedTypes' => $this->common->listOf(value: ($config['uploadAcceptedTypes'] ?? null)),
			'maxSizeBytes' => self::maxBytesOf(config: $config),
		];
	}//end uploadConstraints()

	/**
	 * The largest upload in bytes, from the configured size in megabytes; null when none is set.
	 *
	 * @param array<string, mixed> $config The node config.
	 *
	 * @return integer|null The bound in bytes.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-an-upload-completion-lands-as-a-file-attachment-on-the-case-object
	 */
	private static function maxBytesOf(array $config): ?int {
		if (is_numeric($config['uploadMaxSizeMb'] ?? null) === false || (float)$config['uploadMaxSizeMb'] <= 0) {
			return null;
		}

		return (int)round((float)$config['uploadMaxSizeMb'] * 1024.0 * 1024.0);
	}//end maxBytesOf()

	/**
	 * The task fields for one ask, templated against the representative item.
	 *
	 * Everything here is passed THROUGH to the task builder. The party
	 * reference is the resolved, frozen match; the state is `active` because
	 * an external task is always assigned at creation (never pooled); the
	 * cycle, previous task and reason ride under `metadata` so "asked three
	 * times" is a read, not a reconstruction.
	 *
	 * @param PortalTaskRound $round The ask: items, configuration, node, cycle,
	 *                               matched party and, on a re-ask, the previous
	 *                               task and the reason.
	 * @param string $nodeType The node's catalogue id.
	 *
	 * @return array<string, mixed> The creation payload.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-portal-task-step-creates-one-external-task-and-suspends-the-run
	 */
	public function taskData(PortalTaskRound $round, string $nodeType): array {
		$json = $this->common->representativeJson(items: $round->items);

		return array_merge(
			$this->heading(round: $round, json: $json),
			['state' => Task::STATE_ACTIVE, 'performerType' => Task::PERFORMER_EXTERNAL, 'priority' => 'normal'],
			['assignee' => $round->partyReference()],
			$this->deadlines(config: $round->config, json: $json),
			['metadata' => $this->metadata(round: $round, nodeType: $nodeType)],
			$this->common->subjectAnchor(json: $json)
		);
	}//end taskData()

	/**
	 * The task's title and description, rendered from the configuration.
	 *
	 * @param PortalTaskRound      $round The ask.
	 * @param array<string, mixed> $json  The representative record, for rendering.
	 *
	 * @return array<string, mixed> The `title` and `description` fields.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-portal-task-step-creates-one-external-task-and-suspends-the-run
	 */
	private function heading(PortalTaskRound $round, array $json): array {
		return [
			'title' => $this->renderedTitle(config: $round->config, items: $round->items),
			'description' => $this->common->renderedOrNull(value: ($round->config['description'] ?? null), json: $json),
		];
	}//end heading()

	/**
	 * The task's due and expiry times, rendered from the configuration, and what happens on a timeout or rejection.
	 *
	 * @param array<string, mixed> $config The node configuration.
	 * @param array<string, mixed> $json   The representative record, for rendering.
	 *
	 * @return array<string, mixed> The `dueAt`, `expiresAt`, `onTimeout` and `onReject` fields.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-portal-task-step-creates-one-external-task-and-suspends-the-run
	 */
	private function deadlines(array $config, array $json): array {
		return [
			'dueAt' => $this->common->renderedOrNull(value: ($config['dueAt'] ?? null), json: $json),
			'expiresAt' => $this->common->renderedOrNull(value: ($config['expiresAt'] ?? null), json: $json),
			'onTimeout' => $this->behaviourOrNull(value: ($config['onTimeout'] ?? '')),
			'onReject' => $this->behaviourOrNull(value: ($config['onReject'] ?? '')),
		];
	}//end deadlines()

	/**
	 * The task's metadata: which node asked, for which outcome and party, in which cycle and why.
	 *
	 * @param PortalTaskRound $round    The ask.
	 * @param string          $nodeType The node's catalogue id.
	 *
	 * @return array<string, mixed> The metadata block.
	 */
	private function metadata(PortalTaskRound $round, string $nodeType): array {
		$config = $round->config;
		return [
			'flowNodeType' => $nodeType,
			'flowNode' => $round->nodeId(),
			'outcomeKey' => $this->outcomeKey(config: $config),
			'partyRole' => $this->partyRole(config: $config),
			'partyReference' => $round->partyReference(),
			'cycle' => $round->cycle(),
			'previousTaskUuid' => $round->previousTaskUuid(),
			'reaskReason' => $round->reason(),
			'upload' => $this->uploadConstraints(config: $config),
		];
	}//end metadata()

	/**
	 * What the node remembers in its resume slot once a task exists.
	 *
	 * The assignee stored is the PARTY reference: `FlowRunAssignee` reads it
	 * at the resume door, and no Nextcloud identity can equal a party
	 * reference, so a resume POSTed at the run is refused for everyone, which
	 * is the contract (the resume endpoint cannot answer for a resident).
	 *
	 * @param PortalTaskRound $round The ask the task was created for.
	 * @param string $taskUuid The created task.
	 *
	 * @return array<string, mixed> The slot values.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-re-ask-creates-a-new-task-carrying-a-mandatory-reason
	 */
	public function slotValues(PortalTaskRound $round, string $taskUuid): array {
		return [
			FlowTaskNodeBridgeInterface::SLOT_TASK_UUID => $taskUuid,
			FlowTaskNodeBridgeInterface::SLOT_ASKED_AT => (new DateTime())->format('c'),
			FlowTaskNodeBridgeInterface::SLOT_ADVANCE => FlowAdvanceBudget::fromConfig(config: $round->config)->toStored(),
			'assignee' => $round->partyReference(),
			'title' => $this->renderedTitle(config: $round->config, items: $round->items),
			self::SLOT_CYCLE => $round->cycle(),
			self::SLOT_PREVIOUS_TASK_UUID => $round->previousTaskUuid(),
			self::SLOT_PASSED_AT => null,
		];
	}//end slotValues()

	/**
	 * The re-ask reason the items carry, read from the configured field.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 * @param array $items The input items.
	 *
	 * @return string The reason, trimmed; '' when the field is absent or empty.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-re-ask-creates-a-new-task-carrying-a-mandatory-reason
	 */
	public function reasonFrom(array $config, array $items): string {
		$rendered = FlowValueTemplate::render(
			value: '{{ ' . $this->reasonField(config: $config) . ' }}',
			json: $this->common->representativeJson(items: $items)
		);
		if (is_scalar($rendered) === false) {
			return '';
		}

		return trim((string)$rendered);
	}//end reasonFrom()

	/**
	 * The item field the re-ask reason is read from.
	 *
	 * @param array<string, mixed> $config The step configuration.
	 *
	 * @return string The dotted field path; `reason` by default.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-re-ask-creates-a-new-task-carrying-a-mandatory-reason
	 */
	public function reasonField(array $config): string {
		$field = trim((string)($config['reasonField'] ?? ''));
		if ($field === '') {
			return self::DEFAULT_REASON_FIELD;
		}

		return $field;
	}//end reasonField()

	/**
	 * The uuid of the subject case object the representative item is about.
	 *
	 * @param array $items The input items.
	 *
	 * @return string The object uuid, or '' when the item names none.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-the-matched-party-comes-from-the-case-and-is-frozen-at-creation
	 */
	public function subjectObjectUuid(array $items): string {
		return (string)($this->common->subjectAnchor(json: $this->common->representativeJson(items: $items))['objectUuid'] ?? '');
	}//end subjectObjectUuid()

	/**
	 * A boolean read the way a form or a JSON body may spell it.
	 *
	 * @param mixed $value The configured value.
	 *
	 * @return bool The boolean.
	 */
	private function truthy(mixed $value): bool {
		if (is_bool($value) === true) {
			return $value;
		}

		return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
	}//end truthy()

	/**
	 * A declared behaviour value, trimmed, or null for absent. Vocabulary
	 * validation is TaskBuilder's boundary, not this node's.
	 *
	 * @param mixed $value The configured value.
	 *
	 * @return string|null The behaviour, or null.
	 */
	private function behaviourOrNull(mixed $value): ?string {
		$behaviour = trim((string)$value);
		if ($behaviour === '') {
			return null;
		}

		return $behaviour;
	}//end behaviourOrNull()

}//end class
