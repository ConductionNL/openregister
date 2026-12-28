<?php

/**
 * The form a user-task step is edited through.
 *
 * Split out of UserTaskNode so the node keeps its run behaviour (create the
 * task, suspend, route on the answer) and this class keeps the field list the
 * editor draws. The node answers `configForm()` by delegating here.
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
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-node-describes-its-own-form-served-from-the-node-catalog
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Principal\PrincipalResolverRegistryInterface;
use OCP\IL10N;

/**
 * The user-task step's config fields, in the order the spec names them.
 *
 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-node-describes-its-own-form-served-from-the-node-catalog
 */
final class UserTaskConfigForm {
	use TaskNodeTrait;

	/**
	 * Constructor.
	 *
	 * @param IL10N                          $l10n       Translations for labels and help.
	 * @param PrincipalResolverRegistryInterface|null $principals The registry that says which performer
	 *                                                   types this instance understands, offered
	 *                                                   to the editor on every `principal` field.
	 *                                                   Null in a wiring without one: the field then
	 *                                                   declares no list, and the editor offers what
	 *                                                   it can search by itself.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-node-describes-its-own-form-served-from-the-node-catalog
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly ?PrincipalResolverRegistryInterface $principals=null,
	) {
	}//end __construct()

	/**
	 * The fields this step is edited through, in the order the spec names them:
	 * what the task is, who may perform it, how urgent and when, and how the
	 * flow continues, and what the performer fills in.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-user-task-node/spec.md#requirement-the-node-describes-its-own-form-served-from-the-node-catalog
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-field-that-cannot-be-rendered-is-refused-when-the-step-is-saved
	 */
	public function fields(): array {
		return array_merge($this->taskFields(), $this->runFields(), $this->allFormFields());
	}//end fields()

	/**
	 * What is asked, what it hangs on, and who may do it.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function taskFields(): array {
		return array_merge(
			$this->whatFields(),
			$this->attachFields(),
			$this->whoFields(),
			$this->legacyCandidateFields(),
			$this->roleFields(),
			$this->routingFields(),
			$this->mandateFields()
		);
	}//end taskFields()

	/**
	 * When the task is due, what its expiry does, and how the flow continues.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function runFields(): array {
		return array_merge($this->whenFields(), $this->timeoutFields(), $this->answerFields(), $this->continuationFields());
	}//end runFields()

	/**
	 * What the performer fills in besides the outcome.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function allFormFields(): array {
		return array_merge(
			$this->formFields(),
			$this->formSchemaFields(),
			$this->formContentFields(),
			$this->externalFormFields()
		);
	}//end allFormFields()

	/**
	 * What the task is.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function whatFields(): array {
		return [
			$this->requiredField(field: new NodeFormField(
				key: 'title', label: $this->l10n->t('What is being asked'), type: 'text', help: $this->l10n->t(
				'The task title, shown in the inbox. Fields of the item can be used, like {{ name }}.'
			))),
			$this->field(field: new NodeFormField(key: 'description', label: $this->l10n->t('Details'), type: 'textarea', help: $this->l10n->t(
				'What the performer needs to know to do it. Templates work here too.'
			))),
			$this->field(field: new NodeFormField(key: 'outcomes', label: $this->l10n->t('Possible outcomes'), type: 'text', help: $this->l10n->t(
				'The answers the flow will route on, comma separated, like "approved, rejected". Recorded on the task for the inbox to offer.'
			))),
		];
	}//end whatFields()

	/**
	 * Where the task is hung: the object it shows on.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function attachFields(): array {
		return [
			$this->field(field: new NodeFormField(key: 'attachTo', label: $this->l10n->t('Hang this task on'), type: 'text', help: $this->l10n->t(
				'The name an earlier step recorded its object under, such as "case". The task then shows on that object. '
				.'Leave it empty and the task stays with the item this step received. '
				.'A name no earlier step recorded fails the step rather than making a task attached to nothing.'
			))),
		];
	}//end attachFields()

	/**
	 * Who may perform it.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function whoFields(): array {
		return [
			// 🔑 `principal`, not `text`. The field always accepted a
			// person OR a group and could only ever say one of them, so
			// authors typed a committee's name into a box labelled for a
			// user and nothing recorded which they meant.
			$this->principalField(field: new NodeFormField(
				key: 'assignee', label: $this->l10n->t('Assign directly to'), type: 'principal', help: $this->l10n->t(
				'A person, a group, or an agent. The task is created active for them; leave empty to offer it to a pool instead.'
			))),
			$this->principalField(field: new NodeFormField(key: 'candidates', label: $this->l10n->t('Candidates'), type: 'principal', help: $this->l10n->t(
				'Anybody who may claim the task. People and groups may be mixed.'
			))),
			$this->field(field: new NodeFormField(key: 'prompt', label: $this->l10n->t('Prompt for an agent'), type: 'textarea', help: $this->l10n->t(
				'What an agent performer is asked, in place of a form. Ignored when a person is asked.'
			))),
		];
	}//end whoFields()

	/**
	 * One performer field, carrying the types this instance can resolve.
	 *
	 * 🔑 THE LIST IS DECLARED BY THE SERVER, NOT KNOWN BY THE EDITOR. A type an
	 * app contributes — a position, a function, a case role — exists only
	 * where that app is installed, so the editor must be told which ones to
	 * offer rather than carry a list of its own. The list is a hint for
	 * drawing the field; what is VALID is still decided by the registry when
	 * the step is saved.
	 *
	 * @param NodeFormField $field The field, declared with type `principal`.
	 *
	 * @return array<string, mixed> The field description, with `principalTypes`
	 *                              when a registry is wired.
	 *
	 * @spec openspec/changes/flow-typed-principals/specs/flow-user-task-node/spec.md
	 */
	private function principalField(NodeFormField $field): array {
		$described = $this->field(field: $field);
		if ($this->principals !== null) {
			$described['principalTypes'] = $this->principals->types();
		}

		return $described;
	}//end principalField()

	/**
	 * The candidate fields kept for flows written before Candidates existed.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function legacyCandidateFields(): array {
		return [
			$this->principalField(field: new NodeFormField(
				key: 'candidateUsers', label: $this->l10n->t('Candidate users'), type: 'principal', help: $this->l10n->t(
				'Kept for flows written before Candidates existed. Any of them may claim the task.'
			))),
			$this->principalField(field: new NodeFormField(
				key: 'candidateGroups', label: $this->l10n->t('Candidate groups'), type: 'principal', help: $this->l10n->t(
				'Kept for flows written before Candidates existed. Any member may claim the task.'
			))),
		];
	}//end legacyCandidateFields()

	/**
	 * The candidate role: a role that resolves to a group of performers.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function roleFields(): array {
		return [
			$this->principalField(field: new NodeFormField(
				key: 'candidateRole', label: $this->l10n->t('Candidate role'), type: 'principal', help: $this->l10n->t(
				'A role that resolves to a group of performers.'
			))),
		];
	}//end roleFields()

	/**
	 * How a performer is picked from the pool, and who gets it when nobody is.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function routingFields(): array {
		return [
			$this->field(field: new NodeFormField(
				key: 'routingStrategy', label: $this->l10n->t('How to pick a performer'), type: 'text', help: $this->l10n->t(
				'One of single-role, or-set, hierarchical, round-robin or least-loaded. Leave empty to let the pool claim.'
			))),
			$this->principalField(field: new NodeFormField(
				key: 'routingFallback', label: $this->l10n->t('Fallback performer'), type: 'principal', help: $this->l10n->t(
				'Who gets the task when the strategy finds nobody.'
			))),
		];
	}//end routingFields()

	/**
	 * The mandate a delegate or stand-in must hold on the subject.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function mandateFields(): array {
		return [
			$this->field(field: new NodeFormField(
				key: 'requiredMandate', label: $this->l10n->t('Required mandate'), type: 'text', help: $this->l10n->t(
				'A catalogue permission a delegate or stand-in must hold on the subject. Empty: read access.'
			))),
		];
	}//end mandateFields()

	/**
	 * How urgent it is, and when.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function whenFields(): array {
		return [
			$this->field(field: new NodeFormField(key: 'priority', label: $this->l10n->t('Priority'), type: 'text', help: $this->l10n->t(
				'low, normal, high or urgent. Defaults to normal.'
			))),
			$this->field(field: new NodeFormField(key: 'dueAt', label: $this->l10n->t('Due'), type: 'text', help: $this->l10n->t(
				'When the task should be done: a date, a field like {{ deadline }}, or a relative time like "+3 days". Advisory.'
			))),
			$this->field(field: new NodeFormField(key: 'expiresAt', label: $this->l10n->t('Expires'), type: 'text', help: $this->l10n->t(
				'When the task stops being doable. Same shapes as "Due". Must not lie before it.'
			))),
		];
	}//end whenFields()

	/**
	 * What a deadline or a rejection does, and how often the run re-checks.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function timeoutFields(): array {
		return $this->timeoutFieldsWith(onTimeoutHelp: $this->l10n->t(
			'What happens when the task expires: skip, error or dead_letter. Empty means the deadline enforces nothing.'
		));
	}//end timeoutFields()

	/**
	 * Where the answer is stored, and whether a rejection fails the step.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function answerFields(): array {
		return [
			$this->field(field: new NodeFormField(
				key: 'outcomeKey', label: $this->l10n->t('Field to store the answer in'), type: 'text', help: $this->l10n->t(
				'The outcome is written onto every item under this field, so later steps can route on it. Defaults to "task".'
			))),
			$this->field(field: new NodeFormField(
				key: 'failOnReject', label: $this->l10n->t('Treat a rejection as a failure'), type: 'boolean', help: $this->l10n->t(
				'Off by default: being told "no" is usually the flow working, not breaking. Route on the outcome instead.'
			))),
		];
	}//end answerFields()

	/**
	 * How the flow continues once answered or withdrawn.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function continuationFields(): array {
		return [
			$this->field(field: new NodeFormField(
				key: 'failOnWithdraw', label: $this->l10n->t('Treat a withdrawn task as a failure'), type: 'boolean', help: $this->l10n->t(
				'Off by default: a task that is cancelled without an answer continues the flow with "decided" false. On, the step fails instead.'
			))),
			$this->field(field: new NodeFormField(
				key: 'advance', label: $this->l10n->t('Continue after the answer'), type: 'text', help: $this->l10n->t(
				'How far the run continues inside the request that completes the task: 0 leaves it to the background worker (default), '
				. 'a number runs that many steps, "all" runs to the next pause or the end.'
			))),
		];
	}//end continuationFields()

	/**
	 * What the performer fills in.
	 *
	 * Flat keys, like the rest of the vocabulary, so the server-driven config
	 * form draws them without an editor change. The field list is a
	 * constrained pick from the subject schema's properties, never a
	 * free-typed name: a misspelled field is refused when the step is saved,
	 * so the performer never meets a refusal they cannot act on.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-task-forms/spec.md#requirement-a-field-that-cannot-be-rendered-is-refused-when-the-step-is-saved
	 */
	private function formFields(): array {
		return [
			$this->field(field: new NodeFormField(key: 'formKind', label: $this->l10n->t('Form'), type: 'text', help: $this->l10n->t(
				'What the performer fills in besides the outcome: leave empty for none, "fields" for fields of the subject object, '
				. '"external" for a Nextcloud Forms form bound to the subject. Fields are validated by the subject schema; '
				. 'an external form is recorded as evidence and writes nothing to the object.'
			))),
		];
	}//end formFields()

	/**
	 * The schema whose fields a field form asks for.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 * @spec openspec/changes/archive/2026-11-30-server-hands-out-versioned-paths/tasks.md
	 */
	private function formSchemaFields(): array {
		return [
			[
				'key' => 'formSchema',
				'label' => $this->l10n->t('Subject schema'),
				'type' => 'select',
				'optionsFrom' => '/apps/openregister/api/v1/schemas',
				'help' => $this->l10n->t('The schema the fields belong to. Required for a field form.'),
			],
		];
	}//end formSchemaFields()

	/**
	 * Which fields of the subject the performer supplies.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function formContentFields(): array {
		return [
			$this->field(field: new NodeFormField(key: 'formAction', label: $this->l10n->t('Lifecycle action'), type: 'text', help: $this->l10n->t(
				'Inherit the fields a lifecycle transition of the subject schema declares, and apply that transition on completion. '
				. 'Leave empty to list fields instead.'
			))),
			$this->field(field: new NodeFormField(key: 'formFields', label: $this->l10n->t('Fields to ask for'), type: 'text', help: $this->l10n->t(
				'Properties of the subject schema the performer supplies, comma separated; add * after a name to make it required, '
				. 'like "reason*". A name the schema does not have is refused when the step is saved. Not combined with a lifecycle action.'
			))),
		];
	}//end formContentFields()

	/**
	 * The Nextcloud Forms form and its checklist rule.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function externalFormFields(): array {
		return [
			$this->field(field: new NodeFormField(key: 'formId', label: $this->l10n->t('Nextcloud Forms form'), type: 'number', help: $this->l10n->t(
				'The id of the Forms form linked to the subject object. Needs the Forms app.'
			))),
			$this->field(field: new NodeFormField(
				key: 'formRequireChecklist',
				label: $this->l10n->t('Require every checklist item checked'),
				type: 'boolean',
				help: $this->l10n->t(
					'Refuse completion while a checklist item is unchecked, naming it. Checklist state is never part of the form values.'
				)
			)),
		];
	}//end externalFormFields()
}//end class
