<?php

/**
 * The flow and node an inbox read narrows to. Part of a {@see TaskInboxAnchor}.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-tasks/spec.md#requirement-the-inbox-answers-what-is-waiting-for-me-in-one-query
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

/**
 * Restrictions to the tasks one flow, or one node of it, raised.
 *
 * A filter, not an anchor: scope, visibility and the blocked and external
 * rules still apply.
 *
 * @spec openspec/specs/flow-progress-report/spec.md#requirement-a-person-sees-the-report-on-the-flow
 */
final class TaskInboxFlowNode {

	/**
	 * Constructor.
	 *
	 * @param string|null $flowId Restrict to tasks the runs of this flow raised.
	 * @param string|null $nodeId Restrict to tasks of this flow node.
	 *
	 * @spec openspec/specs/flow-progress-report/spec.md#requirement-a-person-sees-the-report-on-the-flow
	 */
	public function __construct(
		public readonly ?string $flowId = null,
		public readonly ?string $nodeId = null,
	) {
	}//end __construct()
}//end class
