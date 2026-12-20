<?php

/**
 * The form a portal-task step is edited through.
 *
 * Split out of PortalTaskNode so the node keeps its run behaviour (match the
 * party, create and deliver the task, suspend, place the answer) and this
 * class keeps the field list the editor draws. The node answers
 * `configForm()` by delegating here.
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

use OCP\IL10N;

/**
 * The portal-task step's config fields: what is asked, who on the case is
 * asked, what they may hand in, when, and how the flow continues.
 *
 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-portal-task-step-creates-one-external-task-and-suspends-the-run
 */
final class PortalTaskConfigForm {
	use TaskNodeTrait;

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations for labels and help.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-portal-task-step-creates-one-external-task-and-suspends-the-run
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The fields this step is edited through, in the order the editor shows them.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-portal-task/spec.md#requirement-a-portal-task-step-creates-one-external-task-and-suspends-the-run
	 */
	public function fields(): array {
		return array_merge(
			$this->whatFields(),
			$this->whoFields(),
			$this->uploadFields(),
			$this->uploadLimitFields(),
			$this->whenFields(),
			$this->timeoutFields(),
			$this->continuationFields()
		);
	}//end fields()

	/**
	 * What the task is.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function whatFields(): array {
		return [
			$this->requiredField(field: new NodeFormField(
				key: 'title', label: $this->l10n->t('What is being asked'), type: 'text', help: $this->l10n->t(
				'The task title, shown in the portal. Fields of the item can be used, like {{ name }}.'
			))),
			$this->field(field: new NodeFormField(key: 'description', label: $this->l10n->t('Details'), type: 'textarea', help: $this->l10n->t(
				'What the party needs to know to do it. Templates work here too.'
			))),
		];
	}//end whatFields()

	/**
	 * Who on the case is asked.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function whoFields(): array {
		return [
			$this->field(field: new NodeFormField(
				key: 'partyRole', label: $this->l10n->t('Party role on the case'), type: 'text', help: $this->l10n->t(
				'Which party on the case is asked, by role. Defaults to "initiator". The party is matched once, when the task is created, '
				. 'and a case that names nobody for the role fails the step.'
			))),
		];
	}//end whoFields()

	/**
	 * What they may hand in.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function uploadFields(): array {
		return [
			$this->field(field: new NodeFormField(
				key: 'uploadRequired', label: $this->l10n->t('Upload required'), type: 'boolean', help: $this->l10n->t(
				'When on, the party must hand in at least one file. Every file lands on the case object.'
			))),
			$this->field(field: new NodeFormField(
				key: 'uploadMaxFiles', label: $this->l10n->t('Maximum number of files'), type: 'number', help: $this->l10n->t(
				'How many files one answer may carry. Defaults to 1.'
			))),
		];
	}//end uploadFields()

	/**
	 * Which file types and sizes an answer may carry.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	private function uploadLimitFields(): array {
		return [
			$this->field(field: new NodeFormField(
				key: 'uploadAcceptedTypes', label: $this->l10n->t('Accepted file types'), type: 'text', help: $this->l10n->t(
				'Media types or extensions, comma separated, like "application/pdf, image/*, docx". Leave empty to accept any type.'
			))),
			$this->field(field: new NodeFormField(
				key: 'uploadMaxSizeMb', label: $this->l10n->t('Maximum file size (MB)'), type: 'number', help: $this->l10n->t(
				'Per file. Leave empty for the instance default.'
			))),
		];
	}//end uploadLimitFields()

	/**
	 * When.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function whenFields(): array {
		return [
			$this->field(field: new NodeFormField(key: 'dueAt', label: $this->l10n->t('Due'), type: 'text', help: $this->l10n->t(
				'When the party should have answered: a date, a field like {{ deadline }}, or a relative time like "+14 days". '
				. 'Reminders are business timer rungs on this date.'
			))),
			$this->field(field: new NodeFormField(key: 'expiresAt', label: $this->l10n->t('Expires'), type: 'text', help: $this->l10n->t(
				'When the ask stops being answerable. Same shapes as "Due". Expiry is enforced by the business timers, not by this step.'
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
			'What happens when the ask expires: skip, error or dead_letter. Empty means the deadline enforces nothing.'
		));
	}//end timeoutFields()

	/**
	 * How the flow continues once answered, and how it asks again.
	 *
	 * @return array<int, array<string, mixed>> The field descriptions.
	 */
	private function continuationFields(): array {
		return [
			$this->field(field: new NodeFormField(
				key: 'outcomeKey', label: $this->l10n->t('Field to store the answer in'), type: 'text', help: $this->l10n->t(
				'The answer, the uploaded files and the matched party are written onto every item under this field. Defaults to "portalTask".'
			))),
			$this->reasonFieldField(),
			$this->advanceField(),
		];
	}//end continuationFields()

	/**
	 * The field naming where the reason to ask again is read from.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function reasonFieldField(): array {
		return $this->field(field: new NodeFormField(
			key: 'reasonField', label: $this->l10n->t('Field carrying the reason to ask again'), type: 'text', help: $this->l10n->t(
			'When the flow routes back into this step, the party is asked again with the reason read from this item field, like "review.comment". '
			. 'Without a reason the step fails rather than asking twice unexplained. Defaults to "reason".'
		)));
	}//end reasonFieldField()

	/**
	 * The field saying how far the run continues once the task is completed.
	 *
	 * @return array<string, mixed> The field description.
	 */
	private function advanceField(): array {
		return $this->field(field: new NodeFormField(
			key: 'advance', label: $this->l10n->t('Continue after the answer'), type: 'text', help: $this->l10n->t(
			'How far the run continues inside the request that completes the task: 0 leaves it to the background worker (default), '
			. 'a number runs that many steps, "all" runs to the next pause or the end.'
		)));
	}//end advanceField()
}//end class
