<?php

/**
 * ObjectTaskRecord: one task on an object, as a consuming app reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Contract
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contract;

use DateTimeImmutable;

/**
 * A task's identity, state, decision and delegation, without the task store's entity.
 *
 * `decidedBy` is who finished the task (`completedBy`), `assignee` who holds it
 * now; after a delegation `onBehalfOf` names the original performer and
 * `mandate` the authority the hand-over relied on.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-consuming-app-reads-the-tasks-on-its-object
 */
class ObjectTaskRecord {

	/**
	 * The task uuid.
	 *
	 * @var string
	 */
	public readonly string $uuid;

	/**
	 * The task title.
	 *
	 * @var string
	 */
	public readonly string $title;

	/**
	 * The step of the app's chain this task stands for.
	 *
	 * @var string|null
	 */
	public readonly ?string $workflowStepId;

	/**
	 * The lifecycle state.
	 *
	 * @var string
	 */
	public readonly string $state;

	/**
	 * Whether the task is finished.
	 *
	 * @var boolean
	 */
	public readonly bool $isTerminal;

	/**
	 * The completion outcome, once finished.
	 *
	 * @var string|null
	 */
	public readonly ?string $outcome;

	/**
	 * Who holds the task now.
	 *
	 * @var string|null
	 */
	public readonly ?string $assignee;

	/**
	 * Who finished it.
	 *
	 * @var string|null
	 */
	public readonly ?string $decidedBy;

	/**
	 * The original performer of a delegated task.
	 *
	 * @var string|null
	 */
	public readonly ?string $onBehalfOf;

	/**
	 * The authority a delegation relied on.
	 *
	 * @var string|null
	 */
	public readonly ?string $mandate;

	/**
	 * When it was finished.
	 *
	 * @var DateTimeImmutable|null
	 */
	public readonly ?DateTimeImmutable $decidedAt;

	/**
	 * When it was created.
	 *
	 * @var DateTimeImmutable|null
	 */
	public readonly ?DateTimeImmutable $createdAt;

	/**
	 * The kind of work, such as `advice`; null for an unkinded task.
	 *
	 * @var string|null
	 */
	public readonly ?string $kind;

	/**
	 * When it is due.
	 *
	 * @var DateTimeImmutable|null
	 */
	public readonly ?DateTimeImmutable $dueAt;

	/**
	 * What the creator stored on the task, handed back as stored (the engine never interprets it).
	 *
	 * @var array<string,mixed>
	 */
	public readonly array $metadata;

	/**
	 * Constructor.
	 *
	 * @param ObjectTaskFields $fields The task's published columns.
	 *
	 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-consuming-app-reads-the-tasks-on-its-object
	 */
	public function __construct(ObjectTaskFields $fields) {
		$this->copyWork(fields: $fields);
		$this->copyDecision(fields: $fields);
	}//end __construct()

	/**
	 * Copy what the task is: its identity, kind, state and stored metadata.
	 *
	 * @param ObjectTaskFields $fields The task's published columns.
	 *
	 * @return void
	 */
	private function copyWork(ObjectTaskFields $fields): void {
		$this->uuid           = $fields->uuid;
		$this->title          = $fields->title;
		$this->kind           = $fields->kind;
		$this->workflowStepId = $fields->workflowStepId;
		$this->state          = $fields->state;
		$this->isTerminal     = $fields->isTerminal;
		$this->outcome        = $fields->outcome;
		$this->metadata       = $fields->metadata;
	}//end copyWork()

	/**
	 * Copy who handles and decided the task, and when.
	 *
	 * @param ObjectTaskFields $fields The task's published columns.
	 *
	 * @return void
	 */
	private function copyDecision(ObjectTaskFields $fields): void {
		$this->assignee   = $fields->assignee;
		$this->decidedBy  = $fields->decidedBy;
		$this->onBehalfOf = $fields->onBehalfOf;
		$this->mandate    = $fields->mandate;
		$this->createdAt  = $fields->createdAt;
		$this->dueAt      = $fields->dueAt;
		$this->decidedAt  = $fields->decidedAt;
	}//end copyDecision()
}//end class
