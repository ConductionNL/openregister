<?php

/**
 * FlowSweepsInterface: one role of FlowMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Flow;

use OCA\OpenRegister\Db\Flow;

/**
 * The flows a background sweep walks: scheduled, by node type, by owner, with a retention override.
 *
 * A role of {@see \OCA\OpenRegister\Db\FlowMapperInterface}, which extends it.
 */
interface FlowSweepsInterface {

	/**
	 * The enabled flows that run on a cron schedule.
	 *
	 * @param string|null $organisation Restrict to one organisation uuid.
	 *
	 * @return array<int, Flow> The scheduled flows.
	 */
	public function findScheduled(?string $organisation = null): array;

	/**
	 * The flows, enabled or not, whose graph holds a node of one type.
	 *
	 * @param string $nodeType The node type, e.g. `openregister.trigger-calendar`.
	 *
	 * @return array<int, Flow>
	 *
	 * @spec openspec/changes/archive/2026-12-05-flow-calendar-and-webhook-triggers/tasks.md#1-calendar-trigger
	 */
	public function findWithNodeType(string $nodeType): array;

	/**
	 * The ids of the flows one user owns.
	 *
	 * @param string $uid The owner's Nextcloud uid.
	 *
	 * @return array<int, string> The flow uuids that user owns.
	 */
	public function findIdsOwnedBy(string $uid): array;

	/**
	 * Every flow that declares its own retention override.
	 *
	 * @return array<int, Flow> The flows carrying a retention override.
	 */
	public function findWithRetentionOverride(): array;
}//end interface
