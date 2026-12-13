<?php

/**
 * ObjectTaskFields: the values an ObjectTaskRecord is built from.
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
 * One field per published column of a task, filled by name and handed to ObjectTaskRecord in one piece.
 *
 * The record copies every field into its own readonly property, so changing
 * this field set afterwards never changes a record already built from it.
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-a-consuming-app-reads-the-tasks-on-its-object
 */
final class ObjectTaskFields {

	/**
	 * The task uuid.
	 *
	 * @var string
	 */
	public string $uuid = '';

	/**
	 * The task title.
	 *
	 * @var string
	 */
	public string $title = '';

	/**
	 * The step of the app's chain this task stands for.
	 *
	 * @var string|null
	 */
	public ?string $workflowStepId = null;

	/**
	 * The lifecycle state.
	 *
	 * @var string
	 */
	public string $state = '';

	/**
	 * Whether the task is finished.
	 *
	 * @var boolean
	 */
	public bool $isTerminal = false;

	/**
	 * The completion outcome, once finished.
	 *
	 * @var string|null
	 */
	public ?string $outcome = null;

	/**
	 * Who holds the task now.
	 *
	 * @var string|null
	 */
	public ?string $assignee = null;

	/**
	 * Who finished it.
	 *
	 * @var string|null
	 */
	public ?string $decidedBy = null;

	/**
	 * The original performer of a delegated task.
	 *
	 * @var string|null
	 */
	public ?string $onBehalfOf = null;

	/**
	 * The authority a delegation relied on.
	 *
	 * @var string|null
	 */
	public ?string $mandate = null;

	/**
	 * When it was finished.
	 *
	 * @var DateTimeImmutable|null
	 */
	public ?DateTimeImmutable $decidedAt = null;

	/**
	 * When it was created.
	 *
	 * @var DateTimeImmutable|null
	 */
	public ?DateTimeImmutable $createdAt = null;

	/**
	 * The kind of work, such as `advice`; null for an unkinded task.
	 *
	 * @var string|null
	 */
	public ?string $kind = null;

	/**
	 * When it is due.
	 *
	 * @var DateTimeImmutable|null
	 */
	public ?DateTimeImmutable $dueAt = null;

	/**
	 * What the creator stored on the task, handed back as stored (the engine never interprets it).
	 *
	 * @var array<string,mixed>
	 */
	public array $metadata = [];
}//end class
