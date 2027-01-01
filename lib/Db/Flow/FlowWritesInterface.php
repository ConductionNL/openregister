<?php

/**
 * FlowWritesInterface: one role of FlowMapperInterface.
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
use OCP\AppFramework\Db\Entity;

/**
 * Store, change and remove flows.
 *
 * A role of {@see \OCA\OpenRegister\Db\FlowMapperInterface}, which extends it.
 */
interface FlowWritesInterface {

	/**
	 * Insert a flow.
	 *
	 * @param Entity $entity The flow to insert.
	 *
	 * @return Flow The inserted flow.
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update a flow.
	 *
	 * @param Entity $entity The flow to update.
	 *
	 * @return Flow The updated flow.
	 */
	public function update(Entity $entity): Entity;

	/**
	 * Delete a flow.
	 *
	 * @param Entity $entity The flow to delete.
	 *
	 * @return Flow The deleted flow.
	 */
	public function delete(Entity $entity): Entity;
}//end interface
