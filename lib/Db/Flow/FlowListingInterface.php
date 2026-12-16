<?php

/**
 * FlowListingInterface: one role of FlowMapperInterface.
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
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * A page of flows as a selection narrows them, and their count.
 *
 * A role of {@see \OCA\OpenRegister\Db\FlowMapperInterface}, which extends it.
 */
interface FlowListingInterface {

	/**
	 * List flows, newest first.
	 *
	 * @param FlowSelection $selection Which flows: owning app id, OpenBuild virtual-app slug, organisation uuid and enabled state.
	 * @param ListQuery     $query     The page size and offset.
	 *
	 * @return array<int, Flow> The flows.
	 */
	public function findAllFlows(FlowSelection $selection=new FlowSelection(), ListQuery $query=new ListQuery(limit: 100, offset: 0)): array;

	/**
	 * Count flows matching the same scoping as findAllFlows().
	 *
	 * @param FlowSelection $selection Which flows: owning app id, OpenBuild virtual-app slug and organisation uuid.
	 *
	 * @return integer The number of matching flows.
	 */
	public function countFlows(FlowSelection $selection=new FlowSelection()): int;
}//end interface
