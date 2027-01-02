<?php

/**
 * OpenRegister CaseItemVocabulary
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\CaseItem
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\CaseItem;

use OCA\OpenRegister\Db\Task;

/**
 * The states, plan-item types, origins and realisation kinds of a case item.
 *
 * CaseItem implements this interface, so every constant stays reachable as CaseItem::NAME.
 *
 * @spec exclude case item plumbing moved out of the entity, not a capability of its own
 */
interface CaseItemVocabulary {

	/**
	 * The six CMMN plan-item states: the task's states, declared once on
	 * {@see Task} (one-engine-bpmn-and-cmmn).
	 */
	public const STATE_AVAILABLE = Task::STATE_AVAILABLE;

	public const STATE_ENABLED = Task::STATE_ENABLED;

	public const STATE_ACTIVE = Task::STATE_ACTIVE;

	public const STATE_COMPLETED = Task::STATE_COMPLETED;

	public const STATE_TERMINATED = Task::STATE_TERMINATED;

	public const STATE_DISABLED = Task::STATE_DISABLED;

	/**
	 * Every persistable state.
	 *
	 * @var array<int, string>
	 */
	public const STATES = Task::STATES;

	/**
	 * States out of which no plan item of any type ever moves.
	 *
	 * @var array<int, string>
	 */
	public const TERMINAL_STATES = Task::TERMINAL_STATES;

	/**
	 * The plan-item types.
	 */
	public const TYPE_STAGE = 'stage';

	public const TYPE_HUMAN_TASK = 'humanTask';

	public const TYPE_MILESTONE = 'milestone';

	/**
	 * A work item realised by a flow run (CMMN ProcessTask): the case layer
	 * starting a BPMN process.
	 */
	public const TYPE_PROCESS_TASK = 'processTask';

	/**
	 * Every plan-item type.
	 *
	 * @var array<int, string>
	 */
	public const TYPES = [
		self::TYPE_STAGE,
		self::TYPE_HUMAN_TASK,
		self::TYPE_PROCESS_TASK,
		self::TYPE_MILESTONE,
	];

	/**
	 * Where a plan item came from.
	 */
	public const ORIGIN_DEFINED = 'defined';

	public const ORIGIN_DISCRETIONARY = 'discretionary';

	public const ORIGIN_ADHOC = 'adhoc';

	/**
	 * Every origin.
	 *
	 * @var array<int, string>
	 */
	public const ORIGINS = [
		self::ORIGIN_DEFINED,
		self::ORIGIN_DISCRETIONARY,
		self::ORIGIN_ADHOC,
	];

	/**
	 * What realises an active item.
	 */
	public const REALISATION_TASK = 'task';

	public const REALISATION_RUN = 'run';

	public const REALISATION_NONE = 'none';
}//end interface
