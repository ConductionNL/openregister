<?php

/**
 * What a task is about and what its performer handed in: subject, template, sequence, checklist and result.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Task;

use DateTime;

/**
 * What a task is about and what its performer handed in: subject, template, sequence, checklist and result.
 *
 * The properties stay Task columns: Nextcloud's Entity reads and writes them through
 * its magic accessors, which see a trait's properties as the class's own.
 */
trait TaskWorkFields {
	/**
	 * The ONE generic anchor: the subject object's uuid.
	 *
	 * @var string|null
	 */
	protected ?string $objectUuid = null;

	/**
	 * The subject object's register.
	 *
	 * @var integer|null
	 */
	protected ?int $registerId = null;

	/**
	 * The subject object's schema.
	 *
	 * @var integer|null
	 */
	protected ?int $schemaId = null;

	/**
	 * The template this task was created from, when any.
	 *
	 * @var string|null
	 */
	protected ?string $templateId = null;

	/**
	 * The template version at creation.
	 *
	 * @var integer|null
	 */
	protected ?int $templateVersion = null;

	/**
	 * The template content FROZEN at creation. All later evaluation reads
	 * this, never the live template.
	 *
	 * @var array|null
	 */
	protected ?array $templateSnapshot = null;

	/**
	 * The sequence this task is a position of, when any
	 * (flow-approval-consolidation). Null for every task outside an ordered
	 * approval.
	 *
	 * @var string|null
	 */
	protected ?string $sequenceUuid = null;

	/**
	 * This task's ordinal within its sequence. Stable and unique per
	 * sequence, enforced by a unique index.
	 *
	 * @var integer|null
	 */
	protected ?int $sequencePosition = null;

	/**
	 * The legacy approval step this task was migrated from, when any. The
	 * reconciliation pair with `migrated_task_uuid` on the kept step row.
	 *
	 * @var integer|null
	 */
	protected ?int $legacyStepId = null;

	/**
	 * Subtask parent.
	 *
	 * @var integer|null
	 */
	protected ?int $parentTaskId = null;

	/**
	 * Epic parent — a second hierarchy on purpose: planix has both, and
	 * overloading one `parent` is what makes its two indistinguishable today.
	 *
	 * @var integer|null
	 */
	protected ?int $epicTaskId = null;

	/**
	 * Typed checklist: a list of {id, label, description, checked} entries.
	 * Never a string containing JSON.
	 *
	 * @var array|null
	 */
	protected ?array $checklist = null;

	/**
	 * Append-only response log.
	 *
	 * @var array|null
	 */
	protected ?array $responses = null;

	/**
	 * Progress percentage.
	 *
	 * @var integer|null
	 */
	protected ?int $percentComplete = null;

	/**
	 * When the task completed.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $completedAt = null;

	/**
	 * Who completed it (the ACTING identity; delegation detail is in the audit).
	 *
	 * @var string|null
	 */
	protected ?string $completedBy = null;

	/**
	 * Free-text result.
	 *
	 * @var string|null
	 */
	protected ?string $resultText = null;

	/**
	 * Completion comment. MANDATORY on a rejecting or returning outcome.
	 *
	 * @var string|null
	 */
	protected ?string $comment = null;

	/**
	 * File references supporting the completion.
	 *
	 * @var array|null
	 */
	protected ?array $evidence = null;

	/**
	 * Why a supervisor overrode the normal path, when one did.
	 *
	 * @var string|null
	 */
	protected ?string $overrideReason = null;
}//end trait
